<?php

namespace App\Http\Controllers\Purchases;

use App\Http\Controllers\Controller;
use App\Models\MasterData\Product;
use App\Models\MasterData\Supplier;
use App\Models\Purchases\PurchaseCreditNote;
use App\Models\Purchases\PurchaseInvoice;
use App\Models\Purchases\PurchaseReturn;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PurchaseCreditNoteController extends Controller
{
    public function index(Request $request)
    {
        $quick = in_array($request->input('quick'), array_keys(PurchaseCreditNote::QUICK_QUERIES), true)
            ? $request->input('quick')
            : null;

        $query = PurchaseCreditNote::with(['supplier', 'purchaseReturn', 'invoice'])
            ->quick($quick)
            ->orderByDesc('date')->orderByDesc('id');

        if ($s = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($s) {
                $q->where('credit_note_number', 'like', "%{$s}%")
                    ->orWhere('supplier_credit_number', 'like', "%{$s}%")
                    ->orWhereHas('supplier', fn($x) => $x->where('name', 'like', "%{$s}%"))
                    ->orWhereHas('purchaseReturn', fn($x) => $x->where('return_number', 'like', "%{$s}%"))
                    ->orWhereHas('invoice', fn($x) => $x->where('invoice_number', 'like', "%{$s}%"));
            });
        }

        foreach (['supplier_id', 'status', 'reason_type'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->input($filter));
            }
        }

        if ($request->boolean('unused')) {
            $query->quick('to_use');
        }
        if ($request->filled('date_from')) {
            $query->whereDate('date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('date', '<=', $request->date_to);
        }

        $creditNotes = $query->paginate(15)->withQueryString();
        $suppliers = Supplier::orderBy('name')->get(['id', 'name', 'phone', 'mobile', 'email', 'city']);

        // Counts of the ready-made lists (all credit notes, not just this page)
        $quickCounts = collect(PurchaseCreditNote::QUICK_QUERIES)
            ->map(fn($meta, $key) => PurchaseCreditNote::query()->quick($key)->count());

        return view('purchases.purchasescreditnotes.index', compact('creditNotes', 'suppliers', 'quick', 'quickCounts'));
    }

    /** Step 1: pick a return, an invoice or a supplier. Step 2: the form, prefilled from that choice. */
    public function create(Request $request)
    {
        $note = new PurchaseCreditNote(['date' => today(), 'currency' => Settings::defaultCurrency()]);
        $lines = [];

        if ($request->filled('purchase_return_id')) {
            $return = PurchaseReturn::with(['lines', 'invoice'])->where('status', 'validated')
                ->findOrFail($request->purchase_return_id);

            if ($existing = $return->activeCreditNote()) {
                return redirect()->route('purchases.purchasescreditnotes.show', $existing)
                    ->with('error', "Return {$return->return_number} already has this credit note.");
            }

            $note->fill([
                'supplier_id' => $return->supplier_id,
                'purchase_return_id' => $return->id,
                'purchase_invoice_id' => $return->purchase_invoice_id,
                'currency' => $return->currency,
                'reason_type' => 'return',
            ]);
            $lines = $return->lines->map(fn($l) => $this->formLine($l, $l->unit_price))->all();
        } elseif ($request->filled('purchase_invoice_id')) {
            $invoice = PurchaseInvoice::with('items')->where('status', 'validated')->whereNotNull('supplier_id')
                ->findOrFail($request->purchase_invoice_id);

            $note->fill([
                'supplier_id' => $invoice->supplier_id,
                'purchase_invoice_id' => $invoice->id,
                'currency' => $invoice->currency,
            ]);
            $lines = $invoice->items->map(fn($l) => $this->formLine($l, $l->price))->all();
        } elseif ($request->filled('supplier_id')) {
            $note->supplier_id = Supplier::findOrFail($request->supplier_id)->id;
        } else {
            return view('purchases.purchasescreditnotes.create', [
                'note' => null,
                'returns' => PurchaseReturn::with(['supplier', 'receipt'])->where('status', 'validated')
                    ->whereDoesntHave('creditNotes', fn($q) => $q->where('status', '!=', 'cancelled'))
                    ->latest('id')->get(),
                'invoices' => PurchaseInvoice::with('supplier')->where('status', 'validated')
                    ->whereNotNull('supplier_id')->latest('id')->get(),
                'suppliers' => Supplier::orderBy('name')->get(['id', 'name', 'phone', 'mobile', 'email', 'city']),
            ]);
        }

        return view('purchases.purchasescreditnotes.create', $this->formData($note, $lines));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $note = DB::transaction(function () use ($data, $request) {
            $note = new PurchaseCreditNote([
                'supplier_id' => $data['supplier_id'],
                'purchase_return_id' => $data['purchase_return_id'] ?? null,
                'status' => 'draft',
                'created_by' => Auth::id(),
            ]);
            $this->persist($note, $data);

            if ($this->wantsValidation($request)) {
                $this->doValidate($note);
            }

            return $note;
        });

        return redirect()->route('purchases.purchasescreditnotes.show', $note)
            ->with('success', $note->isDraft() ? 'Credit note saved as draft.' : $this->validatedMessage($note));
    }

    public function show(PurchaseCreditNote $creditNote)
    {
        $creditNote->load([
            'supplier', 'purchaseReturn', 'invoice', 'lines.product',
            'allocations.invoice', 'createdBy', 'validatedBy',
        ]);

        $openInvoices = $creditNote->remaining > 0
            ? $this->invoicesFor($creditNote->supplier_id)
                ->where('currency', $creditNote->currency)
                ->filter(fn($i) => $i->balance_due > 0)
            : collect();

        return view('purchases.purchasescreditnotes.show', compact('creditNote', 'openInvoices'));
    }

    public function edit(PurchaseCreditNote $creditNote)
    {
        if (!$creditNote->isDraft()) {
            return redirect()->route('purchases.purchasescreditnotes.show', $creditNote)
                ->with('error', 'Only draft credit notes can be edited.');
        }

        $lines = $creditNote->lines->map(fn($l) => $this->formLine($l, $l->unit_price))->all();

        return view('purchases.purchasescreditnotes.edit', $this->formData($creditNote, $lines));
    }

    public function update(Request $request, PurchaseCreditNote $creditNote)
    {
        $data = $this->validated($request, $creditNote);

        $note = DB::transaction(function () use ($creditNote, $data, $request) {
            $note = $this->lockDraft($creditNote);
            $this->persist($note, $data); // supplier and return never change

            if ($this->wantsValidation($request)) {
                $this->doValidate($note);
            }

            return $note;
        });

        return redirect()->route('purchases.purchasescreditnotes.show', $note)
            ->with('success', $note->isDraft() ? 'Credit note updated.' : $this->validatedMessage($note));
    }

    public function destroy(PurchaseCreditNote $creditNote)
    {
        if (!$creditNote->isDraft()) {
            return redirect()->route('purchases.purchasescreditnotes.show', $creditNote)
                ->with('error', 'Only draft credit notes can be deleted. Cancel it instead.');
        }

        $creditNote->delete(); // lines follow (cascade)

        return redirect()->route('purchases.purchasescreditnotes.index')->with('success', 'Draft credit note deleted.');
    }

    /** Not named validate(): the base Controller already has one. */
    public function validateNote(PurchaseCreditNote $creditNote)
    {
        $note = DB::transaction(function () use ($creditNote) {
            $note = $this->lockDraft($creditNote);
            $this->doValidate($note);

            return $note;
        });

        return redirect()->route('purchases.purchasescreditnotes.show', $note)
            ->with('success', $this->validatedMessage($note));
    }

    /** Use the remaining credit on an open invoice of the same supplier. */
    public function apply(Request $request, PurchaseCreditNote $creditNote)
    {
        $data = $request->validate([
            'purchase_invoice_id' => 'required|integer',
            'amount' => 'required|numeric|min:0.01',
        ]);
        $amount = round((float) $data['amount'], 2);

        DB::transaction(function () use ($creditNote, $data, $amount) {
            $note = $this->lockWithCredit($creditNote);
            $invoice = $this->lockInvoice($note, (int) $data['purchase_invoice_id']);
            $max = min($note->remaining, $invoice->balance_due);

            if ($amount > $max) {
                throw ValidationException::withMessages([
                    'amount' => 'At most ' . number_format(max(0, $max), 2) . ' can be applied to this invoice.',
                ]);
            }

            $this->allocate($note, $invoice, $amount);
        });

        return redirect()->route('purchases.purchasescreditnotes.show', $creditNote)
            ->with('success', 'Credit applied to the invoice.');
    }

    /** The supplier paid (part of) the remaining credit back. */
    public function refund(Request $request, PurchaseCreditNote $creditNote)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'refund_method' => ['required', Rule::in(array_keys(PurchaseInvoice::PAYMENT_METHODS))],
            'refunded_at' => 'required|date',
        ]);
        $amount = round((float) $data['amount'], 2);

        DB::transaction(function () use ($creditNote, $data, $amount) {
            $note = $this->lockWithCredit($creditNote);

            if ($amount > $note->remaining) {
                throw ValidationException::withMessages([
                    'amount' => 'Only ' . number_format($note->remaining, 2) . ' of credit is left.',
                ]);
            }

            $note->update([
                'amount_refunded' => round((float) $note->amount_refunded + $amount, 2),
                'refund_method' => $data['refund_method'],
                'refunded_at' => $data['refunded_at'],
            ]);
        });

        return redirect()->route('purchases.purchasescreditnotes.show', $creditNote)
            ->with('success', 'Supplier refund recorded.');
    }

    /** Cancelling a validated credit note makes its invoices due again. */
    public function cancel(Request $request, PurchaseCreditNote $creditNote)
    {
        $request->validate(['cancellation_reason' => 'nullable|string|max:255']);

        $error = DB::transaction(function () use ($creditNote, $request) {
            $note = PurchaseCreditNote::lockForUpdate()->findOrFail($creditNote->id);

            if (!in_array($note->status, ['draft', 'validated'], true)) {
                return 'This credit note cannot be cancelled.';
            }
            if ((float) $note->amount_refunded > 0) {
                return 'The supplier already refunded part of this credit note: it cannot be cancelled.';
            }

            foreach ($note->allocations()->orderBy('purchase_invoice_id')->get() as $allocation) {
                $invoice = PurchaseInvoice::lockForUpdate()->findOrFail($allocation->purchase_invoice_id);
                $invoice->amount_credited = round((float) $invoice->amount_credited - (float) $allocation->amount, 2);
                $invoice->refreshPaymentStatus();
                $invoice->save();
                $allocation->delete();
            }

            $note->update([
                'status' => 'cancelled',
                'amount_applied' => 0,
                'cancelled_at' => now(),
                'cancellation_reason' => $request->input('cancellation_reason'),
            ]);

            return null;
        });

        return redirect()->route('purchases.purchasescreditnotes.show', $creditNote)
            ->with($error ? 'error' : 'success', $error ?? 'Credit note cancelled.');
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                             */
    /* ------------------------------------------------------------------ */

    private function formData(PurchaseCreditNote $note, array $lines): array
    {
        $note->loadMissing(['supplier', 'purchaseReturn']);

        return [
            'note' => $note,
            'lines' => $lines ?: [[]],
            'invoices' => $this->invoicesFor($note->supplier_id),
            'products' => Product::with('category')->orderBy('name')->get(['id', 'name', 'code', 'bar_code', 'category_id', 'sale_price']),
        ];
    }

    private function formLine($line, $price): array
    {
        return [
            'product_id' => $line->product_id,
            'description' => $line->description,
            'unit' => $line->unit,
            'quantity' => (float) $line->quantity,
            'unit_price' => (float) $price,
            'discount_percent' => (float) $line->discount_percent,
            'tax_rate' => (float) $line->tax_rate,
        ];
    }

    private function invoicesFor(int $supplierId)
    {
        return PurchaseInvoice::where('supplier_id', $supplierId)->where('status', 'validated')->latest('id')->get();
    }

    private function wantsValidation(Request $request): bool
    {
        if (!$request->boolean('validate_now')) {
            return false;
        }

        // same permission as the Validate button
        abort_unless($request->user()?->canAccessRoute('purchases.purchasescreditnotes.validate'), 403);

        return true;
    }

    private function validated(Request $request, ?PurchaseCreditNote $note = null): array
    {
        return $request->validate([
            'supplier_id' => [$note ? 'exclude' : 'required', 'exists:suppliers,id'],
            'purchase_return_id' => [$note ? 'exclude' : 'nullable', 'integer'],
            'purchase_invoice_id' => 'nullable|integer',
            'supplier_credit_number' => 'nullable|string|max:100',
            'date' => 'required|date',
            'currency' => ['required', Rule::in(Settings::currencies())],
            'reason_type' => ['required', Rule::in(array_keys(PurchaseCreditNote::REASONS))],
            'reason' => 'nullable|string|max:1000',
            'notes' => 'nullable|string|max:2000',
            'internal_notes' => 'nullable|string|max:2000',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'nullable|exists:products,id',
            'items.*.description' => 'required|string|max:255',
            'items.*.unit' => 'nullable|string|max:30',
            'items.*.quantity' => 'required|numeric|min:0.001|max:999999999',
            'items.*.unit_price' => 'required|numeric|min:0|max:999999999',
            'items.*.discount_percent' => 'nullable|numeric|between:0,100',
            'items.*.tax_rate' => 'nullable|numeric|between:0,100',
        ], [], [
            'items.*.description' => 'line description',
            'items.*.quantity' => 'line quantity',
            'items.*.unit_price' => 'line price',
        ]);
    }

    /** Computes the totals, checks the limits and saves. Must run inside a DB transaction. */
    private function persist(PurchaseCreditNote $note, array $data): void
    {
        $rows = [];
        $subtotal = $tax = 0.0;

        foreach (array_values($data['items']) as $i => $item) {
            $qty = round((float) $item['quantity'], 3);
            $price = round((float) $item['unit_price'], 2);
            $discount = round((float) ($item['discount_percent'] ?? 0), 2);
            $rate = round((float) ($item['tax_rate'] ?? 0), 2);
            $net = round($qty * $price * (1 - $discount / 100), 2);
            $lineTax = round($net * $rate / 100, 2);

            $subtotal += $net;
            $tax += $lineTax;

            $rows[] = [
                'product_id' => $item['product_id'] ?? null,
                'description' => $item['description'],
                'unit' => $item['unit'] ?? null,
                'quantity' => $qty,
                'unit_price' => $price,
                'discount_percent' => $discount,
                'tax_rate' => $rate,
                'tax_amount' => $lineTax,
                'subtotal' => $net,
                'total' => $net + $lineTax,
                'sort_order' => $i,
            ];
        }

        $note->fill([
            'purchase_invoice_id' => $data['purchase_invoice_id'] ?? null,
            'supplier_credit_number' => $data['supplier_credit_number'] ?? null,
            'date' => $data['date'],
            'currency' => $data['currency'],
            'reason_type' => $data['reason_type'],
            'reason' => $data['reason'] ?? null,
            'notes' => $data['notes'] ?? null,
            'internal_notes' => $data['internal_notes'] ?? null,
            'subtotal' => round($subtotal, 2),
            'tax' => round($tax, 2),
            'total' => round($subtotal + $tax, 2),
        ]);

        $this->checkLimits($note);

        if (!$note->credit_note_number) {
            $note->credit_note_number = PurchaseCreditNote::generateNumber();
        }

        $note->save();
        $note->lines()->delete();
        $note->lines()->createMany($rows);
        $note->unsetRelation('lines');
    }

    /**
     * A credit note cannot exceed the return it settles, nor can the credit notes
     * of one invoice together exceed that invoice. Must run inside a DB transaction.
     */
    private function checkLimits(PurchaseCreditNote $note): void
    {
        $fail = fn(string $field, string $message) => throw ValidationException::withMessages([$field => $message]);

        if ((float) $note->total <= 0) {
            $fail('items', 'The credit note total must be greater than zero.');
        }

        if ($note->purchase_return_id) {
            $return = PurchaseReturn::lockForUpdate()->find($note->purchase_return_id);

            if (!$return || $return->status !== 'validated' || $return->supplier_id != $note->supplier_id) {
                $fail('purchase_return_id', 'The return must be validated and belong to this supplier.');
            }
            if ($return->currency !== $note->currency) {
                $fail('currency', "The currency must be {$return->currency}, like the return.");
            }
            if ($other = $return->activeCreditNote($note->id)) {
                $fail('purchase_return_id', "This return already has credit note {$other->credit_note_number}.");
            }
            if ((float) $note->total > (float) $return->total) {
                $fail('items', 'The total cannot exceed the return total (' . number_format($return->total, 2) . ').');
            }
        }

        if ($note->purchase_invoice_id) {
            $invoice = $this->lockInvoice($note, (int) $note->purchase_invoice_id);

            $already = (float) PurchaseCreditNote::where('purchase_invoice_id', $invoice->id)
                ->where('status', '!=', 'cancelled')
                ->when($note->exists, fn($q) => $q->where('id', '!=', $note->id))
                ->sum('total');
            $left = round((float) $invoice->total - $already, 2);

            if ((float) $note->total > $left) {
                $fail('items', 'The total cannot exceed what is left to credit on this invoice (' . number_format(max(0, $left), 2) . ').');
            }
        }
    }

    /** Must run inside a DB transaction, on a credit note already locked or just created. */
    private function doValidate(PurchaseCreditNote $note): void
    {
        // the return or the invoice may have changed since the draft was saved
        $this->checkLimits($note);

        $note->update([
            'status' => 'validated',
            'validated_by' => Auth::id(),
            'validated_at' => now(),
        ]);

        if ($note->purchase_invoice_id) {
            $invoice = $this->lockInvoice($note, (int) $note->purchase_invoice_id);
            $amount = min($note->remaining, $invoice->balance_due);

            // an invoice already paid leaves the credit available for another one
            if ($amount > 0) {
                $this->allocate($note, $invoice, $amount);
            }
        }
    }

    private function allocate(PurchaseCreditNote $note, PurchaseInvoice $invoice, float $amount): void
    {
        $note->allocations()->create([
            'purchase_invoice_id' => $invoice->id,
            'amount' => $amount,
            'created_by' => Auth::id(),
        ]);
        $note->update(['amount_applied' => round((float) $note->amount_applied + $amount, 2)]);

        $invoice->amount_credited = round((float) $invoice->amount_credited + $amount, 2);
        $invoice->refreshPaymentStatus();
        $invoice->save();
    }

    /** Row locks: a double click must not credit an invoice twice. */
    private function lockDraft(PurchaseCreditNote $note): PurchaseCreditNote
    {
        $note = PurchaseCreditNote::lockForUpdate()->findOrFail($note->id);

        if (!$note->isDraft()) {
            throw ValidationException::withMessages(['status' => 'This credit note is no longer a draft.']);
        }

        return $note;
    }

    private function lockWithCredit(PurchaseCreditNote $note): PurchaseCreditNote
    {
        $note = PurchaseCreditNote::lockForUpdate()->findOrFail($note->id);

        if ($note->remaining <= 0) {
            throw ValidationException::withMessages(['amount' => 'This credit note has no credit left.']);
        }

        return $note;
    }

    private function lockInvoice(PurchaseCreditNote $note, int $invoiceId): PurchaseInvoice
    {
        $invoice = PurchaseInvoice::lockForUpdate()->find($invoiceId);

        if (!$invoice || $invoice->status !== 'validated' || $invoice->supplier_id != $note->supplier_id
            || $invoice->currency !== $note->currency) {
            throw ValidationException::withMessages([
                'purchase_invoice_id' => 'The invoice must be validated, from the same supplier and in the same currency.',
            ]);
        }

        return $invoice;
    }

    private function validatedMessage(PurchaseCreditNote $note): string
    {
        $message = 'Credit note validated.';

        if ((float) $note->amount_applied > 0) {
            $message .= ' ' . number_format($note->amount_applied, 2) . ' taken off the invoice.';
        }
        if ($note->remaining > 0) {
            $message .= ' ' . number_format($note->remaining, 2) . ' of credit is available.';
        }

        return $message;
    }
}
