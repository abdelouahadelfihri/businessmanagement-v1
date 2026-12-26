<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Models\MasterData\Product;
use App\Models\MasterData\StockMovement;
use App\Models\MasterData\Warehouse;
use App\Traits\StockHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stock journal, plus manual entries (opening stock, losses, stock counts).
 * Movements created by a document are read-only here: cancel the document instead.
 */
class StockMovementController extends Controller
{
    use StockHelper;

    public function index(Request $request)
    {
        $quick = in_array($request->input('quick'), array_keys(StockMovement::QUICK_QUERIES), true)
            ? $request->input('quick')
            : null;

        $query = StockMovement::with(['product', 'warehouse', 'sourceWarehouse'])
            ->quick($quick)
            ->orderByDesc('date')->orderByDesc('id');

        if ($s = trim((string) $request->input('search'))) {
            $query->where(fn($q) => $q->where('reason', 'like', "%{$s}%")
                ->orWhereHas('product', fn($p) => $p->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%")));
        }
        foreach (['product_id', 'warehouse_id', 'type'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->input($filter));
            }
        }
        if ($request->input('origin') === 'manual') {
            $query->whereNull('source_type');
        } elseif ($request->input('origin') === 'document') {
            $query->whereNotNull('source_type');
        }
        if ($request->filled('date_from')) {
            $query->whereDate('date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('date', '<=', $request->date_to);
        }

        return view('masterdata.stocksmovements.index', [
            'movements' => $query->paginate(25)->withQueryString(),
            'warehouses' => Warehouse::with('location')->ordered()->get(),
            'quick' => $quick,
            // Counts of the ready-made lists (all movements, not just this page)
            'quickCounts' => collect(StockMovement::QUICK_QUERIES)
                ->map(fn($meta, $key) => StockMovement::query()->quick($key)->count()),
        ]);
    }

    public function create()
    {
        return view('masterdata.stocksmovements.create', [
            'products' => Product::with('category')->orderBy('name')->get(['id', 'name', 'code', 'bar_code', 'category_id', 'sale_price']),
            'warehouses' => Warehouse::with('location')->ordered()->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'product_id' => 'required|exists:products,id',
            'warehouse_id' => 'required|exists:warehouses,id',
            'type' => 'required|in:in,out,count',
            // a stock count may find nothing left
            'quantity' => ['required', 'numeric', 'max:999999999', $request->input('type') === 'count' ? 'min:0' : 'min:0.001'],
            'reason' => 'nullable|string|max:200',
            'date' => 'required|date',
        ]);

        DB::transaction(function () use ($data) {
            $available = $this->lockedStock($data['product_id'], $data['warehouse_id']);
            $quantity = round((float) $data['quantity'], 3);

            if ($data['type'] === 'count') {
                // recorded as the difference, so the journal still adds up to the balance
                $difference = round($quantity - $available, 3);
                if ($difference == 0.0) {
                    throw ValidationException::withMessages([
                        'quantity' => "The stock is already {$available}: nothing to correct.",
                    ]);
                }
                $data['type'] = $difference > 0 ? 'in' : 'out';
                $data['quantity'] = abs($difference);
                $data['reason'] = "Stock count: {$quantity} counted, {$available} expected"
                    . (!empty($data['reason']) ? " ({$data['reason']})" : '');
                $data['reason'] = mb_substr($data['reason'], 0, 255);
            } else {
                $data['quantity'] = $quantity;
                $this->ensureEnough($available, $data['type'] === 'out' ? -$quantity : $quantity);
            }

            StockMovement::create($data);
            $this->updateStock($data['product_id'], $data['warehouse_id'], $data['quantity'], $data['type']);
        });

        return redirect()->route('masterdata.stocksmovements.index')->with('success', 'Movement recorded and stock updated.');
    }

    public function edit(StockMovement $movement)
    {
        if (!$movement->isManual()) {
            return $this->readOnly();
        }

        return view('masterdata.stocksmovements.edit', compact('movement'));
    }

    /** The product and the warehouse never change: delete the movement and enter a new one instead. */
    public function update(Request $request, StockMovement $movement)
    {
        if (!$movement->isManual()) {
            return $this->readOnly();
        }

        $data = $request->validate([
            'type' => 'required|in:in,out',
            'quantity' => 'required|numeric|min:0.001|max:999999999',
            'reason' => 'nullable|string|max:255',
            'date' => 'required|date',
        ]);
        $data['quantity'] = round((float) $data['quantity'], 3);

        DB::transaction(function () use ($movement, $data) {
            $movement = StockMovement::lockForUpdate()->findOrFail($movement->id);
            $before = $movement->signedQuantity();
            $movement->fill($data);
            $this->applyChange($movement, $movement->signedQuantity() - $before);
            $movement->save();
        });

        return redirect()->route('masterdata.stocksmovements.index')->with('success', 'Movement updated and stock corrected.');
    }

    public function destroy(StockMovement $movement)
    {
        if (!$movement->isManual()) {
            return $this->readOnly();
        }

        DB::transaction(function () use ($movement) {
            $movement = StockMovement::lockForUpdate()->findOrFail($movement->id);
            $this->applyChange($movement, -$movement->signedQuantity());
            $movement->delete();
        });

        return redirect()->route('masterdata.stocksmovements.index')->with('success', 'Movement deleted and stock corrected.');
    }

    /* ---------------- Helpers ---------------- */

    private function applyChange(StockMovement $movement, float $change): void
    {
        $change = round($change, 3);
        $this->ensureEnough($this->lockedStock($movement->product_id, $movement->warehouse_id), $change);

        if ($change != 0.0) {
            $this->updateStock($movement->product_id, $movement->warehouse_id, abs($change), $change > 0 ? 'in' : 'out');
        }
    }

    /** A manual entry may not push the stock below zero. */
    private function ensureEnough(float $available, float $change): void
    {
        if ($change < 0 && $available + $change < -0.0005) {
            throw ValidationException::withMessages([
                'quantity' => "Insufficient stock in this warehouse (available {$available}).",
            ]);
        }
    }

    private function readOnly()
    {
        return redirect()->route('masterdata.stocksmovements.index')
            ->with('error', 'This movement comes from a document. Cancel that document instead.');
    }
}
