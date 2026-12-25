<?php

namespace Tests\Feature;

use App\Models\MasterData\Product;
use App\Models\MasterData\Supplier;
use App\Models\Purchases\PurchaseOrder;
use App\Models\Purchases\PurchaseRequest;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PurchaseOrderTest extends TestCase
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

    public function test_related_records_are_searchable_and_kept(): void
    {
        $supplier = Supplier::create(['name' => 'Order supplier', 'type' => 'company', 'currency' => 'MAD', 'payment_terms_days' => 30, 'city' => 'Agadir']);
        $product = Product::create(['name' => 'Ordered product', 'type' => 'stockable', 'tax_rate' => 20, 'bar_code' => '6119998887769']);
        $purchaseRequest = PurchaseRequest::create([
            'supplier_id' => $supplier->id, 'requested_by' => auth()->id(), 'date' => '2026-12-23', 'priority' => 'medium',
            'status' => 'approved', 'currency' => 'MAD', 'description' => 'Office chairs',
        ]);

        // the details are what the fields search besides the name
        $this->get(route('purchases.purchasesorders.create'))->assertOk()
            ->assertSee('data-picker="supplier"', false)->assertSee(json_encode($supplier->pickerDetails()))
            ->assertSee('data-picker="purchase request"', false)->assertSee(json_encode($purchaseRequest->pickerDetails()))
            ->assertSee('data-picker="product"', false)->assertSee(json_encode($product->load('category')->pickerDetails()))
            ->assertSee('data-quick-title="New supplier"', false)->assertSee('data-quick-title="New product"', false);

        $this->post(route('purchases.purchasesorders.store'), [
            'supplier_id' => $supplier->id, 'request_id' => $purchaseRequest->id, 'order_date' => '2026-12-25', 'currency' => 'MAD',
            'items' => [
                ['product_id' => $product->id, 'description' => 'Ordered product', 'quantity' => 2, 'unit_price' => 10],
                ['product_id' => '', 'description' => 'Free text line', 'quantity' => 1, 'unit_price' => 5],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $order = PurchaseOrder::latest('id')->first();
        $this->assertEquals([$product->id, null], $order->items()->orderBy('id')->pluck('product_id')->all());
        $this->get(route('purchases.purchasesorders.edit', $order))->assertOk()
            ->assertSee('<option value="' . $supplier->id . '" data-details="' . e(json_encode($supplier->pickerDetails())) . '" selected>', false)
            ->assertSee('<option value="' . $purchaseRequest->id . '" data-details="' . e(json_encode($purchaseRequest->pickerDetails())) . '" selected>', false)
            ->assertSee('Free text line');
        $this->get(route('purchases.purchasesorders.show', $order))->assertOk()->assertSee('Free text line');

        // the free text line follows the order to its receipt and invoice
        $order->update(['status' => PurchaseOrder::STATUS_SENT]);
        foreach (['purchases.purchasesreceipts.create', 'purchases.purchasesinvoices.create'] as $route) {
            $this->get(route($route, ['purchase_order_id' => $order->id]))->assertOk()->assertSee('Free text line');
        }
    }
}
