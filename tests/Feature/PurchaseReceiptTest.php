<?php

namespace Tests\Feature;

use App\Models\MasterData\Product;
use App\Models\MasterData\Supplier;
use App\Models\MasterData\Warehouse;
use App\Models\MasterData\WarehouseStock;
use App\Models\Purchases\PurchaseOrder;
use App\Models\Purchases\PurchaseReceipt;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PurchaseReceiptTest extends TestCase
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

    public function test_related_records_are_searchable_and_the_order_is_received(): void
    {
        $supplier = Supplier::create(['name' => 'Receipt supplier', 'type' => 'company', 'currency' => 'MAD', 'payment_terms_days' => 30, 'city' => 'Agadir']);
        $warehouse = Warehouse::create(['name' => 'Receipt warehouse', 'code' => 'RCW' . random_int(100, 999), 'type' => array_key_first(Warehouse::TYPES)]);
        $product = Product::create(['name' => 'Received product', 'type' => 'stockable', 'tax_rate' => 20, 'bar_code' => '6119998887752']);
        $order = PurchaseOrder::create([
            'supplier_id' => $supplier->id, 'supplier_reference' => 'REF-77', 'order_date' => '2026-12-20', 'status' => PurchaseOrder::STATUS_SENT, 'currency' => 'MAD',
        ]);
        $line = $order->items()->create(['product_id' => $product->id, 'description' => 'Received product', 'quantity' => 3, 'unit_price' => 10, 'tax_rate' => 20]);
        $text = $order->items()->create(['product_id' => null, 'description' => 'Free text line', 'quantity' => 1, 'unit_price' => 5, 'tax_rate' => 20]);

        // the details are what the fields search besides the name
        $page = $this->get(route('purchases.purchasesreceipts.create', ['purchase_order_id' => $order->id]))->assertOk()->assertSee('Free text line');
        foreach ([[$order->refresh(), 'purchase order'], [$supplier, 'supplier'], [$warehouse->refresh(), 'warehouse']] as [$record, $name]) {
            $page->assertSee('data-picker="' . $name . '"', false)->assertSee(json_encode($record->pickerDetails()));
        }
        $page->assertSee('data-picker="product"', false)->assertSee(json_encode($product->refresh()->pickerDetails()))
            ->assertSee('data-quick-title="New warehouse"', false)->assertSee('data-quick-title="New product"', false);
        $this->assertSame('REF-77', $order->pickerDetails()['Reference']);

        $input = [
            'purchase_order_id' => $order->id, 'supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id,
            'date' => '2026-12-25', 'currency' => 'MAD', 'quality_status' => array_key_first(PurchaseReceipt::QUALITY_STATUSES),
            'items' => [
                ['purchase_order_line_id' => $line->id, 'product_id' => $product->id, 'description' => 'Received product', 'received_quantity' => 3, 'unit_price' => 10],
                ['purchase_order_line_id' => $text->id, 'product_id' => '', 'description' => 'Free text line', 'received_quantity' => 1, 'unit_price' => 5],
            ],
        ];
        $this->post(route('purchases.purchasesreceipts.store'), $input)->assertSessionHasNoErrors()->assertRedirect();
        $receipt = PurchaseReceipt::latest('id')->first();
        $this->get(route('purchases.purchasesreceipts.edit', $receipt))->assertOk()->assertSee('Free text line');

        // validating adds the product to the stock; the free text line has none
        $this->put(route('purchases.purchasesreceipts.update', $receipt), $input + ['validate_now' => 1])
            ->assertSessionHasNoErrors()->assertRedirect(route('purchases.purchasesreceipts.show', $receipt));
        $this->assertSame('received', $order->refresh()->status);
        $this->assertEquals([[$product->id, 3]], WarehouseStock::where('warehouse_id', $warehouse->id)->get()
            ->map(fn($stock) => [$stock->product_id, (float) $stock->quantity])->all());
    }
}
