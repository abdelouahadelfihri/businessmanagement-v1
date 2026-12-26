<?php

namespace Tests\Feature;

use App\Models\MasterData\Customer;
use App\Models\MasterData\Product;
use App\Models\Role;
use App\Models\Sales\SaleOrder;
use App\Models\Sales\SaleQuotation;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SaleOrderTest extends TestCase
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
        $customer = Customer::create(['name' => 'Ordering customer', 'type' => 'company', 'currency' => 'MAD', 'city' => 'Agadir']);
        $product = Product::create(['name' => 'Ordered product', 'type' => 'stockable', 'tax_rate' => 20, 'sale_price' => 15, 'bar_code' => '6119998887738']);
        $chosen = '<option value="' . $customer->id . '" data-details="' . e(json_encode($customer->pickerDetails())) . '" selected>';

        // the details are what the fields search besides the name
        $this->get(route('sales.salesorders.create'))->assertOk()
            ->assertSee('data-picker="customer"', false)->assertSee(json_encode($customer->pickerDetails()))
            ->assertSee('data-picker="product"', false)->assertSee(json_encode($product->load('category')->pickerDetails()))
            ->assertSee('data-quick-title="New customer"', false)->assertSee('data-quick-title="New product"', false);

        $items = [
            ['product_id' => $product->id, 'description' => 'Ordered product', 'quantity' => 2, 'price' => 15],
            ['product_id' => '', 'description' => 'Free text line', 'quantity' => 1, 'price' => 5],
        ];
        $this->post(route('sales.salesorders.store'), [
            'customer_id' => $customer->id, 'date' => '2026-12-25', 'currency' => 'MAD', 'items' => $items,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $order = SaleOrder::latest('id')->first();
        $this->assertEquals([$product->id, null], $order->items()->orderBy('id')->pluck('product_id')->all());
        $this->get(route('sales.salesorders.edit', $order))->assertOk()->assertSee($chosen, false)->assertSee('Free text line');

        // an order made from a quotation starts with the quotation's customer and lines
        $this->post(route('sales.salesquotations.store'), [
            'customer_id' => $customer->id, 'date' => '2026-12-25', 'currency' => 'MAD', 'items' => $items,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $quotation = SaleQuotation::latest('id')->first();
        $quotation->update(['status' => 'accepted']);
        $this->get(route('sales.salesorders.from_quotation', $quotation))->assertOk()->assertSee($chosen, false)->assertSee('Free text line');
    }

    public function test_a_unit_as_long_as_on_a_quotation_is_accepted(): void
    {
        $customer = Customer::create(['name' => 'Ordering customer', 'type' => 'company', 'currency' => 'MAD', 'city' => 'Agadir']);
        $order = fn(string $unit) => [
            'customer_id' => $customer->id, 'date' => '2026-12-25', 'currency' => 'MAD',
            'items' => [['product_id' => '', 'description' => 'Long unit', 'quantity' => 1, 'price' => 5, 'unit' => $unit]],
        ];

        $this->post(route('sales.salesorders.store'), $order(str_repeat('u', 31)))->assertSessionHasErrors('items.0.unit');

        $this->post(route('sales.salesorders.store'), $order(str_repeat('u', 30)))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(str_repeat('u', 30), SaleOrder::latest('id')->first()->items()->first()->unit);
    }
}
