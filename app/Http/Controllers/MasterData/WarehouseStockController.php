<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Models\MasterData\Warehouse;
use App\Models\MasterData\WarehouseStock;
use Illuminate\Http\Request;

/** Stock on hand, one line per warehouse and product. */
class WarehouseStockController extends Controller
{
    public function index(Request $request)
    {
        $quick = in_array($request->input('quick'), array_keys(WarehouseStock::QUICK_QUERIES), true)
            ? $request->input('quick')
            : null;

        $stocks = WarehouseStock::query()
            ->with(['product.unit', 'warehouse'])
            ->quick($quick)
            ->when($request->filled('search'), fn($q) => $q->whereHas('product', fn($p) => $p->search($request->input('search'))))
            ->when($request->filled('warehouse_id'), fn($q) => $q->where('warehouse_id', $request->input('warehouse_id')))
            ->join('products', 'products.id', '=', 'warehouse_stocks.product_id')
            ->join('warehouses', 'warehouses.id', '=', 'warehouse_stocks.warehouse_id')
            ->select('warehouse_stocks.*')
            ->orderBy('warehouses.name')
            ->orderBy('products.name')
            ->paginate(25)
            ->withQueryString();

        return view('masterdata.warehousesstocks.index', [
            'stocks' => $stocks,
            'warehouses' => Warehouse::with('location')->ordered()->get(),
            'quick' => $quick,
            // Counts of the ready-made lists (all lines, not just this page)
            'quickCounts' => collect(WarehouseStock::QUICK_QUERIES)
                ->map(fn($meta, $key) => WarehouseStock::query()->quick($key)->count()),
        ]);
    }
}
