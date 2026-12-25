<?php

namespace Tests\Feature;

use App\Models\MasterData\Customer;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use App\Models\MasterData\WarehouseStock;
use App\Models\Role;
use App\Models\Sales\SaleDelivery;
use App\Models\Sales\SaleInvoice;
use App\Models\Sales\SaleOrder;
use App\Models\Sales\SaleReturn;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SaleReturnTest extends TestCase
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

    public function test_related_records_are_searchable_and_the_goods_come_back(): void
    {
        $customer = Customer::create(['name' => 'Returning customer', 'type' => 'company', 'currency' => 'MAD']);
        $warehouse = Warehouse::create(['name' => 'Return depot', 'code' => 'RDW' . random_int(100, 999), 'type' => array_key_first(Warehouse::TYPES)])->refresh();
        $product = Product::create(['name' => 'Brought back', 'type' => 'stockable', 'tax_rate' => 20]);
        $order = SaleOrder::create([
            'customer_id' => $customer->id, 'order_number' => SaleOrder::generateNumber(), 'reference' => 'CUST-PO-55', 'date' => '2026-12-20',
            'currency' => 'MAD', 'status' => 'delivered', 'subtotal' => 30, 'tax' => 6, 'total' => 36,
        ])->refresh();
        $line = $order->items()->create(['product_id' => $product->id, 'description' => 'Brought back', 'quantity' => 2, 'delivered_quantity' => 2, 'price' => 15, 'tax_rate' => 20, 'total' => 30]);
        $delivery = SaleDelivery::create([
            'sales_order_id' => $order->id, 'delivery_number' => SaleDelivery::generateNumber(), 'date' => '2026-12-21', 'status' => 'validated', 'warehouse_id' => $warehouse->id, 'currency' => 'MAD',
        ]);
        $delivery->lines()->create(['order_line_id' => $line->id, 'product_id' => $product->id, 'description' => 'Brought back', 'quantity' => 2, 'unit_price' => 15, 'discount_percent' => 0, 'tax_rate' => 20, 'total' => 30]);
        $invoice = SaleInvoice::create([
            'sales_order_id' => $order->id, 'customer_id' => $customer->id, 'invoice_number' => SaleInvoice::generateNumber(), 'reference' => 'INV-REF-31',
            'date' => '2026-12-22', 'currency' => 'MAD', 'status' => 'issued', 'subtotal' => 30, 'tax' => 6, 'total' => 36, 'balance_due' => 36,
        ])->refresh();

        // the details are what the fields search besides the name
        $this->get(route('sales.salesreturns.create'))->assertOk()
            ->assertSee('data-picker="sales order"', false)->assertSee(json_encode($order->pickerDetails()))->assertSee('CUST-PO-55');

        // the warehouse the goods were shipped from is proposed
        $chosen = fn($record) => '<option value="' . $record->id . '" data-details="' . e(json_encode($record->pickerDetails())) . '" selected>';
        $this->get(route('sales.salesreturns.create', ['sales_order_id' => $order->id]))->assertOk()
            ->assertSee('data-picker="warehouse"', false)->assertSee($chosen($warehouse), false)
            ->assertSee('data-quick-title="New warehouse"', false)
            ->assertSee('data-picker="sales invoice"', false)->assertSee(json_encode($invoice->pickerDetails()))->assertSee('INV-REF-31');

        $this->post(route('sales.salesreturns.store'), [
            'sales_order_id' => $order->id, 'warehouse_id' => $warehouse->id, 'invoice_id' => $invoice->id, 'date' => '2026-12-25', 'reason_type' => 'defective',
            'items' => [['order_line_id' => $line->id, 'quantity' => 1, 'condition' => 'good', 'restock' => 1]],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $return = SaleReturn::latest('id')->first();
        $this->get(route('sales.salesreturns.edit', $return))->assertOk()->assertSee($chosen($warehouse), false)->assertSee($chosen($invoice), false);

        $this->post(route('sales.salesreturns.validate', $return))->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertEquals(1, WarehouseStock::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->value('quantity'));
    }
}
