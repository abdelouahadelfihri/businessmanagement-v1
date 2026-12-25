<?php

namespace Tests\Feature;

use App\Models\MasterData\Customer;
use App\Models\MasterData\Product;
use App\Models\MasterData\Unit;
use App\Models\Role;
use App\Models\Sales\SaleQuotation;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SaleQuotationTest extends TestCase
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
        $customer = Customer::create(['name' => 'Quoted customer', 'type' => 'company', 'currency' => 'MAD', 'city' => 'Agadir']);
        $product = Product::create(['name' => 'Quoted product', 'type' => 'stockable', 'tax_rate' => 20, 'sale_price' => 15, 'bar_code' => '6119998887721']);

        // the details are what the fields search besides the name
        $this->get(route('sales.salesquotations.create'))->assertOk()
            ->assertSee('data-picker="customer"', false)->assertSee(json_encode($customer->pickerDetails()))
            ->assertSee('data-picker="product"', false)->assertSee(json_encode($product->load('category')->pickerDetails()))
            ->assertSee('data-quick-title="New customer"', false)->assertSee('data-quick-title="New product"', false);

        $this->post(route('sales.salesquotations.store'), [
            'customer_id' => $customer->id, 'date' => '2026-12-25', 'currency' => 'MAD',
            'items' => [
                ['product_id' => $product->id, 'description' => 'Quoted product', 'quantity' => 2, 'price' => 15],
                ['product_id' => '', 'description' => 'Free text line', 'quantity' => 1, 'price' => 5],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $quotation = SaleQuotation::latest('id')->first();
        $this->assertEquals([$product->id, null], $quotation->items->pluck('product_id')->all());
        $this->get(route('sales.salesquotations.edit', $quotation))->assertOk()
            ->assertSee('<option value="' . $customer->id . '" data-details="' . e(json_encode($customer->pickerDetails())) . '" selected>', false)
            ->assertSee('Free text line');
    }

    public function test_a_product_created_from_the_form_brings_its_price_vat_and_unit(): void
    {
        $unit = Unit::create(['name' => 'Test box ' . uniqid(), 'abbreviation' => 'tbx', 'type' => 'count']);

        $response = $this->post(route('masterdata.products.store'), [
            'quick' => 1, 'name' => 'Created on the way', 'type' => 'stockable', 'unit_id' => $unit->unit_id,
            'purchase_price' => 5, 'sale_price' => 12.5, 'tax_rate' => 10,
        ])->assertSessionHasNoErrors()->assertOk();

        $data = $response->viewData('message')['data'];
        $this->assertEquals([12.5, 10, 'tbx'], [$data->price, $data->tax, $data->unit]);

        // without a unit the field stays empty instead of showing "null"
        $response = $this->post(route('masterdata.products.store'), [
            'quick' => 1, 'name' => 'Created without unit', 'type' => 'stockable', 'purchase_price' => 5, 'sale_price' => 12.5, 'tax_rate' => 10,
        ])->assertSessionHasNoErrors()->assertOk();
        $this->assertSame('', $response->viewData('message')['data']->unit);
    }
}
