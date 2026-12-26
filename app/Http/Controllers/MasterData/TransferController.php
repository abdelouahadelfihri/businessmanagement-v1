<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Models\MasterData\Product;
use App\Models\MasterData\Transfer;
use App\Models\MasterData\Warehouse;
use App\Models\MasterData\WarehouseStock;
use App\Traits\StockHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransferController extends Controller
{
    use StockHelper;

    public function index(Request $request)
    {
        $quick = in_array($request->input('quick'), array_keys(Transfer::QUICK_QUERIES), true)
            ? $request->input('quick')
            : null;

        $query = Transfer::with(['fromWarehouse', 'toWarehouse'])->withCount('lines')
            ->quick($quick)
            ->orderByDesc('transfer_date')->orderByDesc('id');

        if ($s = trim((string) $request->input('search'))) {
            $query->where(fn($q) => $q->where('transfer_number', 'like', "%{$s}%")
                ->orWhere('remarks', 'like', "%{$s}%")
                ->orWhereHas('lines.product', fn($p) => $p->where('name', 'like', "%{$s}%")));
        }
        foreach (['from_warehouse_id', 'to_warehouse_id', 'status'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->input($filter));
            }
        }
        if ($request->filled('date_from')) {
            $query->whereDate('transfer_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('transfer_date', '<=', $request->date_to);
        }

        return view('masterdata.transfers.index', [
            'transfers' => $query->paginate(15)->withQueryString(),
            'warehouses' => Warehouse::with('location')->ordered()->get(),
            'quick' => $quick,
            // Counts of the ready-made lists (all transfers, not just this page)
            'quickCounts' => collect(Transfer::QUICK_QUERIES)
                ->map(fn($meta, $key) => Transfer::query()->quick($key)->count()),
        ]);
    }

    public function create()
    {
        return view('masterdata.transfers.create', $this->formData(new Transfer(['transfer_date' => today()])));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $transfer = DB::transaction(function () use ($data, $request) {
            $transfer = new Transfer(['status' => 'draft', 'created_by' => Auth::id()]);
            $this->persist($transfer, $data);

            if ($this->wantsCompletion($request)) {
                $this->doComplete($transfer);
            }

            return $transfer;
        });

        return redirect()->route('masterdata.transfers.show', $transfer)
            ->with('success', $transfer->isDraft() ? 'Transfer saved as draft.' : 'Transfer completed: stock moved.');
    }

    public function show(Transfer $transfer)
    {
        $transfer->load([
            'fromWarehouse', 'toWarehouse', 'lines.product', 'createdBy', 'completedBy',
            'stockMovements.product', 'stockMovements.warehouse',
        ]);

        return view('masterdata.transfers.show', compact('transfer'));
    }

    public function edit(Transfer $transfer)
    {
        if (!$transfer->isDraft()) {
            return redirect()->route('masterdata.transfers.show', $transfer)
                ->with('error', 'Only draft transfers can be edited.');
        }

        return view('masterdata.transfers.edit', $this->formData($transfer));
    }

    public function update(Request $request, Transfer $transfer)
    {
        $data = $this->validated($request);

        $transfer = DB::transaction(function () use ($data, $request, $transfer) {
            $transfer = $this->lockDraft($transfer);
            $this->persist($transfer, $data);

            if ($this->wantsCompletion($request)) {
                $this->doComplete($transfer);
            }

            return $transfer;
        });

        return redirect()->route('masterdata.transfers.show', $transfer)
            ->with('success', $transfer->isDraft() ? 'Transfer updated.' : 'Transfer completed: stock moved.');
    }

    public function destroy(Transfer $transfer)
    {
        if (!$transfer->isDraft()) {
            return redirect()->route('masterdata.transfers.show', $transfer)
                ->with('error', 'Only draft transfers can be deleted. Cancel it instead.');
        }

        $transfer->delete(); // lines follow (cascade)

        return redirect()->route('masterdata.transfers.index')->with('success', 'Draft transfer deleted.');
    }

    /** Draft -> completed: the goods move from one warehouse to the other. */
    public function complete(Transfer $transfer)
    {
        DB::transaction(fn() => $this->doComplete($this->lockDraft($transfer)));

        return redirect()->route('masterdata.transfers.show', $transfer)
            ->with('success', 'Transfer completed: stock moved.');
    }

    /** Cancelling a completed transfer brings the goods back. */
    public function cancel(Request $request, Transfer $transfer)
    {
        $request->validate(['cancellation_reason' => 'nullable|string|max:255']);

        $cancelled = DB::transaction(function () use ($request, $transfer) {
            $transfer = Transfer::lockForUpdate()->findOrFail($transfer->id);

            if ($transfer->status === 'cancelled') {
                return false;
            }
            if ($transfer->status === 'posted') {
                $this->moveGoods($transfer, $transfer->to_warehouse_id, $transfer->from_warehouse_id, 'Cancelled transfer');
            }

            return $transfer->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancellation_reason' => $request->input('cancellation_reason'),
            ]);
        });

        return redirect()->route('masterdata.transfers.show', $transfer)
            ->with($cancelled ? 'success' : 'error', $cancelled ? 'Transfer cancelled.' : 'This transfer is already cancelled.');
    }

    /* ---------------- Helpers ---------------- */

    private function formData(Transfer $transfer): array
    {
        return [
            'transfer' => $transfer,
            'lines' => $transfer->exists
                ? $transfer->lines->map(fn($l) => ['product_id' => $l->product_id, 'quantity' => (float) $l->quantity])->all()
                : [[]],
            'warehouses' => Warehouse::with('location')->ordered()->get(),
            'products' => Product::with('category')->orderBy('name')->get(['id', 'name', 'code', 'bar_code', 'category_id', 'sale_price']),
            // [warehouse id => [product id => quantity]], shown next to each line
            'stock' => WarehouseStock::where('quantity', '!=', 0)->get()
                ->groupBy('warehouse_id')
                ->map(fn($rows) => $rows->pluck('quantity', 'product_id')),
        ];
    }

    /** "Save & complete" needs the same permission as the Complete button. */
    private function wantsCompletion(Request $request): bool
    {
        if (!$request->boolean('complete_now')) {
            return false;
        }

        abort_unless($request->user()?->canAccessRoute('masterdata.transfers.complete'), 403);

        return true;
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'from_warehouse_id' => 'required|exists:warehouses,id',
            'to_warehouse_id' => 'required|exists:warehouses,id|different:from_warehouse_id',
            'transfer_date' => 'required|date',
            'remarks' => 'nullable|string|max:2000',
            'lines' => 'required|array|min:1',
            'lines.*.product_id' => 'required|distinct|exists:products,id',
            'lines.*.quantity' => 'required|numeric|min:0.001|max:999999999',
        ], [
            'to_warehouse_id.different' => 'Choose two different warehouses.',
            'lines.*.product_id.distinct' => 'The same product is on several lines: use one line per product.',
        ], [
            'from_warehouse_id' => 'source warehouse',
            'to_warehouse_id' => 'destination warehouse',
            'lines.*.product_id' => 'product',
            'lines.*.quantity' => 'quantity',
        ]);
    }

    /** Must run inside a DB transaction. */
    private function persist(Transfer $transfer, array $data): void
    {
        $transfer->fill([
            'from_warehouse_id' => $data['from_warehouse_id'],
            'to_warehouse_id' => $data['to_warehouse_id'],
            'transfer_date' => $data['transfer_date'],
            'remarks' => $data['remarks'] ?? null,
        ])->save();

        $transfer->lines()->delete();
        $transfer->lines()->createMany(array_map(fn($l) => [
            'product_id' => $l['product_id'],
            'quantity' => round((float) $l['quantity'], 3),
        ], array_values($data['lines'])));
        $transfer->unsetRelation('lines');
    }

    /** Must run inside a DB transaction, on a draft already locked or just created. */
    private function doComplete(Transfer $transfer): void
    {
        $this->moveGoods($transfer, $transfer->from_warehouse_id, $transfer->to_warehouse_id, 'Transfer');

        $transfer->update([
            'status' => 'posted',
            'completed_by' => Auth::id(),
            'completed_at' => now(),
        ]);
    }

    /** Checks the stock, then records one movement out and one in per line. */
    private function moveGoods(Transfer $transfer, int $fromId, int $toId, string $label): void
    {
        // always the same lock order, so two transfers cannot block each other
        $lines = $transfer->lines()->with('product')->get()->sortBy('product_id');
        $errors = [];

        foreach ($lines as $line) {
            $available = $this->lockedStock($line->product_id, $fromId);

            if ($available + 0.0005 < (float) $line->quantity) {
                $errors[] = sprintf('%s (needed %s, available %s)',
                    $line->product->name ?? 'Product #' . $line->product_id, (float) $line->quantity, $available);
            }
        }

        if ($errors) {
            throw ValidationException::withMessages([
                'lines' => 'Insufficient stock in ' . Warehouse::find($fromId)?->name . ': ' . implode('; ', $errors) . '.',
            ]);
        }

        foreach ($lines as $line) {
            $common = [
                'product_id' => $line->product_id,
                'quantity' => $line->quantity,
                'reason' => "{$label} {$transfer->transfer_number}",
                'date' => today(),
            ];

            $transfer->stockMovements()->create($common + ['warehouse_id' => $fromId, 'type' => 'transfer_out']);
            $this->updateStock($line->product_id, $fromId, (float) $line->quantity, 'out');

            $transfer->stockMovements()->create($common + [
                'warehouse_id' => $toId, 'source_warehouse_id' => $fromId, 'type' => 'transfer_in',
            ]);
            $this->updateStock($line->product_id, $toId, (float) $line->quantity, 'in');
        }
    }

    /** Row lock: a double click must not move the goods twice. */
    private function lockDraft(Transfer $transfer): Transfer
    {
        $transfer = Transfer::lockForUpdate()->findOrFail($transfer->id);

        if (!$transfer->isDraft()) {
            throw ValidationException::withMessages(['status' => 'This transfer is no longer a draft.']);
        }

        return $transfer;
    }
}
