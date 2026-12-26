<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Models\MasterData\Category;
use App\Models\MasterData\Product;
use App\Models\MasterData\StockMovement;
use App\Models\MasterData\Supplier;
use App\Models\MasterData\Unit;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $quick = in_array($request->input('quick'), array_keys(Product::QUICK_QUERIES), true)
            ? $request->input('quick')
            : null;

        $products = Product::query()
            ->with(['category', 'unit'])
            ->select('products.*')
            ->selectRaw(Product::STOCK_SQL . ' as stock')
            ->quick($quick)
            ->search($request->input('search'))
            ->when($request->filled('category_id'), fn($q) => $q->where('category_id', $request->input('category_id')))
            ->when($request->filled('unit_id'), fn($q) => $q->where('unit_id', $request->input('unit_id')))
            ->when($request->filled('type'), fn($q) => $q->where('type', $request->input('type')))
            ->when($request->input('status') === 'active', fn($q) => $q->where('is_active', true))
            ->when($request->input('status') === 'inactive', fn($q) => $q->where('is_active', false))
            ->when($request->input('stock') === 'low', fn($q) => $q->quick('low_stock'))
            ->when($request->input('stock') === 'out', fn($q) => $q->quick('out_of_stock'))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $categories = Category::orderBy('name')->get(['id', 'name', 'code', 'default_tax_rate']);

        // Counts of the ready-made lists (all products, not just this page)
        $quickCounts = collect(Product::QUICK_QUERIES)
            ->map(fn($meta, $key) => Product::query()->quick($key)->count());

        return view('masterdata.products.index', compact('products', 'categories', 'quick', 'quickCounts'));
    }

    public function create()
    {
        return view('masterdata.products.create', ['product' => new Product()] + $this->formData());
    }

    public function store(Request $request)
    {
        $product = Product::create($this->validated($request));

        return $this->quickCreated($product->id, $product->name, [
            'details' => json_encode($product->pickerDetails()),
            // sales document lines fill these in when the product is chosen
            'price' => (float) $product->sale_price,
            'tax' => (float) $product->tax_rate,
            'unit' => (string) $product->unit_label,
        ]) ?? redirect()
            ->route('masterdata.products.show', $product)
            ->with('success', "Product {$product->name} created.");
    }

    public function show(Product $product)
    {
        $product->load(['category', 'unit', 'preferredSupplier', 'warehouseStocks.warehouse']);

        $stock = (float) $product->warehouseStocks->sum('quantity');

        $movements = StockMovement::with(['warehouse', 'sourceWarehouse'])
            ->where('product_id', $product->id)
            ->latest('date')->latest('id')
            ->limit(10)
            ->get();

        return view('masterdata.products.show', compact('product', 'stock', 'movements'));
    }

    public function edit(Product $product)
    {
        return view('masterdata.products.edit', compact('product') + $this->formData());
    }

    public function update(Request $request, Product $product)
    {
        $product->update($this->validated($request, $product));

        return redirect()
            ->route('masterdata.products.show', $product)
            ->with('success', "Product {$product->name} updated.");
    }

    public function destroy(Product $product)
    {
        if ($product->isUsed()) {
            return back()->with('error', "{$product->name} is used in documents or stock movements and cannot be deleted. Mark it as inactive instead.");
        }

        $product->warehouseStocks()->delete(); // only zero-quantity rows can remain here
        $product->delete();

        return redirect()
            ->route('masterdata.products.index')
            ->with('success', "Product {$product->name} deleted.");
    }

    private function formData(): array
    {
        return [
            'categories' => Category::with('parent')->ordered()->get(['id', 'code', 'name', 'parent_id', 'default_tax_rate']),
            'units' => Unit::with('baseUnit')->orderBy('name')->get(),
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code', 'phone', 'mobile', 'email', 'city']),
        ];
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:50', Rule::unique('products', 'code')->ignore($product)],
            'bar_code' => ['nullable', 'string', 'max:100', Rule::unique('products', 'bar_code')->ignore($product)],
            'type' => ['required', Rule::in(array_keys(Product::TYPES))],
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'brand' => 'nullable|string|max:100',

            'category_id' => 'nullable|exists:categories,id',
            'unit_id' => 'nullable|exists:units,unit_id',

            'purchase_price' => 'nullable|numeric|min:0',
            'sale_price' => 'nullable|numeric|min:0',
            'tax_rate' => ['required', 'numeric', Rule::in(Settings::taxRates())],

            'reorder_level' => 'nullable|integer|min:0',
            'max_stock' => 'nullable|integer|min:0|gte:reorder_level',

            'preferred_supplier_id' => 'nullable|exists:suppliers,id',
            'weight' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:5000',
        ], [
            'max_stock.gte' => 'The maximum stock must be greater than or equal to the reorder level.',
        ]);

        $data['is_active'] = $request->boolean('is_active');
        $data['track_stock'] = $data['type'] !== 'service' && $request->boolean('track_stock');
        $data['purchase_price'] = $data['purchase_price'] ?? 0;
        $data['sale_price'] = $data['sale_price'] ?? 0;
        $data['reorder_level'] = $data['reorder_level'] ?? 0;

        return $data;
    }
}
