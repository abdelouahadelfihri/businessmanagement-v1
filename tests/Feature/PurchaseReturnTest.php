<?php

namespace Tests\Feature;

use App\Models\MasterData\Product;
use App\Models\MasterData\Supplier;
use App\Models\MasterData\Warehouse;
use App\Models\MasterData\WarehouseStock;
use App\Models\Purchases\PurchaseInvoice;
use App\Models\Purchases\PurchaseOrder;
use App\Models\Purchases\PurchaseReceipt;
use App\Models\Purchases\PurchaseReturn;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PurchaseReturnTest extends TestCase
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
        $supplier = Supplier::create(['name' => 'Return supplier', 'type' => 'company', 'currency' => 'MAD', 'payment_terms_days' => 30]);
        $warehouse = Warehouse::create(['name' => 'Return warehouse', 'code' => 'RTW' . random_int(100, 999), 'type' => array_key_first(Warehouse::TYPES)])->refresh();
        $product = Product::create(['name' => 'Returned product', 'type' => 'stockable', 'tax_rate' => 20]);
        $order = PurchaseOrder::create(['supplier_id' => $supplier->id, 'order_date' => '2026-12-20', 'status' => PurchaseOrder::STATUS_SENT, 'currency' => 'MAD']);
        $receipt = PurchaseReceipt::create([
            'purchase_order_id' => $order->id, 'supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id, 'date' => '2026-12-22',
            'delivery_note_number' => 'BL-7788', 'currency' => 'MAD', 'quality_status' => 'passed', 'status' => 'draft',
        ])->refresh();
        $line = $receipt->items()->create(['product_id' => $product->id, 'description' => 'Returned product', 'received_quantity' => 3, 'unit_price' => 10, 'tax_rate' => 20]);
        $this->post(route('purchases.purchasesreceipts.validate', $receipt))->assertSessionHasNoErrors()->assertSessionMissing('error');
        $invoice = PurchaseInvoice::create([
            'purchase_receipt_id' => $receipt->id, 'purchase_order_id' => $order->id, 'supplier_id' => $supplier->id, 'supplier_invoice_number' => 'F-2026-31',
            'date' => '2026-12-23', 'currency' => 'MAD', 'status' => 'validated', 'subtotal' => 30, 'tax' => 6, 'total' => 36,
        ])->refresh();

        // the details are what the fields search besides the name
        $this->get(route('purchases.purchasesreturns.create'))->assertOk()
            ->assertSee('data-picker="purchase receipt"', false)->assertSee(json_encode($receipt->refresh()->pickerDetails()))->assertSee('BL-7788');
        $this->get(route('purchases.purchasesreturns.create', ['purchase_receipt_id' => $receipt->id]))->assertOk()
            ->assertSee('data-picker="warehouse"', false)->assertSee(json_encode($warehouse->pickerDetails()))
            ->assertSee('data-picker="purchase invoice"', false)->assertSee(json_encode($invoice->pickerDetails()))->assertSee('F-2026-31');

        $this->post(route('purchases.purchasesreturns.store'), [
            'purchase_receipt_id' => $receipt->id, 'warehouse_id' => $warehouse->id, 'purchase_invoice_id' => $invoice->id, 'date' => '2026-12-25',
            'reason_type' => array_key_first(PurchaseReturn::REASONS), 'items' => [['receipt_line_id' => $line->id, 'quantity' => 1]],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $return = PurchaseReturn::latest('id')->first();
        $this->assertSame($invoice->id, $return->purchase_invoice_id);
        $this->get(route('purchases.purchasesreturns.edit', $return))->assertOk()
            ->assertSee(json_encode($invoice->pickerDetails()))->assertSee(json_encode($warehouse->pickerDetails()));

        $this->post(route('purchases.purchasesreturns.validate', $return))->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertEquals(2, WarehouseStock::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->value('quantity'));
    }
}
