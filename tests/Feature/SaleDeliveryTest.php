<?php

namespace Tests\Feature;

use App\Models\MasterData\Customer;
use App\Models\MasterData\Product;
use App\Models\MasterData\Supplier;
use App\Models\MasterData\Warehouse;
use App\Models\MasterData\WarehouseStock;
use App\Models\Purchases\PurchaseOrder;
use App\Models\Purchases\PurchaseReceipt;
use App\Models\Role;
use App\Models\Sales\SaleDelivery;
use App\Models\Sales\SaleOrder;
use App\Models\Sales\SaleReturn;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SaleDeliveryTest extends TestCase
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

    public function test_related_records_are_searchable_and_the_goods_leave_the_stock(): void
    {
        $customer = Customer::create(['name' => 'Delivered customer', 'type' => 'company', 'currency' => 'MAD']);
        $warehouse = Warehouse::create(['name' => 'Delivery warehouse', 'code' => 'DLW' . random_int(100, 999), 'type' => array_key_first(Warehouse::TYPES)])->refresh();
        $product = Product::create(['name' => 'Delivered product', 'type' => 'stockable', 'tax_rate' => 20]);
        $this->receive($product, $warehouse, 3);

        $order = SaleOrder::create([
            'customer_id' => $customer->id, 'order_number' => SaleOrder::generateNumber(), 'reference' => 'CUST-PO-77', 'date' => '2026-12-24',
            'currency' => 'MAD', 'status' => 'confirmed', 'subtotal' => 35, 'tax' => 7, 'total' => 42,
        ])->refresh();
        $line = $order->items()->create(['product_id' => $product->id, 'description' => 'Delivered product', 'quantity' => 2, 'price' => 15, 'tax_rate' => 20, 'total' => 30]);
        $text = $order->items()->create(['description' => 'Free text line', 'quantity' => 1, 'price' => 5, 'tax_rate' => 20, 'total' => 5]);

        // the details are what the fields search besides the name
        $this->get(route('sales.salesdeliveries.create'))->assertOk()
            ->assertSee('data-picker="sales order"', false)->assertSee(json_encode($order->pickerDetails()))->assertSee('CUST-PO-77');
        $this->get(route('sales.salesdeliveries.create', ['sales_order_id' => $order->id]))->assertOk()
            ->assertSee('data-picker="warehouse"', false)->assertSee(json_encode($warehouse->pickerDetails()))->assertSee('Free text line');

        $this->post(route('sales.salesdeliveries.store'), [
            'sales_order_id' => $order->id, 'warehouse_id' => $warehouse->id, 'date' => '2026-12-25',
            'items' => [['order_line_id' => $line->id, 'quantity' => 2], ['order_line_id' => $text->id, 'quantity' => 1]],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $delivery = SaleDelivery::latest('id')->first();
        $this->get(route('sales.salesdeliveries.edit', $delivery))->assertOk()
            ->assertSee('<option value="' . $warehouse->id . '" data-details="' . e(json_encode($warehouse->pickerDetails())) . '" selected>', false);

        $this->put(route('sales.salesdeliveries.update', $delivery), [
            'sales_order_id' => $order->id, 'warehouse_id' => $warehouse->id, 'date' => '2026-12-25', 'validate_now' => 1,
            'items' => [['order_line_id' => $line->id, 'quantity' => 2], ['order_line_id' => $text->id, 'quantity' => 1]],
        ])->assertSessionHasNoErrors()->assertSessionMissing('error')->assertRedirect();
        $this->assertSame('delivered', $order->refresh()->status);
        $this->assertEquals(1, WarehouseStock::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->value('quantity'));
    }

    public function test_a_service_is_delivered_and_returned_without_moving_stock(): void
    {
        $customer = Customer::create(['name' => 'Service customer', 'type' => 'company', 'currency' => 'MAD']);
        $warehouse = Warehouse::create(['name' => 'Service warehouse', 'code' => 'SVW' . random_int(100, 999), 'type' => array_key_first(Warehouse::TYPES)]);
        $service = Product::create(['name' => 'Installation', 'type' => 'service', 'tax_rate' => 20]);
        $product = Product::create(['name' => 'Installed product', 'type' => 'stockable', 'tax_rate' => 20]);
        $this->receive($product, $warehouse, 3);
        $stock = fn(Product $p) => (float) WarehouseStock::where('warehouse_id', $warehouse->id)->where('product_id', $p->id)->value('quantity');

        $order = SaleOrder::create([
            'customer_id' => $customer->id, 'order_number' => SaleOrder::generateNumber(), 'date' => '2026-12-24',
            'currency' => 'MAD', 'status' => 'confirmed', 'subtotal' => 35, 'tax' => 7, 'total' => 42,
        ]);
        $items = collect([[$product, 2, 30], [$service, 1, 5]])->map(fn($row) => [
            'order_line_id' => $order->items()->create([
                'product_id' => $row[0]->id, 'description' => $row[0]->name, 'quantity' => $row[1], 'price' => $row[2] / $row[1], 'tax_rate' => 20, 'total' => $row[2],
            ])->id,
            'quantity' => $row[1], 'condition' => 'good', 'restock' => 1,
        ])->all();

        $this->post(route('sales.salesdeliveries.store'), [
            'sales_order_id' => $order->id, 'warehouse_id' => $warehouse->id, 'date' => '2026-12-25', 'validate_now' => 1, 'items' => $items,
        ])->assertSessionHasNoErrors()->assertSessionMissing('error')->assertRedirect();
        $this->assertSame('delivered', $order->refresh()->status);
        $this->assertSame([1.0, 0.0], [$stock($product), $stock($service)]);

        $this->post(route('sales.salesreturns.store'), [
            'sales_order_id' => $order->id, 'warehouse_id' => $warehouse->id, 'date' => '2026-12-25', 'reason_type' => 'other', 'validate_now' => 1, 'items' => $items,
        ])->assertSessionHasNoErrors()->assertSessionMissing('error')->assertRedirect();
        $this->assertSame([3.0, 0.0], [$stock($product), $stock($service)]);

        $this->post(route('sales.salesreturns.cancel', SaleReturn::latest('id')->first()))->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame([1.0, 0.0], [$stock($product), $stock($service)]);

        // a product that is in the stock list still needs enough stock
        $order2 = $order->replicate(['order_number', 'status', 'delivered_at'])->fill(['order_number' => SaleOrder::generateNumber(), 'status' => 'confirmed']);
        $order2->save();
        $line = $order2->items()->create(['product_id' => $product->id, 'description' => 'Too many', 'quantity' => 2, 'price' => 1, 'tax_rate' => 20, 'total' => 2]);
        $this->post(route('sales.salesdeliveries.store'), [
            'sales_order_id' => $order2->id, 'warehouse_id' => $warehouse->id, 'date' => '2026-12-25', 'validate_now' => 1,
            'items' => [['order_line_id' => $line->id, 'quantity' => 2]],
        ])->assertSessionHas('error');
        $this->assertSame(1.0, $stock($product));
    }

    private function receive(Product $product, Warehouse $warehouse, int $quantity): void
    {
        $supplier = Supplier::create(['name' => 'Delivery supplier', 'type' => 'company', 'currency' => 'MAD', 'payment_terms_days' => 30]);
        $order = PurchaseOrder::create(['supplier_id' => $supplier->id, 'order_date' => '2026-12-20', 'status' => PurchaseOrder::STATUS_SENT, 'currency' => 'MAD']);
        $receipt = PurchaseReceipt::create([
            'purchase_order_id' => $order->id, 'supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id, 'date' => '2026-12-22',
            'currency' => 'MAD', 'quality_status' => 'passed', 'status' => 'draft',
        ]);
        $receipt->items()->create(['product_id' => $product->id, 'description' => $product->name, 'received_quantity' => $quantity, 'unit_price' => 10, 'tax_rate' => 20]);
        $this->post(route('purchases.purchasesreceipts.validate', $receipt))->assertSessionHasNoErrors()->assertSessionMissing('error');
    }
}
