@extends('layouts.app')

@section('content')
    @php
        $n = $creditNote;
        $qty = fn($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
        $methods = \App\Models\Purchases\PurchaseInvoice::PAYMENT_METHODS;
        $user = auth()->user();
        $canCancel = in_array($n->status, ['draft', 'validated']) && (float) $n->amount_refunded == 0
            && $user?->canAccessRoute('purchases.purchasescreditnotes.cancel');
    @endphp

    <div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <h1 class="mb-0">
                Supplier Credit Note {{ $n->credit_note_number }}
                <span class="badge bg-{{ $n::STATUS_COLORS[$n->status] ?? 'secondary' }} fs-6 align-middle">{{ $n::STATUSES[$n->status] ?? ucfirst($n->status) }}</span>
            </h1>

            <div class="d-flex gap-2 d-print-none">
                @if($n->isDraft())
                    @canroute('purchases.purchasescreditnotes.edit')
                    <a href="{{ route('purchases.purchasescreditnotes.edit', $n) }}" class="btn btn-warning"><i class="bi bi-pencil-square"></i> Edit</a>
                    @endcanroute
                    @canroute('purchases.purchasescreditnotes.validate')
                    <form action="{{ route('purchases.purchasescreditnotes.validate', $n) }}" method="POST"
                        onsubmit="return confirm('Validate this credit note?');">
                        @csrf
                        <button type="submit" class="btn btn-success"><i class="bi bi-check2-circle"></i> Validate</button>
                    </form>
                    @endcanroute
                    @canroute('purchases.purchasescreditnotes.destroy')
                    <form action="{{ route('purchases.purchasescreditnotes.destroy', $n) }}" method="POST"
                        onsubmit="return confirm('Delete this draft credit note?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash"></i> Delete</button>
                    </form>
                    @endcanroute
                @endif
                <button type="button" class="btn btn-outline-dark" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
                @canroute('purchases.purchasescreditnotes.index')
                <a href="{{ route('purchases.purchasescreditnotes.index') }}" class="btn btn-outline-secondary">Back</a>
                @endcanroute
            </div>
        </div>

        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        @if($n->status === 'cancelled')
            <div class="alert alert-danger">
                <i class="bi bi-x-octagon"></i> Cancelled on {{ optional($n->cancelled_at)->format('Y-m-d H:i') }}.
                @if($n->cancellation_reason) Reason: {{ $n->cancellation_reason }} @endif
            </div>
        @endif

        <div class="card shadow-sm mb-3">
            <div class="card-header fw-semibold">General information</div>
            <div class="card-body row g-3">
                <div class="col-md-3"><small class="text-muted d-block">Supplier</small>{{ $n->supplier->name ?? '—' }}</div>
                <div class="col-md-3"><small class="text-muted d-block">Supplier's credit note n°</small>{{ $n->supplier_credit_number ?? '—' }}</div>
                <div class="col-md-3">
                    <small class="text-muted d-block">Purchase return</small>
                    @if($n->purchaseReturn)
                        @canroute('purchases.purchasesreturns.show')
                        <a href="{{ route('purchases.purchasesreturns.show', $n->purchaseReturn) }}">{{ $n->purchaseReturn->return_number }}</a>
                        @else
                        {{ $n->purchaseReturn->return_number }}
                        @endcanroute
                    @else
                        —
                    @endif
                </div>
                <div class="col-md-3">
                    <small class="text-muted d-block">Invoice</small>
                    @if($n->invoice)
                        @canroute('purchases.purchasesinvoices.show')
                        <a href="{{ route('purchases.purchasesinvoices.show', $n->invoice) }}">{{ $n->invoice->invoice_number }}</a>
                        @else
                        {{ $n->invoice->invoice_number }}
                        @endcanroute
                    @else
                        —
                    @endif
                </div>

                <div class="col-md-3"><small class="text-muted d-block">Date</small>{{ optional($n->date)->format('Y-m-d') }}</div>
                <div class="col-md-3"><small class="text-muted d-block">Reason</small>{{ $n::REASONS[$n->reason_type] ?? $n->reason_type }}</div>
                <div class="col-md-3"><small class="text-muted d-block">Created by</small>{{ $n->createdBy->name ?? '—' }}</div>
                <div class="col-md-3"><small class="text-muted d-block">Validated by</small>{{ $n->validatedBy->name ?? '—' }} @if($n->validated_at)<small class="text-muted">({{ $n->validated_at->format('Y-m-d H:i') }})</small>@endif</div>
                @if($n->reason)
                    <div class="col-12"><small class="text-muted d-block">Reason details</small>{{ $n->reason }}</div>
                @endif
            </div>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-header fw-semibold">Credited lines</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Product</th>
                                <th>Description</th>
                                <th class="text-end">Qty</th>
                                <th>Unit</th>
                                <th class="text-end">Unit price</th>
                                <th class="text-end">Disc. %</th>
                                <th class="text-end">VAT %</th>
                                <th class="text-end">Line total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($n->lines as $line)
                                <tr>
                                    <td>{{ $line->product->name ?? '—' }}</td>
                                    <td>{{ $line->description }}</td>
                                    <td class="text-end">{{ $qty($line->quantity) }}</td>
                                    <td>{{ $line->unit ?? '—' }}</td>
                                    <td class="text-end">{{ number_format($line->unit_price, 2) }}</td>
                                    <td class="text-end">{{ number_format($line->discount_percent, 2) }}</td>
                                    <td class="text-end">{{ number_format($line->tax_rate, 2) }}</td>
                                    <td class="text-end">{{ number_format($line->total, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-8">
                <div class="card shadow-sm h-100">
                    <div class="card-body">
                        <h6 class="fw-semibold">Used on invoices</h6>
                        @forelse($n->allocations as $allocation)
                            <div class="d-flex justify-content-between border-bottom py-1">
                                <span>
                                    @canroute('purchases.purchasesinvoices.show')
                                    <a href="{{ route('purchases.purchasesinvoices.show', $allocation->purchase_invoice_id) }}">{{ $allocation->invoice->invoice_number }}</a>
                                    @else
                                    {{ $allocation->invoice->invoice_number }}
                                    @endcanroute
                                    <small class="text-muted">{{ $allocation->created_at->format('Y-m-d') }}</small>
                                </span>
                                <span>{{ number_format($allocation->amount, 2) }}</span>
                            </div>
                        @empty
                            <p class="text-muted">Not used on any invoice.</p>
                        @endforelse

                        <h6 class="fw-semibold mt-3">Notes</h6>
                        <p class="text-muted">{{ $n->notes ?: '—' }}</p>
                        <div class="d-print-none">
                            <h6 class="fw-semibold">Internal notes</h6>
                            <p class="text-muted mb-0">{{ $n->internal_notes ?: '—' }}</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card shadow-sm h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between mb-2"><span>Subtotal</span><strong>{{ number_format($n->subtotal, 2) }}</strong></div>
                        <div class="d-flex justify-content-between mb-2"><span>VAT</span><strong>{{ number_format($n->tax, 2) }}</strong></div>
                        <hr>
                        <div class="d-flex justify-content-between fs-5"><span>Total credit</span><strong>{{ number_format($n->total, 2) }} {{ $n->currency }}</strong></div>
                        @if($n->status === 'validated')
                            <div class="d-flex justify-content-between mt-2"><span>Used on invoices</span><strong>{{ number_format($n->amount_applied, 2) }}</strong></div>
                            <div class="d-flex justify-content-between"><span>Refunded</span><strong>{{ number_format($n->amount_refunded, 2) }}</strong></div>
                            @if($n->refunded_at)
                                <small class="text-muted d-block text-end">Last: {{ $n->refunded_at->format('Y-m-d') }}, {{ $methods[$n->refund_method] ?? $n->refund_method }}</small>
                            @endif
                            <div class="d-flex justify-content-between"><span>Credit left</span><strong class="text-{{ $n->remaining > 0 ? 'success' : 'muted' }}">{{ number_format($n->remaining, 2) }}</strong></div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        @if($n->remaining > 0)
            <div class="row g-3 mb-3 d-print-none">
                @canroute('purchases.purchasescreditnotes.apply')
                <div class="col-lg-6">
                    <div class="card shadow-sm h-100">
                        <div class="card-header fw-semibold">Use the credit on an invoice</div>
                        <div class="card-body">
                            @if($openInvoices->isEmpty())
                                <p class="text-muted mb-0">This supplier has no unpaid invoice in {{ $n->currency }}.</p>
                            @else
                                <form method="POST" action="{{ route('purchases.purchasescreditnotes.apply', $n) }}" class="row g-2 align-items-end">
                                    @csrf
                                    <div class="col-md-5">
                                        <label class="form-label mb-1" for="apply_invoice">Invoice *</label>
                                        <select name="purchase_invoice_id" id="apply_invoice" data-picker="purchase invoice" class="form-select" required>
                                            @foreach($openInvoices as $invoice)
                                                <option value="{{ $invoice->id }}" data-details="{{ json_encode($invoice->pickerDetails()) }}" data-max="{{ min($n->remaining, $invoice->balance_due) }}">
                                                    {{ $invoice->invoice_number }} — due {{ number_format($invoice->balance_due, 2) }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label mb-1" for="apply_amount">Amount *</label>
                                        <input type="number" step="0.01" min="0.01" name="amount" id="apply_amount" class="form-control"
                                            value="{{ min($n->remaining, $openInvoices->first()->balance_due) }}" required>
                                    </div>
                                    <div class="col-md-3"><button class="btn btn-primary w-100">Apply</button></div>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>
                @endcanroute

                @canroute('purchases.purchasescreditnotes.payment')
                <div class="col-lg-6">
                    <div class="card shadow-sm h-100">
                        <div class="card-header fw-semibold">Record a refund from the supplier</div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('purchases.purchasescreditnotes.payment', $n) }}" class="row g-2 align-items-end">
                                @csrf
                                <div class="col-md-3">
                                    <label class="form-label mb-1" for="refund_amount">Amount *</label>
                                    <input type="number" step="0.01" min="0.01" max="{{ $n->remaining }}" name="amount" id="refund_amount"
                                        class="form-control" value="{{ $n->remaining }}" required>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label mb-1" for="refund_method">Method *</label>
                                    <select name="refund_method" id="refund_method" class="form-select" required>
                                        @foreach($methods as $key => $label)
                                            <option value="{{ $key }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label mb-1" for="refunded_at">Date *</label>
                                    <input type="date" name="refunded_at" id="refunded_at" class="form-control" value="{{ now()->format('Y-m-d') }}" required>
                                </div>
                                <div class="col-md-3"><button class="btn btn-primary w-100">Record</button></div>
                            </form>
                        </div>
                    </div>
                </div>
                @endcanroute
            </div>
        @endif

        @if($canCancel)
            <div class="card shadow-sm mb-5 d-print-none">
                <div class="card-header fw-semibold">Cancel this credit note</div>
                <div class="card-body">
                    @if((float) $n->amount_applied > 0)
                        <div class="alert alert-warning py-2">
                            <i class="bi bi-exclamation-triangle"></i> Cancelling makes
                            <strong>{{ number_format($n->amount_applied, 2) }} {{ $n->currency }}</strong> due again on the invoices it was used on.
                        </div>
                    @endif
                    <form method="POST" action="{{ route('purchases.purchasescreditnotes.cancel', $n) }}"
                        class="row g-2 align-items-end" onsubmit="return confirm('Cancel this credit note?');">
                        @csrf
                        <div class="col-md-9">
                            <label class="form-label mb-1" for="cancellation_reason">Cancellation reason</label>
                            <input type="text" name="cancellation_reason" id="cancellation_reason" maxlength="255" class="form-control">
                        </div>
                        <div class="col-md-3">
                            <button type="submit" class="btn btn-danger w-100"><i class="bi bi-x-circle"></i> Cancel credit note</button>
                        </div>
                    </form>
                </div>
            </div>
        @else
            <div class="mb-5"></div>
        @endif
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
@endpush

@push('scripts')
    <script>
        document.getElementById('apply_invoice')?.addEventListener('change', e => {
            document.getElementById('apply_amount').value = e.target.selectedOptions[0]?.dataset.max ?? ''; // no option while the field is empty
        });
    </script>
@endpush
