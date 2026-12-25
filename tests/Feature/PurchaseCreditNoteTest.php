<?php

namespace Tests\Feature;

use App\Models\MasterData\Product;
use App\Models\MasterData\Supplier;
use App\Models\MasterData\Warehouse;
use App\Models\Purchases\PurchaseCreditNote;
use App\Models\Purchases\PurchaseInvoice;
use App\Models\Purchases\PurchaseOrder;
use App\Models\Purchases\PurchaseReceipt;
use App\Models\Purchases\PurchaseReturn;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PurchaseCreditNoteTest extends TestCase
{
    use DatabaseTransactions;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        $role = new Role(['name' => 'Test ' . uniqid(), 'permissions' => []]);
        $role->is_super = true;
        $role->save();
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'is_active' => true]));
        $this->supplier = Supplier::create(['name' => 'Credit supplier', 'type' => 'company', 'currency' => 'MAD', 'payment_terms_days' => 30, 'city' => 'Agadir']);
    }

    private function invoice(string $supplierNumber): PurchaseInvoice
    {
        return PurchaseInvoice::create([
            'supplier_id' => $this->supplier->id, 'supplier_invoice_number' => $supplierNumber, 'date' => '2026-12-23',
            'currency' => 'MAD', 'status' => 'validated', 'subtotal' => 100, 'tax' => 20, 'total' => 120,
        ])->refresh();
    }

    public function test_first_step_is_searchable(): void
    {
        $warehouse = Warehouse::create(['name' => 'Credit warehouse', 'code' => 'CRW' . random_int(100, 999), 'type' => array_key_first(Warehouse::TYPES)]);
        $order = PurchaseOrder::create(['supplier_id' => $this->supplier->id, 'order_date' => '2026-12-20', 'status' => PurchaseOrder::STATUS_RECEIVED, 'currency' => 'MAD']);
        $receipt = PurchaseReceipt::create([
            'purchase_order_id' => $order->id, 'supplier_id' => $this->supplier->id, 'warehouse_id' => $warehouse->id,
            'date' => '2026-12-22', 'currency' => 'MAD', 'quality_status' => 'passed', 'status' => 'validated',
        ]);
        $return = PurchaseReturn::create([
            'purchase_receipt_id' => $receipt->id, 'supplier_id' => $this->supplier->id, 'warehouse_id' => $warehouse->id, 'return_number' => PurchaseReturn::generateNumber(),
            'reference' => 'RMA-4410', 'date' => '2026-12-24', 'currency' => 'MAD', 'reason_type' => 'defective', 'status' => 'validated', 'total' => 12,
        ])->refresh();
        $invoice = $this->invoice('F-501');

        // the details are what the fields search besides the name
        $page = $this->get(route('purchases.purchasescreditnotes.create'))->assertOk();
        foreach (['purchase return' => $return, 'purchase invoice' => $invoice, 'supplier' => $this->supplier] as $name => $record) {
            $page->assertSee('data-picker="' . $name . '"', false)->assertSee(json_encode($record->pickerDetails()));
        }
        $this->assertSame([$receipt->receipt_number, 'RMA-4410'], array_slice(array_values($return->pickerDetails()), 0, 2));
    }

    public function test_form_is_searchable_and_the_credit_is_used_on_an_invoice(): void
    {
        $product = Product::create(['name' => 'Credited product', 'type' => 'stockable', 'tax_rate' => 20, 'bar_code' => '6119998887738'])->refresh();
        $invoice = $this->invoice('F-502');

        $this->get(route('purchases.purchasescreditnotes.create', ['supplier_id' => $this->supplier->id]))->assertOk()
            ->assertSee('data-picker="purchase invoice"', false)->assertSee(json_encode($invoice->pickerDetails()))
            ->assertSee('data-picker="product"', false)->assertSee(json_encode($product->pickerDetails()))
            ->assertSee('data-quick-title="New product"', false);

        $this->post(route('purchases.purchasescreditnotes.store'), [
            'supplier_id' => $this->supplier->id, 'date' => '2026-12-25', 'currency' => 'MAD', 'validate_now' => 1,
            'reason_type' => array_key_last(PurchaseCreditNote::REASONS),
            'items' => [
                ['product_id' => $product->id, 'description' => 'Credited product', 'quantity' => 1, 'unit_price' => 20, 'tax_rate' => 0],
                ['product_id' => '', 'description' => 'Free text line', 'quantity' => 1, 'unit_price' => 10, 'tax_rate' => 0],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $note = PurchaseCreditNote::latest('id')->first();

        $this->get(route('purchases.purchasescreditnotes.show', $note))->assertOk()->assertSee('Free text line')
            ->assertSee('id="apply_invoice" data-picker="purchase invoice"', false)->assertSee(json_encode($invoice->pickerDetails()));
        $this->post(route('purchases.purchasescreditnotes.apply', $note), ['purchase_invoice_id' => $invoice->id, 'amount' => 30])->assertSessionHasNoErrors();
        $this->assertEquals(90, $invoice->refresh()->balance_due);
    }
}
