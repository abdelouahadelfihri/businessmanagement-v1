<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Finance\Payment;
use App\Models\Purchases\PurchaseInvoice;
use App\Models\Sales\SaleInvoice;
use App\Services\Finance\InvoicePaymentService;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    public function __construct(private InvoicePaymentService $payments)
    {
    }

    public function index(Request $request)
    {
        $quick = in_array($request->input('quick'), array_keys(Payment::QUICK_QUERIES), true)
            ? $request->input('quick')
            : null;

        $query = Payment::query()
            ->with(['createdBy', 'payable' => fn(MorphTo $m) => $m->morphWith([
                SaleInvoice::class => ['customer'],
                PurchaseInvoice::class => ['supplier'],
            ])])
            ->quick($quick)
            ->orderByDesc('payment_date')->orderByDesc('id');

        if ($s = trim((string) $request->input('search'))) {
            $query->where(fn($q) => $q->where('reference', 'like', "%{$s}%")
                ->orWhereHasMorph('payable', array_values(Payment::PAYABLES), fn($i, $type) => $i
                    ->where(fn($w) => $w->where('invoice_number', 'like', "%{$s}%")
                        ->orWhereHas($type === SaleInvoice::class ? 'customer' : 'supplier', fn($p) => $p->where('name', 'like', "%{$s}%")))));
        }
        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->input('payment_method'));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('payment_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('payment_date', '<=', $request->date_to);
        }

        return view('finances.payments.index', [
            'payments' => $query->paginate(20)->withQueryString(),
            'quick' => $quick,
            // Counts of the ready-made lists (all payments, not just this page)
            'quickCounts' => collect(Payment::QUICK_QUERIES)
                ->map(fn($meta, $key) => Payment::query()->quick($key)->count()),
        ]);
    }

    /** ?invoice=sale:12 (or purchase:12) chooses the invoice. */
    public function create()
    {
        $open = fn($invoices) => $invoices->filter(fn($i) => $this->payments->acceptsPayments($i));

        return view('finances.payments.create', [
            'invoices' => [
                'sale' => $open(SaleInvoice::with('customer')->quick('unpaid')->orderByDesc('date')->get()),
                'purchase' => $open(PurchaseInvoice::with('supplier')->quick('to_pay')->orderByDesc('date')->get()),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'invoice' => ['required', 'string', 'regex:/^(sale|purchase):\d+$/'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'payment_date' => ['required', 'date'],
            'payment_method' => ['required', Rule::in(array_keys(Payment::METHODS))],
            'reference' => ['nullable', 'string', 'max:255'],
        ]);

        [$kind, $id] = explode(':', $data['invoice']);
        $invoice = Payment::PAYABLES[$kind]::find($id)
            ?? throw ValidationException::withMessages(['invoice' => 'This invoice no longer exists.']);
        $this->payments->record($invoice, $data);

        return redirect()->route('finances.payments.index')
            ->with('success', "Payment recorded on invoice {$invoice->invoice_number}.");
    }

    public function destroy(Payment $payment)
    {
        $this->payments->delete($payment);

        return back()->with('success', 'Payment deleted. The balance of the invoice was updated.');
    }
}
