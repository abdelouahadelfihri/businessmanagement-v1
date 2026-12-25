<?php

namespace Tests\Feature;

use App\Models\MasterData\Category;
use App\Models\MasterData\Customer;
use App\Models\MasterData\Location;
use App\Models\MasterData\Supplier;
use App\Models\MasterData\Warehouse;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ListFiltersTest extends TestCase
{
    use DatabaseTransactions;

    public function test_filters_on_related_records_are_searchable_and_keep_the_choice(): void
    {
        $role = new Role(['name' => 'Test ' . uniqid(), 'permissions' => []]);
        $role->is_super = true;
        $role->save();
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'is_active' => true]));

        $category = Category::create(['name' => 'Filter category', 'code' => 'FLT' . random_int(100, 999)]);
        Category::create(['name' => 'Filter child', 'parent_id' => $category->id]);
        $location = Location::create(['name' => 'Filter city', 'type' => array_key_first(Location::TYPES), 'city' => 'Agadir']);
        $warehouse = Warehouse::create(['name' => 'Filter depot', 'code' => 'FLW' . random_int(100, 999), 'type' => array_key_first(Warehouse::TYPES), 'location_id' => $location->location_id]);
        $supplier = Supplier::create(['name' => 'Filter supplier', 'type' => 'company', 'currency' => 'MAD', 'payment_terms_days' => 30, 'city' => 'Agadir', 'phone' => '0528000001']);
        $customer = Customer::create(['name' => 'Filter customer', 'type' => 'company', 'currency' => 'MAD', 'city' => 'Agadir']);

        foreach ([
            ['admin.users.index', 'role', $role],
            ['masterdata.categories.index', 'parent_id', $category],
            ['masterdata.products.index', 'category_id', $category],
            ['masterdata.stocksmovements.index', 'warehouse_id', $warehouse],
            ['masterdata.transfers.index', 'from_warehouse_id', $warehouse],
            ['masterdata.transfers.index', 'to_warehouse_id', $warehouse],
            ['masterdata.warehouses.index', 'location_id', $location],
            ['purchases.purchasescreditnotes.index', 'supplier_id', $supplier],
            ['purchases.purchasesquotations.index', 'supplier_id', $supplier],
            ['purchases.purchasesreturns.index', 'supplier_id', $supplier],
            ['purchases.purchasesreturns.index', 'warehouse_id', $warehouse],
            ['sales.salesdeliveries.index', 'warehouse_id', $warehouse],
            ['sales.salesinvoices.index', 'customer_id', $customer],
            ['sales.salesreturns.index', 'customer_id', $customer],
            ['sales.salesreturns.index', 'warehouse_id', $warehouse],
        ] as [$route, $filter, $record]) {
            $record = $record->fresh();
            $html = $this->get(route($route, [$filter => $record->getKey()]))->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/<select name="' . $filter . '"[^>]* data-picker="/', $html, "$route $filter");
            // the details would be incomplete if the page did not load the columns they need
            $this->assertStringContainsString(
                '<option value="' . $record->getKey() . '" data-details="' . e(json_encode($record->pickerDetails())) . '" selected>', $html, "$route $filter"
            );
        }
    }
}
