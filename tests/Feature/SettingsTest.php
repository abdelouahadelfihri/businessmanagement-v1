<?php

namespace Tests\Feature;

use App\Models\MasterData\Customer;
use App\Models\MasterData\Product;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::query()->delete(); // rolled back after each test
        Settings::flush();
    }

    protected function tearDown(): void
    {
        Settings::flush();
        parent::tearDown();
    }

    private function user(array $permissions = [], bool $super = false): User
    {
        $role = new Role(['name' => 'Test ' . uniqid(), 'permissions' => $permissions]);
        $role->is_super = $super;
        $role->save();

        return User::factory()->create(['role_id' => $role->id, 'is_active' => true]);
    }

    private function finance(array $changes = []): array
    {
        return $changes + [
            'currencies' => ['MAD', 'EUR', 'USD'], 'default_currency' => 0,
            'tax_rates' => ['0', '7', '10', '14', '20'], 'default_tax_rate' => 4,
        ];
    }

    private function documents(array $changes = []): array
    {
        return $changes + [
            'invoice_due_days' => 45, 'quotation_validity_days' => 12, 'delivery_days' => 3, 'payment_days' => 60,
            'sales_notes' => 'Thank you <b>', 'sales_terms' => 'Sales terms here',
            'purchase_notes' => 'Purchase notes here', 'purchase_terms' => 'Purchase terms here',
        ];
    }

    public function test_access_follows_the_permissions(): void
    {
        $this->actingAs($this->user())->get('/admin/settings')->assertForbidden();

        $viewer = $this->user(['settings.view']);
        $this->actingAs($viewer)->get('/admin/settings')->assertOk()->assertDontSee('bi-check-lg');
        $this->actingAs($viewer)->put('/admin/settings/finance', $this->finance())->assertForbidden();

        $editor = $this->user(['settings.view', 'settings.edit']);
        foreach (['', '/company', '/finance', '/documents'] as $path) {
            $this->actingAs($editor)->get('/admin/settings' . $path)->assertOk()->assertSee('bi-check-lg');
        }
        $this->actingAs($editor)->get('/admin/settings/other')->assertNotFound();
    }

    public function test_company_profile_and_logo(): void
    {
        Storage::fake('local');
        $user = $this->user([], true);
        $this->actingAs($user)->get('/company-logo')->assertNotFound();

        $this->actingAs($user)->put('/admin/settings/company', ['name' => 'Atlas SARL', 'ice' => '123'])
            ->assertSessionHasErrors('ice');

        $logo = UploadedFile::fake()->createWithContent('logo.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
        ));
        $this->actingAs($user)->put('/admin/settings/company', [
            'name' => 'Atlas SARL', 'ice' => '001 234 567 000 089', 'rib' => str_repeat('1234 ', 6), 'logo' => $logo,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('001234567000089', Settings::get('company.ice'));
        $path = Settings::get('company.logo');
        Storage::disk('local')->assertExists($path);
        $this->actingAs($this->user())->get('/company-logo')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($user)->get('/admin/settings')->assertSee('Atlas SARL')->assertSee('001234567000089');

        // Saving without a file keeps the logo; the checkbox removes it
        $this->actingAs($user)->put('/admin/settings/company', ['name' => 'Atlas SARL']);
        $this->assertSame($path, Settings::get('company.logo'));
        $this->actingAs($user)->put('/admin/settings/company', ['name' => 'Atlas SARL', 'remove_logo' => 1]);
        $this->assertNull(Settings::get('company.logo'));
        Storage::disk('local')->assertMissing($path);

        $this->actingAs($user)->put('/admin/settings/company', [
            'name' => 'Atlas SARL', 'logo' => UploadedFile::fake()->create('logo.svg', 1, 'image/svg+xml'),
        ])->assertSessionHasErrors('logo');
    }

    public function test_currency_and_vat_lists(): void
    {
        $user = $this->user([], true);

        $this->actingAs($user)->put('/admin/settings/finance', $this->finance([
            'currencies' => ['MAD', 'EUR', 'USD', 9 => 'gbp'], 'default_currency' => 9,
            'tax_rates' => ['20', '0', '7', '10', '14', 8 => '5.5'], 'default_tax_rate' => 8,
        ]))->assertSessionHasNoErrors();

        $this->assertSame('GBP', Settings::defaultCurrency());
        $this->assertEquals([0, 5.5, 7, 10, 14, 20], Settings::taxRates());
        $this->assertEquals(5.5, Settings::defaultTaxRate());

        $this->actingAs($user)->get(route('sales.salesquotations.create'))->assertOk()
            ->assertSee('<option value="GBP" selected>GBP</option>', false)->assertSee('tax_rate: 5.5', false);
        $this->actingAs($user)->get(route('masterdata.products.create'))->assertOk()
            ->assertSee('<option value="5.5" selected>5.5 %</option>', false);

        // The controllers accept the new values
        $this->actingAs($user)->postJson(route('masterdata.products.store'), ['tax_rate' => 5.5])->assertJsonMissingValidationErrors('tax_rate');
        $this->actingAs($user)->postJson(route('masterdata.customers.store'), ['currency' => 'GBP'])->assertJsonMissingValidationErrors('currency');
        $this->actingAs($user)->postJson(route('masterdata.customers.store'), ['currency' => 'JPY'])->assertJsonValidationErrors('currency');
    }

    public function test_invalid_or_used_values_are_refused(): void
    {
        $user = $this->user([], true);
        $put = fn(array $changes) => $this->actingAs($user)->put('/admin/settings/finance', $this->finance($changes));

        $put(['currencies' => ['MAD', 'mad']])->assertSessionHasErrors('currencies.1');
        $put(['currencies' => ['MADX']])->assertSessionHasErrors('currencies.0');
        $put(['default_currency' => 7])->assertSessionHasErrors('default_currency');
        $put(['currencies' => []])->assertSessionHasErrors('currencies');
        $put(['tax_rates' => ['120'], 'default_tax_rate' => 0])->assertSessionHasErrors('tax_rates.0');

        Customer::create(['name' => 'Euro customer', 'currency' => 'EUR']);
        Product::create(['name' => 'Seven', 'tax_rate' => 7, 'type' => array_key_first(Product::TYPES)]);
        $put(['currencies' => ['MAD', 'USD']])->assertSessionHasErrors('currencies');
        $put(['tax_rates' => ['0', '20'], 'default_tax_rate' => 1])->assertSessionHasErrors('tax_rates');
        $this->assertSame(['MAD', 'EUR', 'USD'], Settings::currencies());
    }

    public function test_document_defaults_fill_new_documents_only(): void
    {
        $user = $this->user([], true);
        $this->actingAs($user)->put('/admin/settings/documents', $this->documents(['delivery_days' => -1]))
            ->assertSessionHasErrors('delivery_days');
        $this->actingAs($user)->put('/admin/settings/documents', $this->documents())->assertSessionHasNoErrors();

        $this->get(route('sales.salesquotations.create'))->assertOk()->assertSee('Thank you <b>')->assertSee('Sales terms here')
            ->assertSee(now()->addDays(12)->format('Y-m-d'));
        $this->get(route('sales.salesorders.create'))->assertOk()->assertSee('Thank you <b>')
            ->assertSee(now()->addDays(3)->format('Y-m-d'));
        $this->get(route('purchases.purchasesorders.create'))->assertOk()->assertSee('Purchase notes here')->assertSee('Purchase terms here');
        $this->get(route('masterdata.customers.create'))->assertOk()->assertSee('value="45"', false);
        $this->get(route('masterdata.suppliers.create'))->assertOk()->assertSee('value="60"', false);

        // Sales flow: a quotation saved without notes, then an order and an invoice
        $customer = Customer::create(['name' => 'Client']);
        $line = ['description' => 'Service', 'quantity' => 1, 'price' => 100, 'tax_rate' => 20];
        $this->post(route('sales.salesquotations.store'), [
            'customer_id' => $customer->id, 'date' => now()->format('Y-m-d'), 'currency' => 'MAD', 'items' => [$line],
        ])->assertSessionHasNoErrors();
        $quote = \App\Models\Sales\SaleQuotation::latest('id')->first();
        $this->get(route('sales.salesquotations.edit', $quote))->assertOk()->assertDontSee('Thank you <b>');
        $this->get(route('sales.salesquotations.show', $quote))->assertOk()->assertSee('window.print()');

        $quote->update(['status' => 'accepted']);
        $this->get(route('sales.salesorders.from_quotation', $quote))->assertOk()->assertDontSee('Thank you <b>');

        $this->post(route('sales.salesorders.store'), [
            'customer_id' => $customer->id, 'date' => now()->format('Y-m-d'), 'currency' => 'MAD',
            'items' => [$line], 'confirm_now' => 1,
        ])->assertSessionHasNoErrors();
        $order = \App\Models\Sales\SaleOrder::latest('id')->first();
        $this->get(route('sales.salesinvoices.create', ['sales_order_id' => $order->id]))->assertOk()
            ->assertSee(now()->addDays(45)->format('Y-m-d'))->assertSee('Thank you <b>');
    }

    public function test_every_form_that_uses_settings_opens(): void
    {
        $this->actingAs($this->user([], true));

        foreach ([
            route('purchases.purchasesrequests.create'), route('purchases.purchasesquotations.create'), route('purchases.purchasesreceipts.create'),
            route('purchases.purchasesinvoices.create'), route('purchases.purchasescreditnotes.create'), route('crm.prospects.create'),
            route('masterdata.categories.create'), route('admin.dashboard'),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }
}
