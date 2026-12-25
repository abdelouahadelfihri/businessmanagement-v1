<?php

namespace Tests\Feature;

use App\Models\MasterData\Product;
use App\Models\MasterData\Supplier;
use App\Models\MasterData\Warehouse;
use App\Models\MasterData\WarehouseStock;
use App\Models\Purchases\PurchaseInvoice;
use App\Models\Purchases\PurchaseOrder;
use App\Models\Purchases\PurchaseReceipt;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PurchaseInvoiceTest extends TestCase
{
    use DatabaseTransactions;

    private Supplier $supplier;
    private Warehouse $warehouse;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $role = new Role(['name' => 'Test ' . uniqid(), 'permissions' => []]);
        $role->is_super = true;
        $role->save();
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'is_active' => true]));

        $this->supplier = Supplier::create(['name' => 'Invoice supplier', 'type' => 'company', 'currency' => 'MAD', 'payment_terms_days' => 30, 'city' => 'Agadir']);
        $this->warehouse = Warehouse::create(['name' => 'Invoice warehouse', 'code' => 'INW' . random_int(100, 999), 'type' => array_key_first(Warehouse::TYPES)])->refresh();
        $this->product = Product::create(['name' => 'Invoiced product', 'type' => 'stockable', 'tax_rate' => 20, 'bar_code' => '6119998887745'])->refresh();
    }

    public function test_related_records_are_searchable_and_the_receipt_fills_in_its_lines(): void
    {
        $order = PurchaseOrder::create([
            'supplier_id' => $this->supplier->id, 'supplier_reference' => 'REF-88', 'order_date' => '2026-12-20', 'status' => PurchaseOrder::STATUS_RECEIVED, 'currency' => 'MAD',
        ])->refresh();
        $receipt = PurchaseReceipt::create([
            'purchase_order_id' => $order->id, 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->warehouse->id, 'date' => '2026-12-22',
            'delivery_note_number' => 'BL-4521', 'currency' => 'MAD', 'quality_status' => 'passed', 'status' => 'validated',
        ])->refresh();
        $receipt->items()->create(['product_id' => $this->product->id, 'description' => 'Invoiced product', 'received_quantity' => 3, 'unit_price' => 10, 'tax_rate' => 20]);
        $receipt->items()->create(['product_id' => null, 'description' => 'Free text line', 'received_quantity' => 1, 'unit_price' => 5, 'tax_rate' => 20]);

        // the details are what the fields search besides the name
        $page = $this->get(route('purchases.purchasesinvoices.create', ['purchase_receipt_id' => $receipt->id]))->assertOk()->assertSee('Free text line');
        foreach ([
            'purchase order' => $order, 'purchase receipt' => $receipt, 'supplier' => $this->supplier,
            'warehouse' => $this->warehouse, 'product' => $this->product,
        ] as $name => $record) {
            $page->assertSee('data-picker="' . $name . '"', false)->assertSee(json_encode($record->pickerDetails()));
        }
        $this->assertSame('BL-4521', $receipt->pickerDetails()['Delivery note']);
        foreach (['New supplier', 'New warehouse', 'New product'] as $title) {
            $page->assertSee('data-quick-title="' . $title . '"', false);
        }
    }

    public function test_direct_invoice_needs_a_warehouse_and_adds_its_products_to_the_stock(): void
    {
        $input = [
            'supplier_id' => $this->supplier->id, 'date' => '2026-12-25', 'currency' => 'MAD', 'validate_now' => 1,
            'items' => [
                ['product_id' => $this->product->id, 'description' => 'Invoiced product', 'quantity' => 3, 'price' => 10],
                ['product_id' => '', 'description' => 'Free text line', 'quantity' => 1, 'price' => 5],
            ],
        ];
        $this->post(route('purchases.purchasesinvoices.store'), $input)->assertSessionHasErrors('warehouse_id');

        $this->post(route('purchases.purchasesinvoices.store'), $input + ['warehouse_id' => $this->warehouse->id])
            ->assertSessionHasNoErrors()->assertRedirect();
        $invoice = PurchaseInvoice::latest('id')->first();
        $this->assertSame('validated', $invoice->status);
        $this->assertEquals([[$this->product->id, 3]], WarehouseStock::where('warehouse_id', $this->warehouse->id)->get()
            ->map(fn($stock) => [$stock->product_id, (float) $stock->quantity])->all());
        $this->get(route('purchases.purchasesinvoices.show', $invoice))->assertOk()->assertSee('Free text line');
    }
}
