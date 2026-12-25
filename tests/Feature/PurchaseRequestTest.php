<?php

namespace Tests\Feature;

use App\Models\MasterData\Product;
use App\Models\MasterData\Supplier;
use App\Models\Purchases\PurchaseRequest;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PurchaseRequestTest extends TestCase
{
    use DatabaseTransactions;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        $role = new Role(['name' => 'Test ' . uniqid(), 'permissions' => []]);
        $role->is_super = true;
        $role->save();
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'is_active' => true]));
        $this->supplier = Supplier::create(['name' => 'Request supplier', 'type' => 'company', 'currency' => 'MAD', 'payment_terms_days' => 30]);
    }

    private function input(array $lines, array $changes = []): array
    {
        return $changes + [
            'supplier_id' => $this->supplier->id, 'date' => '2026-12-23', 'priority' => 'medium',
            'status' => 'draft', 'currency' => 'MAD', 'lines' => $lines,
        ];
    }

    public function test_free_text_line_is_saved_and_reaches_the_quotation(): void
    {
        $product = Product::create(['name' => 'Request product', 'type' => 'stockable', 'tax_rate' => 20]);

        $this->post(route('purchases.purchasesrequests.store'), $this->input([
            ['product_id' => '', 'description' => 'Office cleaning', 'unit' => 'h', 'quantity' => 2, 'unit_price' => 50],
            ['product_id' => $product->id, 'description' => '', 'unit' => '', 'quantity' => 1, 'unit_price' => 10],
        ], ['description' => '', 'currency' => '']))->assertSessionHasNoErrors()->assertRedirect();

        $purchaseRequest = PurchaseRequest::latest('id')->first();
        $this->assertEquals(110, $purchaseRequest->total_amount);
        $this->assertNull($purchaseRequest->lines()->first()->product_id);

        $this->get(route('purchases.purchasesrequests.show', $purchaseRequest))->assertOk()->assertSee('Office cleaning');
        $this->get(route('purchases.purchasesrequests.edit', $purchaseRequest))->assertOk()->assertSee('Office cleaning');

        $purchaseRequest->update(['status' => 'approved']);
        $this->get(route('purchases.purchasesquotations.create', ['purchase_request_id' => $purchaseRequest->id]))
            ->assertOk()->assertSee('Office cleaning');
    }

    public function test_status_follows_the_buttons_and_approval_happens_on_the_request(): void
    {
        $lines = [['product_id' => '', 'description' => 'Chairs', 'quantity' => 1, 'unit_price' => 5]];
        $this->get(route('purchases.purchasesrequests.create'))->assertOk()
            ->assertSee('Submit for approval')->assertDontSee('<select name="status"', false);

        // nobody approves from the form
        $this->post(route('purchases.purchasesrequests.store'), $this->input($lines, ['status' => 'approved']))
            ->assertSessionHasErrors('status');

        $this->post(route('purchases.purchasesrequests.store'), $this->input($lines))->assertSessionHasNoErrors();
        $purchaseRequest = PurchaseRequest::latest('id')->first();
        $show = route('purchases.purchasesrequests.show', $purchaseRequest);
        $approve = route('purchases.purchasesrequests.approve', $purchaseRequest);
        $this->get($show)->assertOk()->assertDontSee($approve, false);

        $this->put(route('purchases.purchasesrequests.update', $purchaseRequest), $this->input($lines, ['status' => 'pending']))
            ->assertSessionHasNoErrors();
        $this->assertSame('pending', $purchaseRequest->refresh()->status);
        $this->get($show)->assertOk()->assertSee($approve, false)->assertSee('Rejection reason');

        $this->post($approve)->assertSessionHasNoErrors();
        $this->assertSame('approved', $purchaseRequest->refresh()->status);
    }

    public function test_line_needs_a_product_or_a_description(): void
    {
        $this->post(route('purchases.purchasesrequests.store'), $this->input([
            ['product_id' => '', 'description' => '', 'quantity' => 1, 'unit_price' => 0],
        ]))->assertSessionHasErrors(['lines.0.description' => 'Choose a product or enter a description on every line.']);
    }

    public function test_typed_lines_come_back_after_an_error(): void
    {
        $this->post(route('purchases.purchasesrequests.store'), $this->input([
            ['product_id' => '', 'description' => 'Kept line', 'quantity' => 1, 'unit_price' => 5],
        ]))->assertSessionHasNoErrors();
        $purchaseRequest = PurchaseRequest::latest('id')->first();

        $bad = $this->input([
            7 => ['product_id' => '', 'description' => 'Typed </script> line', 'unit' => 'box', 'quantity' => 3, 'unit_price' => 4],
        ], ['expected_date' => '2026-12-01']);

        foreach ([
            [route('purchases.purchasesrequests.create'), 'post', route('purchases.purchasesrequests.store')],
            [route('purchases.purchasesrequests.edit', $purchaseRequest), 'put', route('purchases.purchasesrequests.update', $purchaseRequest)],
        ] as [$page, $method, $action]) {
            $this->from($page)->$method($action, $bad)->assertRedirect($page)->assertSessionHasErrors('expected_date');

            $response = $this->get($page)->assertOk()->assertSee('alert-danger', false)->assertDontSee('Kept line');
            $this->assertStringContainsString('Typed \u003C\/script\u003E line', $response->getContent());
        }
    }
}
