<?php

namespace Tests\Feature;

use App\Models\Finance\Payment;
use App\Models\MasterData\Customer;
use App\Models\MasterData\Supplier;
use App\Models\Purchases\PurchaseInvoice;
use App\Models\Role;
use App\Models\Sales\SaleInvoice;
use App\Models\Sales\SaleOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use DatabaseTransactions;

    private function signIn(array $permissions): void
    {
        $role = Role::create(['name' => 'Test ' . uniqid(), 'permissions' => $permissions]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'is_active' => true]));
    }

    private function saleInvoice(array $data = []): SaleInvoice
    {
        $customer = Customer::create(['name' => 'Zz paying customer', 'type' => 'company', 'currency' => 'MAD']);
        $order = SaleOrder::create([
            'customer_id' => $customer->id, 'order_number' => SaleOrder::generateNumber(), 'date' => '2026-12-20',
            'currency' => 'MAD', 'status' => 'confirmed', 'subtotal' => 100, 'tax' => 0, 'total' => 100,
        ]);

        return SaleInvoice::create($data + [
            'sales_order_id' => $order->id, 'customer_id' => $customer->id, 'invoice_number' => 'ZZ-S-' . uniqid(), 'date' => '2026-12-20',
            'currency' => 'MAD', 'subtotal' => 100, 'tax' => 0, 'total' => 100, 'amount_paid' => 0, 'balance_due' => 100, 'status' => 'issued',
        ]);
    }

    private function purchaseInvoice(array $data = []): PurchaseInvoice
    {
        $supplier = Supplier::create(['name' => 'Zz paid supplier', 'type' => 'company', 'currency' => 'MAD', 'payment_terms_days' => 30]);

        return PurchaseInvoice::create($data + [
            'supplier_id' => $supplier->id, 'invoice_number' => 'ZZ-P-' . uniqid(), 'date' => '2026-12-20', 'currency' => 'MAD',
            'subtotal' => 200, 'total' => 200, 'amount_credited' => 50, 'payment_status' => 'partial', 'status' => 'validated', 'validated_at' => now(),
        ]);
    }

    private function input(string $invoice, float $amount, array $data = []): array
    {
        return $data + ['invoice' => $invoice, 'amount' => $amount, 'payment_date' => '2026-12-24', 'payment_method' => 'cash', 'reference' => 'ZZREF'];
    }

    public function test_sales_invoice_balance_follows_its_payments(): void
    {
        $this->signIn(['payments.view', 'payments.create', 'payments.delete', 'salesinvoices.view', 'salesinvoices.payment']);
        $invoice = $this->saleInvoice();

        $this->get(route('finances.payments.create', ['invoice' => 'sale:' . $invoice->id]))->assertOk()
            ->assertSee('data-balance="100.00"', false)->assertSee('Zz paying customer');

        // from the Payments page, then the rest from the invoice
        $this->post(route('finances.payments.store'), $this->input('sale:' . $invoice->id, 40))
            ->assertSessionHasNoErrors()->assertRedirect(route('finances.payments.index'));
        $invoice->refresh();
        $this->assertSame(['partial', '40.00', '60.00', null], [$invoice->status, $invoice->amount_paid, $invoice->balance_due, $invoice->paid_at]);

        $this->post(route('sales.salesinvoices.payment', $invoice), ['amount' => 60.01, 'payment_date' => '2026-12-25'])->assertSessionHasErrors('amount');
        $this->post(route('sales.salesinvoices.payment', $invoice), ['amount' => 60, 'payment_date' => '2026-12-25', 'payment_method' => 'bank_transfer'])
            ->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertSame(['paid', '0.00', '2026-12-25'], [$invoice->status, $invoice->balance_due, $invoice->paid_at->format('Y-m-d')]);
        $this->assertSame(['40.00', '60.00'], $invoice->payments->pluck('amount')->all());
        $this->get(route('sales.salesinvoices.show', $invoice))->assertOk()->assertSeeInOrder(['ZZREF', '2026-12-25']);
        $this->post(route('finances.payments.store'), $this->input('sale:' . $invoice->id, 1))->assertSessionHasErrors('amount');

        foreach ([['partial', '60.00'], ['issued', '100.00']] as [$status, $balance]) {
            $this->delete(route('finances.payments.destroy', $invoice->payments()->get()->last()))->assertSessionHas('success');
            $invoice->refresh();
            $this->assertSame([$status, $balance, null], [$invoice->status, $invoice->balance_due, $invoice->paid_at]);
        }
        $this->assertSame(0, $invoice->payments()->count());
    }

    public function test_purchase_invoice_balance_follows_its_payments_and_credits(): void
    {
        $this->signIn(['payments.view', 'payments.create', 'payments.delete', 'purchasesinvoices.view', 'purchasesinvoices.payment']);
        $invoice = $this->purchaseInvoice();

        $this->post(route('finances.payments.store'), $this->input('purchase:' . $invoice->id, 150.01))->assertSessionHasErrors('amount');
        $this->post(route('purchases.purchasesinvoices.payment', $invoice), ['amount' => 100, 'payment_method' => 'cash', 'paid_at' => '2026-12-23', 'reference' => 'CHQ-7'])
            ->assertSessionHasNoErrors();
        $this->post(route('finances.payments.store'), $this->input('purchase:' . $invoice->id, 50))->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertSame(['paid', '150.00', 0.0], [$invoice->payment_status, $invoice->amount_paid, $invoice->balance_due]);
        $this->get(route('purchases.purchasesinvoices.show', $invoice))->assertOk()->assertSeeInOrder(['CHQ-7', 'ZZREF']);

        $this->delete(route('finances.payments.destroy', $invoice->payments()->first()))->assertSessionHas('success');
        $invoice->refresh();
        $this->assertSame(['partial', '50.00', 100.0], [$invoice->payment_status, $invoice->amount_paid, $invoice->balance_due]);
    }

    public function test_closed_or_missing_invoices_are_refused(): void
    {
        $this->signIn(['payments.create']);
        $draft = $this->saleInvoice(['status' => 'draft']);
        $cancelled = $this->purchaseInvoice(['status' => 'cancelled']);

        $this->get(route('finances.payments.create'))->assertOk()->assertDontSee($draft->invoice_number)->assertDontSee($cancelled->invoice_number);
        $this->post(route('finances.payments.store'), $this->input('sale:' . $draft->id, 1))->assertSessionHasErrors('amount');
        $this->post(route('finances.payments.store'), $this->input('purchase:' . $cancelled->id, 1))->assertSessionHasErrors('amount');
        $this->post(route('finances.payments.store'), $this->input('sale:999999999', 1))->assertSessionHasErrors('invoice');
        $this->post(route('finances.payments.store'), $this->input('other:1', 1))->assertSessionHasErrors('invoice');
    }

    public function test_list_can_be_searched_and_filtered(): void
    {
        $this->signIn(['payments.view', 'payments.create']);
        $sale = $this->saleInvoice();
        $purchase = $this->purchaseInvoice();
        $this->post(route('finances.payments.store'), $this->input('sale:' . $sale->id, 10, ['payment_date' => today()->toDateString()]));
        $this->post(route('finances.payments.store'), $this->input('purchase:' . $purchase->id, 20, ['payment_date' => '2020-01-15', 'payment_method' => 'bank_transfer']));

        foreach ([
            [['search' => 'ZZREF'], ['10.00', '20.00']],
            [['search' => 'Zz paying cust'], ['10.00']],
            [['search' => $purchase->invoice_number], ['20.00']],
            [['search' => 'ZZREF', 'quick' => 'received'], ['10.00']],
            [['search' => 'ZZREF', 'quick' => 'paid'], ['20.00']],
            [['search' => 'ZZREF', 'quick' => 'today'], ['10.00']],
            [['search' => 'ZZREF', 'quick' => 'this_month'], ['10.00']],
            [['search' => 'ZZREF', 'payment_method' => 'bank_transfer'], ['20.00']],
            [['search' => 'ZZREF', 'date_to' => '2020-01-15'], ['20.00']],
        ] as [$filters, $amounts]) {
            $response = $this->get(route('finances.payments.index', $filters))->assertOk();
            $this->assertSame($amounts, $response->viewData('payments')->pluck('amount')->all(), json_encode($filters));
        }
    }

    public function test_each_action_needs_its_permission(): void
    {
        $this->signIn(['payments.create']);
        $invoice = $this->saleInvoice();
        $this->post(route('finances.payments.store'), $this->input('sale:' . $invoice->id, 10))->assertSessionHasNoErrors();
        $payment = Payment::latest('id')->first();

        $this->signIn(['payments.view']);
        $this->get(route('finances.payments.index'))->assertOk();
        $this->get(route('finances.payments.create'))->assertForbidden();
        $this->post(route('finances.payments.store'), $this->input('sale:' . $invoice->id, 10))->assertForbidden();
        $this->delete(route('finances.payments.destroy', $payment))->assertForbidden();

        $this->signIn(['salesinvoices.view']);
        $this->get(route('finances.payments.index'))->assertForbidden();
    }
}
