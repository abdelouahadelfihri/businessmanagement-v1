<?php

namespace Tests\Feature;

use App\Models\MasterData\Customer;
use App\Models\MasterData\Supplier;
use App\Models\Purchases\PurchaseOrder;
use App\Models\Role;
use App\Models\Sales\SaleOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PartnerFormsTest extends TestCase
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

    private function input(array $changes = []): array
    {
        return $changes + [
            'type' => 'company', 'name' => 'Partner <b>', 'is_active' => 1, 'country' => '',
            'payment_terms_days' => 30, 'currency' => 'MAD', 'payment_method' => 'bank_transfer',
        ];
    }

    public function test_customer_is_saved_with_cleaned_input(): void
    {
        $this->get(route('masterdata.customers.create'))->assertOk()->assertSee('data-digits="15"', false);

        $this->post(route('masterdata.customers.store'), $this->input([
            'ice' => '991 234 567 000 089', 'website' => 'www.example.ma', 'credit_limit' => 1000, 'address' => 'Rue 1',
        ]))->assertSessionHasNoErrors();

        $customer = Customer::latest('id')->first();
        $this->assertSame('991234567000089', $customer->ice);
        $this->assertSame('https://www.example.ma', $customer->website);
        $this->assertSame(['email or phone'], $customer->missingDetails());

        $this->get(route('masterdata.customers.show', $customer))->assertOk()
            ->assertSee('Partner <b>')->assertSee('Credit used')->assertSee('email or phone')
            ->assertSee('customer_id=' . $customer->id, false);
        $this->get(route('masterdata.customers.edit', $customer))->assertOk()->assertSee('991234567000089');
        $this->put(route('masterdata.customers.update', $customer), $this->input(['website' => 'http://old.example.ma']))
            ->assertSessionHasNoErrors();
        $this->assertSame('http://old.example.ma', $customer->fresh()->website);
    }

    public function test_supplier_is_saved_with_cleaned_input(): void
    {
        $this->get(route('masterdata.suppliers.create'))->assertOk()->assertSee('data-digits="24"', false);

        $this->post(route('masterdata.suppliers.store'), $this->input([
            'rib' => str_repeat('1234 ', 6), 'swift' => 'bcma mamc', 'rating' => 4, 'phone' => '0522000000',
        ]))->assertSessionHasNoErrors();

        $supplier = Supplier::latest('id')->first();
        $this->assertSame(str_repeat('1234', 6), $supplier->rib);
        $this->assertSame('BCMAMAMC', $supplier->swift);
        $this->assertSame(['ICE', 'address'], $supplier->missingDetails());

        $this->get(route('masterdata.suppliers.show', $supplier))->assertOk()->assertSee($supplier->rib)->assertSee('ICE, address');
        $this->get(route('masterdata.suppliers.edit', $supplier))->assertOk()->assertSee('<option value="4" selected>', false);
    }

    public function test_errors_are_shown_next_to_the_field(): void
    {
        foreach (['customers', 'suppliers'] as $partner) {
            $this->from(route("masterdata.$partner.create"))->followingRedirects()
                ->post(route("masterdata.$partner.store"), $this->input(['ice' => '123', 'name' => '']))
                ->assertOk()
                ->assertSee('<div class="invalid-feedback">The ICE must be exactly 15 digits.</div>', false)
                ->assertSee('<div class="invalid-feedback">The name field is required.</div>', false);
        }
    }

    public function test_new_documents_start_with_the_partner_and_its_currency(): void
    {
        $customer = Customer::create(['name' => 'Euro client', 'currency' => 'EUR']);
        $supplier = Supplier::create(['name' => 'Euro supplier', 'currency' => 'EUR']);

        foreach ([
            route('sales.salesquotations.create', ['customer_id' => $customer->id]) => $customer->id,
            route('purchases.purchasesorders.create', ['supplier_id' => $supplier->id]) => $supplier->id,
        ] as $url => $id) {
            $response = $this->get($url)->assertOk()->assertSee('<option value="EUR" selected>', false);
            $this->assertMatchesRegularExpression('/<option value="' . $id . '"[^>]* selected>/', $response->getContent());
        }

        $this->get(route('purchases.purchasesorders.create', ['supplier_id' => 'x']))->assertOk();
    }

    public function test_order_figures_and_full_order_list(): void
    {
        $customer = Customer::create(['name' => 'Client', 'currency' => 'MAD']);
        $supplier = Supplier::create(['name' => 'Supplier', 'currency' => 'MAD']);
        $this->get(route('masterdata.customers.show', $customer))->assertOk()->assertSee('No orders yet.');

        // 12 counted orders (100 to 1200), one in euros, and others that must not be counted
        $amounts = array_map(fn($i) => [$i * 100, 'MAD', 'ok'], range(1, 12));
        array_push($amounts, [55, 'EUR', 'ok'], [1, 'MAD', 'draft'], [99999, 'MAD', 'cancelled']);
        foreach ($amounts as $i => [$total, $currency, $status]) {
            SaleOrder::create([
                'customer_id' => $customer->id, 'order_number' => "TST-SO-$i", 'date' => today()->subDays($i),
                'currency' => $currency, 'total' => $total, 'status' => $status === 'ok' ? 'confirmed' : $status,
            ]);
            PurchaseOrder::create([
                'supplier_id' => $supplier->id, 'po_number' => "TST-PO-$i", 'order_date' => today()->subDays($i),
                'currency' => $currency, 'total_amount' => $total, 'status' => $status === 'ok' ? 'approved' : $status,
            ]);
        }
        PurchaseOrder::create([
            'supplier_id' => $supplier->id, 'po_number' => 'TST-PO-P', 'order_date' => today()->subYear(),
            'currency' => 'MAD', 'total_amount' => 2, 'status' => 'pending_approval',
        ]);

        foreach (['customers' => $customer, 'suppliers' => $supplier] as $partner => $model) {
            $totals = $model->orderTotals()->keyBy('currency');
            $this->assertEquals([12, 100, 1200, 7800], [
                $totals['MAD']->orders_count, $totals['MAD']->smallest, $totals['MAD']->biggest, $totals['MAD']->total,
            ]);
            $this->assertEquals([1, 55, 55], [$totals['EUR']->orders_count, $totals['EUR']->smallest, $totals['EUR']->total]);

            $prefix = $partner === 'customers' ? 'TST-SO-' : 'TST-PO-';
            $this->get(route("masterdata.$partner.show", $model))->assertOk()
                ->assertSee('7,800.00 MAD')->assertSee('55.00 EUR')->assertSee('Total of 12 orders')
                ->assertSee($prefix . '0<', false)->assertDontSee($prefix . '14');
            $this->get(route("masterdata.$partner.show", [$model, 'orders_page' => 2]))->assertOk()
                ->assertSee($prefix . '14')->assertSee('99,999.00 MAD');

            // The edit page has the same figures, with the five latest orders
            $this->get(route("masterdata.$partner.edit", $model))->assertOk()
                ->assertSee("7,800.00 MAD")->assertSee("Total of 12 orders")->assertSee("See all")
                ->assertSee($prefix . "4<", false)->assertDontSee($prefix . "5<", false);
        }
    }
}
