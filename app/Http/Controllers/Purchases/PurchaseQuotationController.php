<?php

namespace App\Http\Controllers\Purchases;

use App\Http\Controllers\Controller;
use App\Models\MasterData\Product;
use App\Models\MasterData\Supplier;
use App\Models\Purchases\PurchaseOrder;
use App\Models\Purchases\PurchaseQuotation;
use App\Models\Purchases\PurchaseQuotationOffer;
use App\Models\Purchases\PurchaseRequest;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PurchaseQuotationController extends Controller
{
    public function index(Request $request)
    {
        $quick = in_array($request->input('quick'), array_keys(PurchaseQuotation::QUICK_QUERIES), true)
            ? $request->input('quick')
            : null;

        $query = PurchaseQuotation::with(['purchaseRequest', 'order', 'offers.supplier'])
            ->quick($quick)
            ->orderByDesc('date')->orderByDesc('id');

        if ($s = trim((string) $request->input('search'))) {
            $query->where(fn($q) => $q->where('quotation_number', 'like', "%{$s}%")
                ->orWhereHas('purchaseRequest', fn($x) => $x->where('pr_number', 'like', "%{$s}%"))
                ->orWhereHas('lines', fn($x) => $x->where('description', 'like', "%{$s}%")));
        }
        if ($request->filled('supplier_id')) {
            $query->whereHas('offers', fn($q) => $q->where('supplier_id', $request->supplier_id));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('date_from')) {
            $query->whereDate('date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('date', '<=', $request->date_to);
        }

        return view('purchases.purchasesquotations.index', [
            'quotations' => $query->paginate(15)->withQueryString(),
            'quick' => $quick,
            // Counts of the ready-made lists (all quotations, not just this page)
            'quickCounts' => collect(PurchaseQuotation::QUICK_QUERIES)
                ->map(fn($meta, $key) => PurchaseQuotation::query()->quick($key)->count()),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name', 'phone', 'mobile', 'email', 'city']),
        ]);
    }

    /** ?purchase_request_id= prefills the products from an approved request. */
    public function create(Request $request)
    {
        $quotation = new PurchaseQuotation(['date' => today(), 'currency' => Settings::defaultCurrency()]);
        $lines = [];
        $supplierIds = [];

        if ($request->filled('purchase_request_id')) {
            $source = PurchaseRequest::with('lines.product')->where('status', 'approved')->findOrFail($request->purchase_request_id);
            $quotation->fill([
                'purchase_request_id' => $source->id,
                'expected_date' => $source->expected_date,
                'currency' => in_array($source->currency, Settings::currencies(), true) ? $source->currency : Settings::defaultCurrency(),
            ]);
            $lines = $source->lines->map(fn($l) => [
                'product_id' => $l->product_id,
                'description' => mb_substr($l->description ?: ($l->product->name ?? ''), 0, 255),
                'unit' => $l->unit,
                'quantity' => (float) $l->quantity,
            ])->all();
            $supplierIds = array_filter([$source->supplier_id]);
        }

        return view('purchases.purchasesquotations.create', $this->formData($quotation, $lines, $supplierIds));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $quotation = DB::transaction(function () use ($data, $request) {
            $quotation = new PurchaseQuotation(['status' => 'draft', 'created_by' => Auth::id()]);
            $this->persist($quotation, $data, $this->wantsSending($request));

            return $quotation;
        });

        return redirect()->route('purchases.purchasesquotations.show', $quotation)
            ->with('success', $quotation->isDraft() ? 'Quotation request saved as draft.' : 'Quotation request marked as sent.');
    }

    public function show(PurchaseQuotation $quotation)
    {
        $quotation->load(['purchaseRequest', 'order', 'lines.product', 'offers.supplier', 'offers.lines', 'createdBy']);

        return view('purchases.purchasesquotations.show', [
            'quotation' => $quotation,
            'comparison' => $this->compare($quotation),
            'otherSuppliers' => $quotation->isOpen()
                ? Supplier::whereNotIn('id', $quotation->offers->pluck('supplier_id'))->orderBy('name')->get(['id', 'name', 'phone', 'mobile', 'email', 'city'])
                : collect(),
        ]);
    }

    public function edit(PurchaseQuotation $quotation)
    {
        if (!$quotation->isDraft()) {
            return redirect()->route('purchases.purchasesquotations.show', $quotation)
                ->with('error', 'Only draft quotation requests can be edited.');
        }

        $lines = $quotation->lines->map(fn($l) => [
            'product_id' => $l->product_id,
            'description' => $l->description,
            'unit' => $l->unit,
            'quantity' => (float) $l->quantity,
        ])->all();

        return view('purchases.purchasesquotations.edit',
            $this->formData($quotation, $lines, $quotation->offers->pluck('supplier_id')->all()));
    }

    public function update(Request $request, PurchaseQuotation $quotation)
    {
        $data = $this->validated($request);

        $quotation = DB::transaction(function () use ($data, $request, $quotation) {
            $quotation = $this->lockDraft($quotation);
            $this->persist($quotation, $data, $this->wantsSending($request));

            return $quotation;
        });

        return redirect()->route('purchases.purchasesquotations.show', $quotation)
            ->with('success', $quotation->isDraft() ? 'Quotation request updated.' : 'Quotation request marked as sent.');
    }

    public function destroy(PurchaseQuotation $quotation)
    {
        if (!$quotation->isDraft()) {
            return redirect()->route('purchases.purchasesquotations.show', $quotation)
                ->with('error', 'Only draft quotation requests can be deleted. Cancel it instead.');
        }

        $quotation->delete(); // lines and offers follow (cascade)

        return redirect()->route('purchases.purchasesquotations.index')->with('success', 'Draft quotation request deleted.');
    }

    /** Draft -> sent. The app does not e-mail suppliers: each one has a printable request. */
    public function send(PurchaseQuotation $quotation)
    {
        DB::transaction(fn() => $this->lockDraft($quotation)->update(['status' => 'sent', 'sent_at' => now()]));

        return redirect()->route('purchases.purchasesquotations.show', $quotation)
            ->with('success', 'Quotation request marked as sent. You can now enter the prices you receive.');
    }

    public function cancel(Request $request, PurchaseQuotation $quotation)
    {
        $request->validate(['cancellation_reason' => 'nullable|string|max:255']);

        $cancelled = DB::transaction(function () use ($request, $quotation) {
            $quotation = PurchaseQuotation::lockForUpdate()->findOrFail($quotation->id);

            return in_array($quotation->status, ['draft', 'sent'], true) && $quotation->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancellation_reason' => $request->input('cancellation_reason'),
            ]);
        });

        return redirect()->route('purchases.purchasesquotations.show', $quotation)
            ->with($cancelled ? 'success' : 'error',
                $cancelled ? 'Quotation request cancelled.' : 'This quotation request cannot be cancelled.');
    }

    /** Ask one more supplier after the request was sent. */
    public function invite(Request $request, PurchaseQuotation $quotation)
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id',
                Rule::unique('purchase_quotation_offers')->where('purchase_quotation_id', $quotation->id)],
        ], ['supplier_id.unique' => 'This supplier is already on the request.']);

        DB::transaction(fn() => $this->lockOpen($quotation)->offers()->create($data + ['status' => 'waiting']));

        return redirect()->route('purchases.purchasesquotations.show', $quotation)->with('success', 'Supplier added.');
    }

    /** Request to hand to one supplier: never shows the other suppliers or their prices. */
    public function print(PurchaseQuotation $quotation, PurchaseQuotationOffer $offer)
    {
        $this->checkOffer($quotation, $offer);
        $quotation->load('lines.product');
        $offer->load('supplier');

        return view('purchases.purchasesquotations.print', compact('quotation', 'offer'));
    }

    public function editOffer(PurchaseQuotation $quotation, PurchaseQuotationOffer $offer)
    {
        $this->checkOffer($quotation, $offer);

        if (!$quotation->isOpen()) {
            return redirect()->route('purchases.purchasesquotations.show', $quotation)
                ->with('error', 'Prices can only be entered while the quotation request is open.');
        }

        $quotation->load('lines.product');
        $offer->load(['supplier', 'lines']);

        return view('purchases.purchasesquotations.offer', compact('quotation', 'offer'));
    }

    public function updateOffer(Request $request, PurchaseQuotation $quotation, PurchaseQuotationOffer $offer)
    {
        $this->checkOffer($quotation, $offer);

        $data = $request->validate([
            'declined' => 'nullable|boolean',
            'reference' => 'nullable|string|max:100',
            'received_date' => 'nullable|date',
            'valid_until' => 'nullable|date',
            'delivery_days' => 'nullable|integer|min:0|max:3650',
            'payment_terms' => 'nullable|string|max:150',
            'shipping_cost' => 'nullable|numeric|min:0|max:999999999',
            'notes' => 'nullable|string|max:2000',
            'prices' => 'nullable|array',
            'prices.*.unit_price' => 'nullable|numeric|min:0|max:999999999',
            'prices.*.discount_percent' => 'nullable|numeric|between:0,100',
            'prices.*.tax_rate' => 'nullable|numeric|between:0,100',
        ], [], ['prices.*.unit_price' => 'unit price', 'prices.*.discount_percent' => 'discount', 'prices.*.tax_rate' => 'VAT']);

        DB::transaction(function () use ($data, $quotation, $offer) {
            $quotation = $this->lockOpen($quotation);
            $declined = !empty($data['declined']);
            $rows = [];
            $subtotal = $tax = 0.0;

            foreach ($declined ? [] : $quotation->lines as $line) {
                $price = $data['prices'][$line->id] ?? [];
                if (($price['unit_price'] ?? null) === null) {
                    continue; // not quoted
                }

                $unitPrice = round((float) $price['unit_price'], 2);
                $discount = round((float) ($price['discount_percent'] ?? 0), 2);
                $rate = round((float) ($price['tax_rate'] ?? 0), 2);
                // same rounding as the purchase order lines, so both totals match
                $total = round((float) $line->quantity * $unitPrice * (1 - $discount / 100), 2);

                $subtotal += $total;
                $tax += round($total * $rate / 100, 2);
                $rows[] = [
                    'purchase_quotation_line_id' => $line->id,
                    'unit_price' => $unitPrice,
                    'discount_percent' => $discount,
                    'tax_rate' => $rate,
                    'total' => $total,
                ];
            }

            if (!$declined && !$rows) {
                throw ValidationException::withMessages([
                    'prices' => 'Enter at least one price, or mark the supplier as declined.',
                ]);
            }

            $shipping = $declined ? 0 : round((float) ($data['shipping_cost'] ?? 0), 2);

            $offer->update([
                'status' => $declined ? 'declined' : 'received',
                'reference' => $data['reference'] ?? null,
                'received_date' => $data['received_date'] ?? today(),
                'valid_until' => $data['valid_until'] ?? null,
                'delivery_days' => $data['delivery_days'] ?? null,
                'payment_terms' => $data['payment_terms'] ?? null,
                'shipping_cost' => $shipping,
                'subtotal' => round($subtotal, 2),
                'tax' => round($tax, 2),
                'total' => round($subtotal + $tax + $shipping, 2),
                'notes' => $data['notes'] ?? null,
            ]);
            $offer->lines()->delete();
            $offer->lines()->createMany($rows);
        });

        return redirect()->route('purchases.purchasesquotations.show', $quotation)
            ->with('success', "Answer of {$offer->supplier->name} saved.");
    }

    /** Turns the chosen offer into a draft purchase order. */
    public function convert(Request $request, PurchaseQuotation $quotation, PurchaseQuotationOffer $offer)
    {
        $this->checkOffer($quotation, $offer);
        abort_unless($request->user()?->canAccessRoute('purchases.purchasesorders.create'), 403);

        $order = DB::transaction(function () use ($quotation, $offer) {
            $quotation = $this->lockOpen($quotation);
            $offer = $quotation->offers()->with('lines.quotationLine')->findOrFail($offer->id);

            if (!$offer->hasPrices()) {
                throw ValidationException::withMessages(['offer' => 'This supplier has not given any price.']);
            }

            $expected = $offer->delivery_days !== null ? today()->addDays($offer->delivery_days) : $quotation->expected_date;

            $order = PurchaseOrder::create([
                'supplier_id' => $offer->supplier_id,
                'request_id' => $quotation->purchase_request_id,
                'supplier_reference' => $offer->reference,
                'order_date' => today(),
                'expected_delivery_date' => $expected && $expected->gte(today()) ? $expected : null,
                'status' => PurchaseOrder::STATUS_DRAFT,
                'currency' => $quotation->currency,
                'shipping_cost' => $offer->shipping_cost,
                'discount_amount' => 0,
                'payment_terms' => $offer->payment_terms,
                'internal_notes' => "Created from quotation request {$quotation->quotation_number}.",
                'created_by' => Auth::id(),
            ]);

            foreach ($offer->lines->sortBy('quotationLine.sort_order') as $line) {
                $order->items()->create([
                    'product_id' => $line->quotationLine->product_id,
                    'description' => $line->quotationLine->description,
                    'unit' => $line->quotationLine->unit,
                    'quantity' => $line->quotationLine->quantity,
                    'unit_price' => $line->unit_price,
                    'discount_percent' => $line->discount_percent,
                    'tax_rate' => $line->tax_rate,
                ]);
            }

            // an earlier choice may exist if its order was cancelled
            $quotation->offers()->where('status', 'selected')->update(['status' => 'received']);
            $offer->update(['status' => 'selected']);
            $quotation->update(['status' => 'ordered', 'purchase_order_id' => $order->id]);

            return $order;
        });

        return redirect()->route('purchases.purchasesorders.show', $order)
            ->with('success', "Purchase order {$order->po_number} created from {$quotation->quotation_number}.");
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                             */
    /* ------------------------------------------------------------------ */

    private function formData(PurchaseQuotation $quotation, array $lines, array $supplierIds): array
    {
        $quotation->loadMissing('purchaseRequest');

        return [
            'quotation' => $quotation,
            'lines' => $lines ?: [[]],
            'supplierIds' => $supplierIds,
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'products' => Product::with('category')->orderBy('name')->get(['id', 'name', 'code', 'bar_code', 'category_id', 'sale_price']),
            'purchaseRequests' => $quotation->exists
                ? collect()
                : PurchaseRequest::with('supplier')->where('status', 'approved')->orderByDesc('id')->get(['id', 'pr_number', 'description', 'supplier_id', 'date']),
        ];
    }

    /** Best price per product, and best total / delivery among the suppliers who quoted everything. */
    private function compare(PurchaseQuotation $quotation): array
    {
        $offers = $quotation->offers->filter->hasPrices();
        $complete = $offers->filter(fn($o) => $o->lines->count() === $quotation->lines->count());

        return [
            'offers' => $offers,
            'prices' => $offers->mapWithKeys(fn($o) => [$o->id => $o->lines->keyBy('purchase_quotation_line_id')]),
            // line totals use the same quantity, so they compare the price after discount
            'best_lines' => $offers->flatMap->lines->groupBy('purchase_quotation_line_id')
                ->map(fn($rows) => (float) $rows->min('total')),
            'complete_ids' => $complete->pluck('id')->all(),
            'best_total' => $complete->min(fn($o) => (float) $o->total),
            'best_delivery' => $complete->whereNotNull('delivery_days')->min('delivery_days'),
        ];
    }

    /** "Save & mark as sent" needs the same permission as the button. */
    private function wantsSending(Request $request): bool
    {
        if (!$request->boolean('send_now')) {
            return false;
        }

        abort_unless($request->user()?->canAccessRoute('purchases.purchasesquotations.send'), 403);

        return true;
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'purchase_request_id' => ['nullable', Rule::exists('purchase_requests', 'id')->where('status', 'approved')],
            'date' => 'required|date',
            'response_deadline' => 'nullable|date|after_or_equal:date',
            'expected_date' => 'nullable|date|after_or_equal:date',
            'currency' => ['required', Rule::in(Settings::currencies())],
            'notes' => 'nullable|string|max:2000',
            'internal_notes' => 'nullable|string|max:2000',
            'suppliers' => 'required|array|min:1',
            'suppliers.*' => 'required|distinct|exists:suppliers,id',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.description' => 'required|string|max:255',
            'items.*.unit' => 'nullable|string|max:30',
            'items.*.quantity' => 'required|numeric|min:0.001|max:999999999',
        ], ['suppliers.required' => 'Select at least one supplier.'], [
            'items.*.product_id' => 'product',
            'items.*.description' => 'description',
            'items.*.quantity' => 'quantity',
        ]);
    }

    /** Must run inside a DB transaction. Only for drafts: no prices can exist yet. */
    private function persist(PurchaseQuotation $quotation, array $data, bool $send): void
    {
        $quotation->fill([
            'date' => $data['date'],
            'response_deadline' => $data['response_deadline'] ?? null,
            'expected_date' => $data['expected_date'] ?? null,
            'currency' => $data['currency'],
            'notes' => $data['notes'] ?? null,
            'internal_notes' => $data['internal_notes'] ?? null,
        ]);

        if (!$quotation->exists) {
            $quotation->purchase_request_id = $data['purchase_request_id'] ?? null;
            $quotation->quotation_number = PurchaseQuotation::generateNumber();
        }
        if ($send) {
            $quotation->fill(['status' => 'sent', 'sent_at' => now()]);
        }
        $quotation->save();

        $quotation->lines()->delete();
        $quotation->lines()->createMany(collect($data['items'])->values()->map(fn($item, $i) => [
            'product_id' => $item['product_id'],
            'description' => $item['description'],
            'unit' => $item['unit'] ?? null,
            'quantity' => round((float) $item['quantity'], 3),
            'sort_order' => $i,
        ])->all());

        $quotation->offers()->delete();
        $quotation->offers()->createMany(array_map(
            fn($id) => ['supplier_id' => $id, 'status' => 'waiting'],
            array_values($data['suppliers'])
        ));
    }

    private function checkOffer(PurchaseQuotation $quotation, PurchaseQuotationOffer $offer): void
    {
        abort_unless($offer->purchase_quotation_id === $quotation->id, 404);
    }

    private function lockDraft(PurchaseQuotation $quotation): PurchaseQuotation
    {
        $quotation = PurchaseQuotation::lockForUpdate()->findOrFail($quotation->id);

        if (!$quotation->isDraft()) {
            throw ValidationException::withMessages(['status' => 'This quotation request is no longer a draft.']);
        }

        return $quotation;
    }

    /** Row lock: a double click must not create two orders. */
    private function lockOpen(PurchaseQuotation $quotation): PurchaseQuotation
    {
        $quotation = PurchaseQuotation::lockForUpdate()->findOrFail($quotation->id);

        if (!$quotation->isOpen()) {
            throw ValidationException::withMessages(['status' => 'This quotation request is not open.']);
        }

        return $quotation;
    }
}
