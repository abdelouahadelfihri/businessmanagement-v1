<?php

namespace Tests\Feature;

use App\Models\MasterData\Product;
use App\Models\MasterData\Supplier;
use App\Models\Purchases\PurchaseQuotation;
use App\Models\Purchases\PurchaseRequest;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PurchaseQuotationTest extends TestCase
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

    private function supplier(string $name, string $city): Supplier
    {
        return Supplier::create(['name' => $name, 'type' => 'company', 'currency' => 'MAD', 'payment_terms_days' => 30, 'city' => $city]);
    }

    public function test_related_records_are_searchable(): void
    {
        $asked = $this->supplier('Asked supplier', 'Quotation City A');
        $other = $this->supplier('Other supplier', 'Quotation City B');
        $product = Product::create(['name' => 'Quoted product', 'type' => 'stockable', 'tax_rate' => 20, 'bar_code' => '6119998887776']);
        $purchaseRequest = PurchaseRequest::create([
            'supplier_id' => $asked->id, 'requested_by' => auth()->id(), 'date' => '2026-12-23', 'priority' => 'medium',
            'status' => 'approved', 'currency' => 'MAD', 'description' => 'Office chairs',
        ]);

        // the details are what the fields search besides the name
        $this->get(route('purchases.purchasesquotations.create'))->assertOk()
            ->assertSee('data-picker="product"', false)->assertSee('data-picker="purchase request"', false)
            ->assertSee(json_encode($product->load('category')->pickerDetails()))
            ->assertSee(json_encode($purchaseRequest->pickerDetails()));

        $this->post(route('purchases.purchasesquotations.store'), [
            'purchase_request_id' => $purchaseRequest->id, 'date' => '2026-12-23', 'currency' => 'MAD', 'suppliers' => [$asked->id],
            'items' => [['product_id' => $product->id, 'description' => 'Quoted product', 'quantity' => 2]], 'send_now' => 1,
        ])->assertSessionHasNoErrors();
        $quotation = PurchaseQuotation::latest('id')->first();
        $this->assertSame($purchaseRequest->id, $quotation->purchase_request_id);

        // only suppliers not asked yet are offered
        $show = route('purchases.purchasesquotations.show', $quotation);
        $this->get($show)->assertOk()->assertSee('data-picker="supplier"', false)
            ->assertSee('Quotation City B')->assertDontSee('Quotation City A');
        $this->post(route('purchases.purchasesquotations.invite', $quotation), ['supplier_id' => $other->id])->assertSessionHasNoErrors();
        $this->get($show)->assertOk()->assertDontSee('Quotation City B');
    }
}
