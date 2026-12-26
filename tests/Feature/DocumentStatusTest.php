<?php

namespace Tests\Feature;

use App\Models\MasterData\Customer;
use App\Models\MasterData\Supplier;
use App\Models\MasterData\Warehouse;
use App\Models\Purchases\PurchaseInvoice;
use App\Models\Purchases\PurchaseOrder;
use App\Models\Purchases\PurchaseReceipt;
use App\Models\Purchases\PurchaseRequest;
use App\Models\Role;
use App\Models\Sales\SaleInvoice;
use App\Models\Sales\SaleOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Orders and requests change status by themselves when the documents that follow them do. */
class DocumentStatusTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $role = new Role(['name' => 'Test ' . uniqid(), 'permissions' => []]);
        $role->is_super = true;
        $role->save();
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'is_active' => true]));
    }

    private function saleOrder(): SaleOrder
    {
        $customer = Customer::create(['name' => 'Status customer', 'type' => 'company', 'currency' => 'MAD']);
        $order = SaleOrder::create([
            'customer_id' => $customer->id, 'order_number' => SaleOrder::generateNumber(), 'date' => '2026-12-20',
            'currency' => 'MAD', 'status' => 'confirmed', 'subtotal' => 40, 'tax' => 0, 'total' => 40,
        ]);
        $order->items()->create(['description' => 'Line', 'quantity' => 4, 'price' => 10, 'tax_rate' => 0, 'total' => 40]);

        return $order;
    }

    private function invoice(SaleOrder $order, float $quantity, bool $issue = true): SaleInvoice
    {
        $this->post(route('sales.salesinvoices.store'), [
            'sales_order_id' => $order->id, 'date' => '2026-12-25', 'validate_now' => (int) $issue,
            'items' => [['order_line_id' => $order->items()->value('id'), 'quantity' => $quantity]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        return SaleInvoice::latest('id')->first();
    }

    private function assertOrder(string $status, float $invoiced, SaleOrder $order): void
    {
        $order->refresh();
        $this->assertSame([$status, $invoiced], [$order->status, (float) $order->items()->value('invoiced_quantity')]);
    }

    public function test_sales_order_becomes_invoiced_when_everything_is_on_issued_invoices(): void
    {
        $order = $this->saleOrder();
        $this->post(route('sales.salesorders.deliver', $order))->assertSessionHas('success');
        $this->assertOrder('delivered', 0, $order);

        $this->invoice($order, 1);
        $this->assertOrder('delivered', 1, $order);
        $rest = $this->invoice($order, 3, false);
        $this->assertOrder('delivered', 1, $order); // a draft does not count

        $this->post(route('sales.salesinvoices.validate', $rest))->assertSessionHas('success');
        $this->assertOrder('invoiced', 4, $order);
        $this->get(route('sales.salesorders.index', ['status' => 'invoiced', 'search' => $order->order_number]))->assertOk()->assertSee('Status customer');

        $this->post(route('sales.salesinvoices.cancel', $rest))->assertSessionHas('success');
        $this->assertOrder('delivered', 1, $order);
        $this->invoice($order, 3); // can be invoiced again
        $this->assertOrder('invoiced', 4, $order);
    }

    public function test_sales_order_invoiced_first_waits_for_its_delivery(): void
    {
        $order = $this->saleOrder();
        $this->invoice($order, 4);
        $this->assertOrder('confirmed', 4, $order);

        $warehouse = Warehouse::create(['name' => 'Status depot', 'code' => 'STA' . random_int(100, 999), 'type' => array_key_first(Warehouse::TYPES)]);
        $delivery = \App\Models\Sales\SaleDelivery::create([
            'sales_order_id' => $order->id, 'customer_id' => $order->customer_id, 'warehouse_id' => $warehouse->id,
            'delivery_number' => 'ZZ-' . uniqid(), 'date' => '2026-12-25', 'status' => 'draft',
        ]);
        $delivery->lines()->create(['order_line_id' => $order->items()->value('id'), 'description' => 'Line', 'quantity' => 4]);
        $this->post(route('sales.salesdeliveries.validate', $delivery))->assertSessionHas('success');
        $this->assertOrder('invoiced', 4, $order);

        $this->post(route('sales.salesdeliveries.cancel', $delivery))->assertSessionHas('error');
        $this->assertOrder('invoiced', 4, $order);
    }

    private function request(): PurchaseRequest
    {
        $supplier = Supplier::create(['name' => 'Status supplier', 'type' => 'company', 'currency' => 'MAD', 'payment_terms_days' => 30]);

        return PurchaseRequest::create(['supplier_id' => $supplier->id, 'requested_by' => auth()->id(), 'date' => '2026-12-20', 'priority' => 'low', 'status' => 'approved', 'currency' => 'MAD']);
    }

    private function order(PurchaseRequest $request): PurchaseOrder
    {
        $this->post(route('purchases.purchasesorders.store'), $this->orderInput($request))->assertSessionHasNoErrors()->assertRedirect();

        return PurchaseOrder::latest('id')->first();
    }

    private function orderInput(PurchaseRequest $request): array
    {
        return [
            'supplier_id' => $request->supplier_id, 'request_id' => $request->id, 'order_date' => '2026-12-21', 'currency' => 'MAD',
            'items' => [['description' => 'Line', 'quantity' => 2, 'unit_price' => 10]],
        ];
    }

    public function test_purchase_request_follows_its_orders(): void
    {
        $request = $this->request();
        $first = $this->order($request);
        $this->assertSame('ordered', $request->refresh()->status);
        // the order keeps its request in the form
        $this->get(route('purchases.purchasesorders.edit', $first))->assertOk()
            ->assertSeeInOrder(['value="' . $request->id . '"', 'selected>' . $request->pr_number . ' (already ordered)'], false);

        $this->post(route('purchases.purchasesorders.cancel', $first), ['cancellation_reason' => 'Test'])->assertSessionHas('success');
        $this->assertSame('approved', $request->refresh()->status);

        $second = $this->order($request);
        $this->assertSame('ordered', $request->refresh()->status);
        $this->delete(route('purchases.purchasesorders.destroy', $second))->assertSessionHas('success');
        $this->assertSame('approved', $request->refresh()->status);

        // moved to another request: both follow
        $third = $this->order($request);
        $other = $this->request();
        $this->put(route('purchases.purchasesorders.update', $third), $this->orderInput($other))->assertSessionHasNoErrors();
        $this->assertSame(['approved', 'ordered'], [$request->refresh()->status, $other->refresh()->status]);
    }

    public function test_purchase_order_is_received_and_completes_its_request(): void
    {
        $request = $this->request();
        $order = $this->order($request);
        $order->update(['status' => PurchaseOrder::STATUS_SENT]);
        $warehouse = Warehouse::create(['name' => 'Status depot', 'code' => 'STB' . random_int(100, 999), 'type' => array_key_first(Warehouse::TYPES)]);

        foreach ([['partially_received', 'ordered', null], ['received', 'completed', '2026-12-24']] as [$status, $requestStatus, $date]) {
            $this->post(route('purchases.purchasesreceipts.store'), [
                'purchase_order_id' => $order->id, 'supplier_id' => $order->supplier_id, 'warehouse_id' => $warehouse->id, 'date' => '2026-12-24',
                'currency' => 'MAD', 'quality_status' => array_key_first(PurchaseReceipt::QUALITY_STATUSES), 'validate_now' => 1,
                'items' => [['purchase_order_line_id' => $order->items()->value('id'), 'description' => 'Line', 'received_quantity' => 1, 'unit_price' => 10]],
            ])->assertSessionHasNoErrors()->assertRedirect();
            $this->assertSame([$status, $requestStatus, $date], [$order->refresh()->status, $request->refresh()->status, $order->received_date?->format('Y-m-d')]);
        }
    }

    public function test_purchase_order_payment_follows_its_invoices(): void
    {
        $order = $this->order($this->request()); // total 20
        $receipt = PurchaseReceipt::create([
            'purchase_order_id' => $order->id, 'supplier_id' => $order->supplier_id, 'date' => '2026-12-22', 'currency' => 'MAD',
            'warehouse_id' => Warehouse::create(['name' => 'Status depot', 'code' => 'STC' . random_int(100, 999), 'type' => array_key_first(Warehouse::TYPES)])->id,
            'quality_status' => array_key_first(PurchaseReceipt::QUALITY_STATUSES), 'status' => 'validated',
        ]);
        $invoice = fn(array $data) => PurchaseInvoice::create($data + [
            'supplier_id' => $order->supplier_id, 'invoice_number' => 'ZZ-' . uniqid(), 'date' => '2026-12-22', 'currency' => 'MAD',
            'subtotal' => 10, 'total' => 10, 'status' => 'validated', 'validated_at' => now(),
        ]);
        $first = $invoice(['purchase_order_id' => $order->id]);
        $second = $invoice(['purchase_receipt_id' => $receipt->id]); // linked through the receipt only
        $check = function (string $status, float $paid) use ($order) {
            $order->refresh();
            $this->assertSame([$status, $paid, 20 - $paid], [$order->payment_status, (float) $order->paid_amount, (float) $order->balance_due]);
        };
        $check('unpaid', 0);

        $pay = fn($i, $amount) => $this->post(route('purchases.purchasesinvoices.payment', $i), ['amount' => $amount, 'payment_method' => 'cash', 'paid_at' => '2026-12-23'])
            ->assertSessionHasNoErrors();
        $pay($first, 10);
        $check('partial', 10);
        $pay($second, 6);
        $check('partial', 16);

        $second->refresh()->fill(['amount_credited' => 4])->refreshPaymentStatus(); // as a credit note does
        $second->save();
        $check('paid', 20);
        $this->get(route('purchases.purchasesorders.index', ['payment_status' => 'paid', 'search' => $order->po_number]))->assertOk()->assertSee('Status supplier');

        $this->delete(route('finances.payments.destroy', $first->payments()->first()))->assertSessionHas('success');
        $check('partial', 10);
    }

    public function test_request_that_was_not_approved_keeps_its_status(): void
    {
        $request = $this->request();
        $request->update(['status' => 'rejected']);
        $this->order($request);
        $this->assertSame('rejected', $request->refresh()->status);
    }
}
