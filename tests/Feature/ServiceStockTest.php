<?php

namespace Tests\Feature;

use App\Models\MasterData\Product;
use App\Models\MasterData\StockMovement;
use App\Models\MasterData\Supplier;
use App\Models\MasterData\Warehouse;
use App\Models\MasterData\WarehouseStock;
use App\Models\Purchases\PurchaseOrder;
use App\Models\Purchases\PurchaseReceipt;
use App\Models\Purchases\PurchaseReturn;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Services are bought like products but never enter or leave a warehouse. */
class ServiceStockTest extends TestCase
{
    use DatabaseTransactions;

    private Supplier $supplier;
    private Warehouse $warehouse;
    private Product $product;
    private Product $service;

    protected function setUp(): void
    {
        parent::setUp();

        $role = new Role(['name' => 'Test ' . uniqid(), 'permissions' => []]);
        $role->is_super = true;
        $role->save();
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'is_active' => true]));

        $this->supplier = Supplier::create(['name' => 'Service supplier', 'type' => 'company', 'currency' => 'MAD', 'payment_terms_days' => 30]);
        $this->warehouse = Warehouse::create(['name' => 'Service depot', 'code' => 'SSW' . random_int(100, 999), 'type' => array_key_first(Warehouse::TYPES)]);
        $this->product = Product::create(['name' => 'Bought product', 'type' => 'stockable', 'tax_rate' => 20]);
        $this->service = Product::create(['name' => 'Bought service', 'type' => 'service', 'tax_rate' => 20]);
    }

    public function test_receiving_and_returning_a_service_does_not_move_stock(): void
    {
        $order = PurchaseOrder::create(['supplier_id' => $this->supplier->id, 'order_date' => '2026-12-20', 'status' => PurchaseOrder::STATUS_SENT, 'currency' => 'MAD']);
        $receipt = PurchaseReceipt::create([
            'purchase_order_id' => $order->id, 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->warehouse->id, 'date' => '2026-12-22',
            'currency' => 'MAD', 'quality_status' => 'passed', 'status' => 'draft',
        ]);
        $lines = collect([$this->product, $this->service])->map(fn($p) => $receipt->items()->create([
            'product_id' => $p->id, 'description' => $p->name, 'received_quantity' => 3, 'unit_price' => 10, 'tax_rate' => 20,
        ]));
        $this->post(route('purchases.purchasesreceipts.validate', $receipt))->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertStock(3);

        $this->post(route('purchases.purchasesreturns.store'), [
            'purchase_receipt_id' => $receipt->id, 'warehouse_id' => $this->warehouse->id, 'date' => '2026-12-25', 'validate_now' => 1,
            'reason_type' => array_key_first(PurchaseReturn::REASONS), 'items' => $lines->map(fn($l) => ['receipt_line_id' => $l->id, 'quantity' => 1])->all(),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $return = PurchaseReturn::latest('id')->first();
        $this->assertSame('validated', $return->status);
        $this->assertStock(2);

        $this->post(route('purchases.purchasesreturns.cancel', $return))->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertStock(3);
    }

    public function test_a_direct_invoice_does_not_put_a_service_in_stock(): void
    {
        $this->post(route('purchases.purchasesinvoices.store'), [
            'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->warehouse->id, 'date' => '2026-12-25', 'currency' => 'MAD', 'validate_now' => 1,
            'items' => collect([$this->product, $this->service])->map(fn($p) => ['product_id' => $p->id, 'description' => $p->name, 'quantity' => 2, 'price' => 10])->all(),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertStock(2);
    }

    private function assertStock(float $expected): void
    {
        $this->assertEquals($expected, WarehouseStock::where('warehouse_id', $this->warehouse->id)->where('product_id', $this->product->id)->value('quantity'));
        $this->assertFalse(WarehouseStock::where('product_id', $this->service->id)->exists());
        $this->assertFalse(StockMovement::where('product_id', $this->service->id)->exists());
    }
}
