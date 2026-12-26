<?php

namespace App\Http\Controllers\Purchases;

use App\Http\Controllers\Controller;
use App\Models\MasterData\Product;
use App\Models\MasterData\StockMovement;
use App\Models\MasterData\Supplier;
use App\Models\MasterData\Warehouse;
use App\Models\Purchases\PurchaseInvoice;
use App\Models\Purchases\PurchaseReceipt;
use App\Models\Purchases\PurchaseReceiptLine;
use App\Models\Purchases\PurchaseReturn;
use App\Models\Purchases\PurchaseReturnLine;
use App\Traits\StockHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PurchaseReturnController extends Controller
{
    use StockHelper;

    public function index(Request $request)
    {
        $quick = in_array($request->input('quick'), array_keys(PurchaseReturn::QUICK_QUERIES), true)
            ? $request->input('quick')
            : null;

        $query = PurchaseReturn::with(['supplier', 'receipt', 'warehouse'])
            ->quick($quick)
            ->orderByDesc('date')->orderByDesc('id');

        if ($s = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($s) {
                $q->where('return_number', 'like', "%{$s}%")
                    ->orWhere('reference', 'like', "%{$s}%")
                    ->orWhereHas('supplier', fn($c) => $c->where('name', 'like', "%{$s}%"))
                    ->orWhereHas('receipt', fn($r) => $r->where('receipt_number', 'like', "%{$s}%"));
            });
        }

        foreach (['warehouse_id', 'supplier_id', 'status', 'reason_type'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->input($filter));
            }
        }

        if ($request->filled('date_from')) {
            $query->whereDate('date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('date', '<=', $request->date_to);
        }

        $purchaseReturns = $query->paginate(15)->withQueryString();
        $warehouses = Warehouse::with('location')->orderBy('name')->get();
        $suppliers = Supplier::orderBy('name')->get();

        // Counts of the ready-made lists (all returns, not just this page)
        $quickCounts = collect(PurchaseReturn::QUICK_QUERIES)
            ->map(fn($meta, $key) => PurchaseReturn::query()->quick($key)->count());

        return view('purchases.purchasesreturns.index', compact('purchaseReturns', 'warehouses', 'suppliers', 'quick', 'quickCounts'));
    }

    public function create(Request $request)
    {
        $receipt = null;
        $lines = [];
        $prefill = [];
        $invoices = collect();

        if ($request->filled('purchase_receipt_id')) {
            $receipt = PurchaseReceipt::with(['supplier', 'items.product'])
                ->where('status', 'validated')
                ->findOrFail($request->purchase_receipt_id);
            $lines = $this->buildLines($receipt);

            if (collect($lines)->sum('returnable') <= 0) {
                return redirect()->route('purchases.purchasesreturns.create')
                    ->with('error', 'Nothing left to return on this receipt.');
            }

            // by default the goods leave from where they were received
            $prefill = ['warehouse_id' => $receipt->warehouse_id];
            $invoices = $this->invoicesFor($receipt);
        }

        $receipts = $receipt ? collect() : $this->returnableReceipts();
        $warehouses = Warehouse::with('location')->orderBy('name')->get();

        return view('purchases.purchasesreturns.create', compact(
            'receipt', 'receipts', 'lines', 'prefill', 'invoices', 'warehouses'
        ));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $return = DB::transaction(function () use ($data, $request) {
            $return = new PurchaseReturn();
            $return->status = 'draft';
            $return->created_by = Auth::id();

            $this->persist($return, (int) $data['purchase_receipt_id'], $data);

            if ($this->wantsValidation($request)) {
                $this->doValidate($return);
            }

            return $return;
        });

        return redirect()->route('purchases.purchasesreturns.show', $return)
            ->with('success', $return->status === 'validated'
                ? 'Return validated: stock updated.'
                : 'Return saved as draft.');
    }

    public function show(PurchaseReturn $purchaseReturn)
    {
        $purchaseReturn->load([
            'supplier', 'receipt', 'warehouse', 'invoice', 'lines.product',
            'stockMovements.product', 'createdBy', 'validatedBy',
        ]);

        return view('purchases.purchasesreturns.show', compact('purchaseReturn'));
    }

    public function edit(PurchaseReturn $purchaseReturn)
    {
        if (!$purchaseReturn->isDraft()) {
            return redirect()->route('purchases.purchasesreturns.show', $purchaseReturn)
                ->with('error', 'Only draft returns can be edited.');
        }

        $receipt = PurchaseReceipt::with(['supplier', 'items.product'])->findOrFail($purchaseReturn->purchase_receipt_id);
        $lines = $this->buildLines($receipt, $purchaseReturn);
        $prefill = [];
        $invoices = $this->invoicesFor($receipt);
        $warehouses = Warehouse::with('location')->orderBy('name')->get();

        return view('purchases.purchasesreturns.edit', compact(
            'purchaseReturn', 'receipt', 'lines', 'prefill', 'invoices', 'warehouses'
        ));
    }

    public function update(Request $request, PurchaseReturn $purchaseReturn)
    {
        if (!$purchaseReturn->isDraft()) {
            return redirect()->route('purchases.purchasesreturns.show', $purchaseReturn)
                ->with('error', 'Only draft returns can be edited.');
        }

        $data = $this->validated($request);

        DB::transaction(function () use ($purchaseReturn, $data, $request) {
            // the receipt never changes
            $this->persist($purchaseReturn, (int) $purchaseReturn->purchase_receipt_id, $data);

            if ($this->wantsValidation($request)) {
                $this->doValidate($purchaseReturn);
            }
        });

        return redirect()->route('purchases.purchasesreturns.show', $purchaseReturn)
            ->with('success', $purchaseReturn->status === 'validated'
                ? 'Return validated: stock updated.'
                : 'Return updated.');
    }

    public function destroy(PurchaseReturn $purchaseReturn)
    {
        if (!$purchaseReturn->isDraft()) {
            return redirect()->route('purchases.purchasesreturns.index')
                ->with('error', 'Only draft returns can be deleted. Cancel the return instead.');
        }

        DB::transaction(function () use ($purchaseReturn) {
            $purchaseReturn->lines()->delete();
            $purchaseReturn->delete();
        });

        return redirect()->route('purchases.purchasesreturns.index')->with('success', 'Draft return deleted.');
    }

    /** Draft -> Validated (goods leave the stock). Not named validate(): the base Controller has one. */
    public function validateReturn(PurchaseReturn $purchaseReturn)
    {
        if (!$purchaseReturn->isDraft()) {
            return back()->with('error', 'Only draft returns can be validated.');
        }

        if ($purchaseReturn->lines()->count() === 0) {
            return back()->with('error', 'This return has no lines.');
        }

        DB::transaction(fn() => $this->doValidate($purchaseReturn));

        return redirect()->route('purchases.purchasesreturns.show', $purchaseReturn)
            ->with('success', 'Return validated: stock updated.');
    }

    public function cancel(Request $request, PurchaseReturn $purchaseReturn)
    {
        $request->validate(['cancellation_reason' => 'nullable|string|max:255']);

        $cancelled = DB::transaction(function () use ($purchaseReturn, $request) {
            $locked = PurchaseReturn::lockForUpdate()->findOrFail($purchaseReturn->id);

            if (!in_array($locked->status, ['draft', 'validated'], true)) {
                return false;
            }

            if ($note = $locked->activeCreditNote()) {
                throw ValidationException::withMessages([
                    'status' => "Cancel credit note {$note->credit_note_number} first: it was made for this return.",
                ]);
            }

            // A validated return already took goods out of the stock: put them back.
            if ($locked->status === 'validated') {
                $this->recordStockMovements($locked, reverse: true);
            }

            return $locked->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancellation_reason' => $request->input('cancellation_reason'),
            ]);
        });

        if (!$cancelled) {
            return back()->with('error', 'This return cannot be cancelled.');
        }

        return redirect()->route('purchases.purchasesreturns.show', $purchaseReturn)->with('success', 'Return cancelled.');
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                             */
    /* ------------------------------------------------------------------ */

    /** "Save & validate" needs the same permission as the validate button. */
    private function wantsValidation(Request $request): bool
    {
        if (!$request->boolean('validate_now')) {
            return false;
        }

        abort_unless($request->user()?->canAccessRoute('purchases.purchasesreturns.validate'), 403);

        return true;
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'purchase_receipt_id' => ['required', Rule::exists('purchase_receipts', 'id')->where('status', 'validated')],
            'warehouse_id' => 'required|exists:warehouses,id',
            'date' => 'required|date',
            'reason_type' => ['required', Rule::in(array_keys(PurchaseReturn::REASONS))],
            'reason' => 'nullable|string|max:1000',
            'refund_method' => ['nullable', Rule::in(PurchaseReturn::REFUND_METHODS)],
            'purchase_invoice_id' => 'nullable|integer',
            'reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:2000',
            'internal_notes' => 'nullable|string|max:2000',
            'items' => 'required|array|min:1',
            'items.*.receipt_line_id' => 'required|integer',
            'items.*.quantity' => 'required|numeric|min:0',
        ]);
    }

    /** Validated receipts that still have something to return. */
    private function returnableReceipts()
    {
        $returned = PurchaseReturnLine::whereHas('purchaseReturn', fn($q) => $q->where('status', '!=', 'cancelled'))
            ->selectRaw('purchase_receipt_line_id, SUM(quantity) as qty')
            ->groupBy('purchase_receipt_line_id')
            ->pluck('qty', 'purchase_receipt_line_id');

        return PurchaseReceipt::with(['supplier', 'purchaseOrder', 'items'])
            ->where('status', 'validated')
            ->orderByDesc('id')
            ->get()
            ->filter(fn($receipt) => $receipt->items->contains(
                fn($line) => $this->acceptedQty($line) - (float) ($returned[$line->id] ?? 0) > 0.0005
            ))
            ->values();
    }

    private function invoicesFor(PurchaseReceipt $receipt)
    {
        return PurchaseInvoice::where('supplier_id', $receipt->supplier_id)
            ->where('status', 'validated')
            ->where(fn($q) => $q->where('purchase_receipt_id', $receipt->id)
                ->orWhere('purchase_order_id', $receipt->purchase_order_id))
            ->orderByDesc('id')
            ->get(['id', 'invoice_number', 'supplier_invoice_number', 'date', 'total', 'currency']);
    }

    /** Rejected goods never entered the stock, so only the accepted quantity can be returned. */
    private function acceptedQty(PurchaseReceiptLine $line): float
    {
        return max(0, (float) $line->received_quantity - (float) $line->rejected_quantity);
    }

    /** Quantity of a receipt line already on other non-cancelled returns. */
    private function returnedQty(int $receiptLineId, ?int $excludeReturnId = null): float
    {
        return (float) PurchaseReturnLine::where('purchase_receipt_line_id', $receiptLineId)
            ->whereHas('purchaseReturn', function ($q) use ($excludeReturnId) {
                $q->where('status', '!=', 'cancelled');
                if ($excludeReturnId) {
                    $q->where('id', '!=', $excludeReturnId);
                }
            })
            ->sum('quantity');
    }

    /** Rows shown in the form: accepted / already returned / returnable per receipt line. */
    private function buildLines(PurchaseReceipt $receipt, ?PurchaseReturn $return = null): array
    {
        $current = $return ? $return->lines()->get()->keyBy('purchase_receipt_line_id') : collect();
        $rows = [];

        foreach ($receipt->items as $line) {
            $accepted = $this->acceptedQty($line);
            if ($accepted <= 0) {
                continue;
            }

            $returned = $this->returnedQty($line->id, $return?->id);

            $rows[] = [
                'receipt_line_id' => $line->id,
                'product' => $line->product->name ?? null,
                'description' => $line->description,
                'unit' => $line->unit,
                'batch_number' => $line->batch_number,
                'accepted' => $accepted,
                'returned' => $returned,
                'returnable' => max(0, round($accepted - $returned, 3)),
                'quantity' => (float) ($current->get($line->id)->quantity ?? 0),
                'price' => (float) $line->unit_price,
                'discount_percent' => (float) $line->discount_percent,
                'tax_rate' => (float) $line->tax_rate,
            ];
        }

        return $rows;
    }

    /**
     * Recomputes everything server-side from the receipt lines (prices are never
     * taken from the browser), then saves the return header and its lines.
     * Must run inside a DB transaction.
     */
    private function persist(PurchaseReturn $return, int $receiptId, array $data): void
    {
        // Locked so two returns saved at the same time cannot both take the last units
        $receipt = PurchaseReceipt::lockForUpdate()->findOrFail($receiptId);
        $receiptLines = $receipt->items()->get()->keyBy('id');

        if (!empty($data['purchase_invoice_id'])
            && !$this->invoicesFor($receipt)->contains('id', (int) $data['purchase_invoice_id'])) {
            throw ValidationException::withMessages([
                'purchase_invoice_id' => 'This invoice does not belong to the selected receipt.',
            ]);
        }

        $computed = [];
        $subtotal = $tax = $discountTotal = 0.0;

        foreach ($data['items'] as $i => $item) {
            $qty = round((float) $item['quantity'], 3);
            if ($qty <= 0) {
                continue;
            }

            $line = $receiptLines->get((int) $item['receipt_line_id']);
            if (!$line || isset($computed[$line->id])) {
                throw ValidationException::withMessages(["items.$i.receipt_line_id" => 'Invalid receipt line.']);
            }

            $returnable = $this->acceptedQty($line) - $this->returnedQty($line->id, $return->exists ? $return->id : null);

            if ($qty > $returnable + 0.0005) {
                throw ValidationException::withMessages([
                    "items.$i.quantity" => 'Quantity exceeds what can still be returned (' . $this->fmt(max(0, $returnable)) . ').',
                ]);
            }

            $gross = $qty * (float) $line->unit_price;
            $lineDisc = $gross * (float) $line->discount_percent / 100;
            $lineNet = round($gross - $lineDisc, 2);
            $lineTax = round($lineNet * (float) $line->tax_rate / 100, 2);

            $subtotal += $lineNet;
            $tax += $lineTax;
            $discountTotal += $lineDisc;

            $computed[$line->id] = [
                'purchase_receipt_line_id' => $line->id,
                'product_id' => $line->product_id,
                'description' => $line->description,
                'unit' => $line->unit,
                'batch_number' => $line->batch_number,
                'quantity' => $qty,
                'unit_price' => $line->unit_price,
                'discount_percent' => $line->discount_percent,
                'tax_rate' => $line->tax_rate,
                'tax_amount' => $lineTax,
                'subtotal' => $lineNet,
                'total' => $lineNet + $lineTax,
                'sort_order' => count($computed),
            ];
        }

        if (!$computed) {
            throw ValidationException::withMessages([
                'items' => 'Enter a quantity greater than zero on at least one line.',
            ]);
        }

        $return->fill([
            'purchase_receipt_id' => $receipt->id,
            'purchase_invoice_id' => $data['purchase_invoice_id'] ?? null,
            'supplier_id' => $receipt->supplier_id,
            'warehouse_id' => $data['warehouse_id'],
            'currency' => $receipt->currency ?? 'MAD',
            'date' => $data['date'],
            'reference' => $data['reference'] ?? null,
            'reason_type' => $data['reason_type'],
            'reason' => $data['reason'] ?? null,
            'refund_method' => $data['refund_method'] ?? null,
            'notes' => $data['notes'] ?? null,
            'internal_notes' => $data['internal_notes'] ?? null,
            'subtotal' => round($subtotal, 2),
            'discount_total' => round($discountTotal, 2),
            'tax' => round($tax, 2),
            'total' => round($subtotal + $tax, 2),
        ]);

        if (!$return->return_number) {
            $return->return_number = PurchaseReturn::generateNumber();
        }

        $return->save();

        $return->lines()->delete();
        $return->lines()->createMany(array_values($computed));
    }

    /** Must run inside a DB transaction. */
    private function doValidate(PurchaseReturn $return): void
    {
        // Re-read under lock: a double click must not take the goods out twice
        if (PurchaseReturn::lockForUpdate()->findOrFail($return->id)->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Only draft returns can be validated.']);
        }

        $return->load('lines.product');
        $this->ensureStock($return);
        $this->recordStockMovements($return);

        $return->update([
            'status' => 'validated',
            'validated_by' => Auth::id(),
            'validated_at' => now(),
        ]);
    }

    /** The goods must still be in the chosen warehouse (they may have been sold or moved since). */
    private function ensureStock(PurchaseReturn $return): void
    {
        $errors = [];

        foreach ($return->lines->filter(fn($line) => Product::lineMovesStock($line))->groupBy('product_id') as $productId => $group) {
            $needed = (float) $group->sum('quantity');
            $available = (float) StockMovement::where('product_id', $productId)
                ->where('warehouse_id', $return->warehouse_id)
                ->sum(DB::raw("CASE WHEN type IN ('in', 'transfer_in') THEN quantity
                    WHEN type IN ('out', 'transfer_out') THEN -quantity ELSE 0 END"));

            if ($available + 0.0005 < $needed) {
                $errors[] = sprintf(
                    '%s (needed %s, available %s)',
                    $group->first()->product->name ?? 'Product #' . $productId,
                    $this->fmt($needed),
                    $this->fmt($available)
                );
            }
        }

        if ($errors) {
            throw ValidationException::withMessages([
                'items' => 'Insufficient stock in this warehouse: ' . implode('; ', $errors) . '.',
            ]);
        }
    }

    /**
     * One stock movement + balance update per line, same pattern as the receipts:
     *  - validation   => OUT (the goods go back to the supplier)
     *  - cancellation => IN  (reversal, history is kept)
     */
    private function recordStockMovements(PurchaseReturn $return, bool $reverse = false): void
    {
        $type = $reverse ? 'in' : 'out';
        $label = ($reverse ? 'Cancellation of purchase return ' : 'Purchase return ') . $return->return_number;

        // a cancellation only puts back what this return really took out
        $takenOut = $reverse ? $return->stockMovements()->where('type', 'out')->pluck('product_id') : null;
        $return->loadMissing('lines.product');

        foreach ($return->lines as $line) {
            if ($reverse ? !$takenOut->contains($line->product_id) : !Product::lineMovesStock($line)) {
                continue;
            }

            $return->stockMovements()->create([
                'product_id' => $line->product_id,
                'warehouse_id' => $return->warehouse_id,
                'type' => $type,
                'quantity' => $line->quantity,
                'reason' => $label,
                'date' => now(),
            ]);

            $this->updateStock($line->product_id, $return->warehouse_id, (float) $line->quantity, $type);
        }
    }

    private function fmt(float $v): string
    {
        return rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.');
    }
}
