<?php

namespace Tests\Feature;

use App\Models\MasterData\Category;
use App\Models\MasterData\Product;
use App\Models\MasterData\Warehouse;
use App\Models\MasterData\WarehouseStock;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class StockPagesTest extends TestCase
{
    use DatabaseTransactions;

    private function signIn(array $permissions): void
    {
        $role = Role::create(['name' => 'Test ' . uniqid(), 'permissions' => $permissions]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'is_active' => true]));
    }

    private function warehouse(string $name): Warehouse
    {
        return Warehouse::create(['name' => $name, 'code' => 'STK' . random_int(1000, 9999), 'type' => array_key_first(Warehouse::TYPES)]);
    }

    /** @param array<int, float> $quantities warehouse id => quantity */
    private function product(string $name, array $quantities = [], array $data = []): Product
    {
        $product = Product::create($data + ['name' => $name, 'type' => 'stockable', 'track_stock' => true, 'purchase_price' => 10, 'reorder_level' => 5]);
        foreach ($quantities as $warehouse => $quantity) {
            WarehouseStock::create(['product_id' => $product->id, 'warehouse_id' => $warehouse, 'quantity' => $quantity]);
        }

        return $product;
    }

    public function test_stock_by_product_shows_totals_and_quick_lists(): void
    {
        $this->signIn(['stock.view']);
        $a = $this->warehouse('Depot A')->id;
        $b = $this->warehouse('Depot B')->id;
        $category = Category::create(['name' => 'Stock category ' . uniqid()]);

        $this->product('Zz plenty', [$a => 7.5, $b => 5], ['category_id' => $category->id, 'max_stock' => 12]);
        $this->product('Zz few', [$a => 2]);
        $this->product('Zz gone');
        $this->product('Zz service', [], ['type' => 'service']);

        $lists = [
            '' => ['Zz few', 'Zz gone', 'Zz plenty'],
            'in_stock' => ['Zz few', 'Zz plenty'],
            'low_stock' => ['Zz few'],
            'out_of_stock' => ['Zz gone'],
            'over_max' => ['Zz plenty'],
            'unknown' => ['Zz few', 'Zz gone', 'Zz plenty'],
        ];
        foreach ($lists as $quick => $names) {
            $response = $this->get(route('stock.index', array_filter(['quick' => $quick, 'search' => 'Zz '])))->assertOk();
            $this->assertSame($names, $response->viewData('products')->pluck('name')->all(), "list '$quick'");
        }

        $this->get(route('stock.index', ['category_id' => $category->id]))->assertOk()
            ->assertSeeInOrder(['Zz plenty', 'Depot A', '7.5', 'Depot B', '5', '12.5', '125.00', 'In stock'])
            ->assertDontSee('Zz few');
    }

    public function test_stock_by_warehouse_shows_quantities_and_quick_lists(): void
    {
        $this->signIn(['stock.view']);
        $a = $this->warehouse('Depot A')->id;
        $b = $this->warehouse('Depot B')->id;
        $this->product('Zz one', [$a => 7.5, $b => 0]);
        $this->product('Zz two', [$a => -2]);

        foreach ([
            [[], ['Depot A Zz one', 'Depot A Zz two', 'Depot B Zz one']],
            [['quick' => 'in_stock'], ['Depot A Zz one']],
            [['quick' => 'empty'], ['Depot B Zz one']],
            [['quick' => 'negative'], ['Depot A Zz two']],
            [['warehouse_id' => $b], ['Depot B Zz one']],
        ] as [$filters, $lines]) {
            $response = $this->get(route('masterdata.warehousesstocks.index', $filters + ['search' => 'Zz ']))->assertOk();
            $this->assertSame($lines, $response->viewData('stocks')->map(fn($s) => $s->warehouse->name . ' ' . $s->product->name)->all(), json_encode($filters));
        }

        $this->get(route('masterdata.warehousesstocks.index', ['search' => 'Zz one']))->assertSeeInOrder(['Depot A', 'Zz one', '7.5', '75.00']);
    }

    public function test_stock_pages_need_the_stock_permission(): void
    {
        $this->signIn(['products.view']);
        $this->get(route('stock.index'))->assertForbidden();
        $this->get(route('masterdata.warehousesstocks.index'))->assertForbidden();
    }
}
