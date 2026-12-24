<?php

namespace Tests\Feature;

use App\Models\MasterData\Category;
use App\Models\MasterData\Supplier;
use App\Models\MasterData\Unit;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Creating a related record from the "+" button of another form. */
class QuickAddTest extends TestCase
{
    use DatabaseTransactions;

    private function signIn(array $permissions = [], bool $super = false): void
    {
        $role = new Role(['name' => 'Test ' . uniqid(), 'permissions' => $permissions]);
        $role->is_super = $super;
        $role->save();
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'is_active' => true]));
    }

    public function test_category_is_handed_back_to_the_form(): void
    {
        $this->signIn(super: true);
        $input = ['name' => 'Quick </script> ' . uniqid(), 'color' => '#112233', 'icon' => array_values(Category::ICONS)[0], 'is_active' => 1];

        $response = $this->post(route('masterdata.categories.store'), $input + ['quick' => 1])->assertOk();
        $message = $response->viewData('message');
        $this->assertSame(Category::latest('id')->value('id'), $message['id']);
        $this->assertSame($input['name'], $message['label']);
        $this->assertStringNotContainsString($input['name'], $response->getContent());

        $input['name'] .= ' 2';
        $this->post(route('masterdata.categories.store'), $input)->assertRedirect();
    }

    public function test_unit_and_supplier_are_handed_back_to_the_form(): void
    {
        $this->signIn(super: true);

        $message = $this->post(route('masterdata.units.store'), [
            'quick' => 1, 'name' => 'Quick unit', 'abbreviation' => 'qkx', 'type' => 'count', 'decimal_places' => 0, 'is_active' => 1,
        ])->assertOk()->viewData('message');
        $this->assertSame(Unit::where('abbreviation', 'qkx')->value('unit_id'), $message['id']);
        $this->assertSame('Quick unit (qkx)', $message['label']);

        $message = $this->post(route('masterdata.suppliers.store'), [
            'quick' => 1, 'type' => 'company', 'name' => 'Quick supplier', 'is_active' => 1, 'country' => '',
            'payment_terms_days' => 30, 'currency' => 'MAD', 'payment_method' => 'bank_transfer',
        ])->assertOk()->viewData('message');
        $supplier = Supplier::find($message['id']);
        $this->assertSame("Quick supplier ({$supplier->code})", $message['label']);
    }

    public function test_button_needs_the_create_permission(): void
    {
        $this->signIn(['products.create', 'units.create']);

        $this->get(route('masterdata.products.create'))->assertOk()
            ->assertSee('data-quick-title="New unit"', false)
            ->assertDontSee('data-quick-title="New category"', false)
            ->assertDontSee('data-quick-title="New supplier"', false);
    }

    public function test_product_form_fields_are_searchable_with_details(): void
    {
        $this->signIn(super: true);
        $supplier = Supplier::create(['name' => 'Picker "supplier"', 'type' => 'company', 'mobile' => '0600112233', 'city' => 'Fès', 'currency' => 'MAD', 'payment_terms_days' => 30]);

        $this->get(route('masterdata.products.create'))->assertOk()
            ->assertSee('data-picker="category"', false)
            ->assertSee('data-picker="unit"', false)
            ->assertSee('data-picker="supplier"', false)
            ->assertSee(json_encode(['Phone' => '0600112233', 'Email' => null, 'City' => 'Fès']))
            ->assertSee("{$supplier->name} ({$supplier->code})");
    }

    public function test_role_created_from_the_user_form_stays_within_own_permissions(): void
    {
        $this->signIn(['users.create', 'users.edit', 'users.view', 'roles.create', 'products.view']);
        $this->get(route('admin.users.create'))->assertOk()->assertSee('data-quick-title="New role"', false);

        $message = $this->post(route('admin.roles.store'), [
            'quick' => 1, 'name' => 'Quick role ' . uniqid(), 'permissions' => ['products.view', 'products.delete'],
        ])->assertOk()->viewData('message');
        $this->assertSame(['products.view'], Role::find($message['id'])->permissions);

        // the new role can be given to a user straight away
        $this->get(route('admin.users.create'))->assertSee($message['label']);

        // nobody changes their own role, so no button there
        $this->get(route('admin.users.edit', auth()->user()))->assertOk()->assertDontSee('data-quick-title="New role"', false);
    }
}
