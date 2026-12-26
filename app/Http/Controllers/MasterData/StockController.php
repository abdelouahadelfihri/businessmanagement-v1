<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Models\MasterData\Category;
use App\Models\MasterData\Product;
use Illuminate\Http\Request;

/** Stock on hand of every product with stock tracking, all warehouses together. */
class StockController extends Controller
{
    public function index(Request $request)
    {
        $quick = in_array($request->input('quick'), array_keys(Product::STOCK_QUERIES), true)
            ? $request->input('quick')
            : null;

        $products = Product::query()
            ->where('track_stock', true)
            ->with([
                'category', 'unit',
                'warehouseStocks' => fn($q) => $q->where('quantity', '!=', 0)->with('warehouse')->orderBy('warehouse_id'),
            ])
            ->select('products.*')
            ->selectRaw(Product::STOCK_SQL . ' as stock')
            ->quick($quick)
            ->search($request->input('search'))
            ->when($request->filled('category_id'), fn($q) => $q->where('category_id', $request->input('category_id')))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('masterdata.stock.index', [
            'products' => $products,
            'categories' => Category::orderBy('name')->get(['id', 'name', 'code', 'default_tax_rate']),
            'quick' => $quick,
            // Counts of the ready-made lists (all tracked products, not just this page)
            'quickCounts' => collect(Product::STOCK_QUERIES)
                ->map(fn($meta, $key) => Product::where('track_stock', true)->quick($key)->count()),
            // Value at purchase price of the whole stock
            'totalValue' => (float) Product::where('track_stock', true)
                ->selectRaw('COALESCE(SUM(purchase_price * ' . Product::STOCK_SQL . '), 0) as value')->value('value'),
        ]);
    }
}
