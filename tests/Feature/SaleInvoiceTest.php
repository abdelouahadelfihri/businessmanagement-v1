<?php

namespace Tests\Feature;

use App\Models\MasterData\Customer;
use App\Models\Role;
use App\Models\Sales\SaleInvoice;
use App\Models\Sales\SaleOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SaleInvoiceTest extends TestCase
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

    public function test_order_is_searchable_and_gets_invoiced(): void
    {
        $customer = Customer::create(['name' => 'Invoiced customer', 'type' => 'company', 'currency' => 'MAD']);
        $order = SaleOrder::create([
            'customer_id' => $customer->id, 'order_number' => SaleOrder::generateNumber(), 'reference' => 'CUST-PO-99', 'date' => '2026-12-24',
            'currency' => 'MAD', 'status' => 'confirmed', 'subtotal' => 30, 'tax' => 6, 'total' => 36,
        ])->refresh();
        $line = $order->items()->create(['description' => 'Free text line', 'quantity' => 2, 'price' => 15, 'tax_rate' => 20, 'total' => 30]);

        // the details are what the field searches besides the name
        $this->get(route('sales.salesinvoices.create'))->assertOk()
            ->assertSee('data-picker="sales order"', false)->assertSee(json_encode($order->pickerDetails()))->assertSee('CUST-PO-99');
        $this->get(route('sales.salesinvoices.create', ['sales_order_id' => $order->id]))->assertOk()->assertSee('Free text line');

        $this->post(route('sales.salesinvoices.store'), [
            'sales_order_id' => $order->id, 'date' => '2026-12-25', 'items' => [['order_line_id' => $line->id, 'quantity' => 2]],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $invoice = SaleInvoice::latest('id')->first();
        $this->assertSame([$order->id, $customer->id], [$invoice->sales_order_id, $invoice->customer_id]);
        $this->assertEquals(36, $invoice->total);
        $this->get(route('sales.salesinvoices.edit', $invoice))->assertOk()->assertSee('Free text line');
    }
}
