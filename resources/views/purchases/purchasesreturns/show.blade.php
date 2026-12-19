@extends('layouts.app')

@section('content')
    @php
        $ret = $purchaseReturn;
        $color = \App\Models\Purchases\PurchaseReturn::STATUS_COLORS[$ret->status] ?? 'secondary';
        $label = \App\Models\Purchases\PurchaseReturn::STATUSES[$ret->status] ?? ucfirst($ret->status);
        $reasons = \App\Models\Purchases\PurchaseReturn::REASONS;
        $qty = fn($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
    @endphp

    <div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <h1 class="mb-0">
                Purchase Return {{ $ret->return_number }}
                <span class="badge bg-{{ $color }} fs-6 align-middle">{{ $label }}</span>
            </h1>

            <div class="d-flex gap-2">
                @if($ret->isDraft())
                    @canroute('purchases.purchasesreturns.edit')
                    <a href="{{ route('purchases.purchasesreturns.edit', $ret) }}" class="btn btn-warning">
                        <i class="bi bi-pencil-square"></i> Edit
                    </a>
                    @endcanroute

                    @canroute('purchases.purchasesreturns.validate')
                    <form action="{{ route('purchases.purchasesreturns.validate', $ret) }}" method="POST"
                        onsubmit="return confirm('Validate this return? The goods will be taken out of the stock.');">
                        @csrf
                        <button type="submit" class="btn btn-success"><i class="bi bi-check2-circle"></i> Validate</button>
                    </form>
                    @endcanroute

                    @canroute('purchases.purchasesreturns.destroy')
                    <form action="{{ route('purchases.purchasesreturns.destroy', $ret) }}" method="POST"
                        onsubmit="return confirm('Delete this draft return?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash"></i> Delete</button>
                    </form>
                    @endcanroute
                @endif

                @php $creditNote = $ret->activeCreditNote(); @endphp
                @if($creditNote)
                    @canroute('purchases.purchasescreditnotes.show')
                    <a href="{{ route('purchases.purchasescreditnotes.show', $creditNote) }}" class="btn btn-outline-primary">
                        <i class="bi bi-file-earmark-minus"></i> {{ $creditNote->credit_note_number }}
                    </a>
                    @endcanroute
                @elseif($ret->status === 'validated')
                    @canroute('purchases.purchasescreditnotes.create')
                    <a href="{{ route('purchases.purchasescreditnotes.create', ['purchase_return_id' => $ret->id]) }}" class="btn btn-primary">
                        <i class="bi bi-file-earmark-minus"></i> Create credit note
                    </a>
                    @endcanroute
                @endif

                <button type="button" class="btn btn-outline-dark" onclick="window.print()">
                    <i class="bi bi-printer"></i> Print
                </button>
                @canroute('purchases.purchasesreturns.index')
                <a href="{{ route('purchases.purchasesreturns.index') }}" class="btn btn-outline-secondary">Back</a>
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

        @if($ret->status === 'cancelled')
            <div class="alert alert-danger">
                <i class="bi bi-x-octagon"></i> Cancelled on {{ optional($ret->cancelled_at)->format('Y-m-d H:i') }}.
                @if($ret->cancellation_reason) Reason: {{ $ret->cancellation_reason }} @endif
            </div>
        @endif

        <div class="card shadow-sm mb-3">
            <div class="card-header fw-semibold">General information</div>
            <div class="card-body row g-3">
                <div class="col-md-4">
                    <small class="text-muted d-block">Purchase receipt</small>
                    @if($ret->receipt)
                        @canroute('purchases.purchasesreceipts.show')
                        <a href="{{ route('purchases.purchasesreceipts.show', $ret->receipt) }}">{{ $ret->receipt->receipt_number }}</a>
                        @else
                        {{ $ret->receipt->receipt_number }}
                        @endcanroute
                    @else
                        —
                    @endif
                </div>
                <div class="col-md-4"><small class="text-muted d-block">Supplier</small>{{ $ret->supplier->name ?? '—' }}</div>
                <div class="col-md-4">
                    <small class="text-muted d-block">Invoice</small>
                    @if($ret->invoice)
                        @canroute('purchases.purchasesinvoices.show')
                        <a href="{{ route('purchases.purchasesinvoices.show', $ret->invoice) }}">{{ $ret->invoice->invoice_number }}</a>
                        @else
                        {{ $ret->invoice->invoice_number }}
                        @endcanroute
                    @else
                        —
                    @endif
                </div>

                <div class="col-md-3"><small class="text-muted d-block">Return date</small>{{ optional($ret->date)->format('Y-m-d') }}</div>
                <div class="col-md-3"><small class="text-muted d-block">Warehouse</small>{{ $ret->warehouse->name ?? '—' }}</div>
                <div class="col-md-3"><small class="text-muted d-block">Reference (RMA)</small>{{ $ret->reference ?? '—' }}</div>
                <div class="col-md-3"><small class="text-muted d-block">Refund method</small>{{ $ret->refund_method ?? '—' }}</div>

                <div class="col-md-3"><small class="text-muted d-block">Reason</small>{{ $reasons[$ret->reason_type] ?? ($ret->reason_type ?? '—') }}</div>
                <div class="col-md-9"><small class="text-muted d-block">Reason details</small>{!! nl2br(e($ret->reason ?: '—')) !!}</div>

                <div class="col-md-3"><small class="text-muted d-block">Currency</small>{{ $ret->currency }}</div>
                <div class="col-md-3"><small class="text-muted d-block">Created / validated by</small>{{ $ret->createdBy->name ?? '—' }} / {{ $ret->validatedBy->name ?? '—' }}</div>
                <div class="col-md-3"><small class="text-muted d-block">Validated at</small>{{ optional($ret->validated_at)->format('Y-m-d H:i') ?? '—' }}</div>
                <div class="col-md-3"><small class="text-muted d-block">Cancelled at</small>{{ optional($ret->cancelled_at)->format('Y-m-d H:i') ?? '—' }}</div>
            </div>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-header fw-semibold">Returned lines</div>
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
                                <th>Batch</th>
                                <th class="text-end">Line total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($ret->lines as $line)
                                <tr>
                                    <td>{{ $line->product->name ?? '—' }}</td>
                                    <td>{{ $line->description }}</td>
                                    <td class="text-end">{{ $qty($line->quantity) }}</td>
                                    <td>{{ $line->unit ?? '—' }}</td>
                                    <td class="text-end">{{ number_format($line->unit_price, 2) }}</td>
                                    <td class="text-end">{{ number_format($line->discount_percent, 2) }}</td>
                                    <td class="text-end">{{ number_format($line->tax_rate, 2) }}</td>
                                    <td>{{ $line->batch_number ?? '—' }}</td>
                                    <td class="text-end">{{ number_format($line->total, 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="9" class="text-center text-muted">No lines.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-8">
                <div class="card shadow-sm h-100">
                    <div class="card-body">
                        <h6 class="fw-semibold">Notes</h6>
                        <p class="text-muted">{{ $ret->notes ?: '—' }}</p>
                        <h6 class="fw-semibold">Internal notes</h6>
                        <p class="text-muted mb-0">{{ $ret->internal_notes ?: '—' }}</p>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card shadow-sm h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between mb-2"><span>Subtotal</span><strong>{{ number_format($ret->subtotal, 2) }}</strong></div>
                        <div class="d-flex justify-content-between mb-2 text-muted"><span>Discounts included</span><span>{{ number_format($ret->discount_total, 2) }}</span></div>
                        <div class="d-flex justify-content-between mb-2"><span>VAT</span><strong>{{ number_format($ret->tax, 2) }}</strong></div>
                        <hr>
                        <div class="d-flex justify-content-between fs-5">
                            <span>Total</span><strong>{{ number_format($ret->total, 2) }} {{ $ret->currency }}</strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Stock movements --}}
        @if($ret->stockMovements->isNotEmpty())
            <div class="card shadow-sm mb-3">
                <div class="card-header fw-semibold">Stock movements</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Date</th>
                                    <th>Product</th>
                                    <th>Type</th>
                                    <th class="text-end">Qty</th>
                                    <th>Description</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($ret->stockMovements as $movement)
                                    @php $type = strtolower((string) ($movement->type)); @endphp
                                    <tr>
                                        <td>{{ optional($movement->created_at)->format('Y-m-d H:i') }}</td>
                                        <td>{{ $movement->product->name ?? '—' }}</td>
                                        <td>
                                            <span class="badge bg-{{ $type === 'in' ? 'success' : ($type === 'out' ? 'danger' : 'secondary') }}">
                                                {{ strtoupper($type ?: '—') }}
                                            </span>
                                        </td>
                                        <td class="text-end">{{ $qty($movement->quantity) }}</td>
                                        <td>{{ $movement->reason ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif

        {{-- Cancel --}}
        @if(in_array($ret->status, ['draft', 'validated']) && auth()->user()?->canAccessRoute('purchases.purchasesreturns.cancel'))
            <div class="card shadow-sm mb-5 d-print-none">
                <div class="card-header fw-semibold">Cancel this return</div>
                <div class="card-body">
                    @if($ret->status === 'validated')
                        <div class="alert alert-warning py-2">
                            <i class="bi bi-arrow-counterclockwise"></i>
                            Cancelling a validated return <strong>puts the goods back</strong> into the
                            warehouse (reverse stock movements are recorded).
                        </div>
                    @endif
                    @canroute('purchases.purchasesreturns.cancel')
                    <form method="POST" action="{{ route('purchases.purchasesreturns.cancel', $ret) }}"
                        class="row g-2 align-items-end" onsubmit="return confirm('Cancel this return?');">
                        @csrf
                        <div class="col-md-9">
                            <label class="form-label mb-1">Cancellation reason</label>
                            <input type="text" name="cancellation_reason" maxlength="255" class="form-control"
                                value="{{ old('cancellation_reason') }}" placeholder="e.g. Created by mistake, supplier refused the return">
                        </div>
                        <div class="col-md-3">
                            <button type="submit" class="btn btn-danger w-100">
                                <i class="bi bi-x-circle"></i> Cancel return
                            </button>
                        </div>
                    </form>
                    @endcanroute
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
