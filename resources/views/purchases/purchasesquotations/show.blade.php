@extends('layouts.app')

@section('content')
    @php
        $q = $quotation;
        $qty = fn($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
        $open = $q->isOpen();
        $user = auth()->user();
        $canOrder = $open && $user?->canAccessRoute('purchases.purchasesquotations.convert')
            && $user?->canAccessRoute('purchases.purchasesorders.create');
        $lineCount = $q->lines->count();
        $offers = $comparison['offers'];
    @endphp

    <div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <h1 class="mb-0">
                Quotation Request {{ $q->quotation_number }}
                <span class="badge bg-{{ $q::STATUS_COLORS[$q->status] ?? 'secondary' }} fs-6 align-middle">{{ $q::STATUSES[$q->status] ?? $q->status }}</span>
            </h1>

            <div class="d-flex gap-2">
                @if($q->isDraft())
                    @canroute('purchases.purchasesquotations.edit')
                    <a href="{{ route('purchases.purchasesquotations.edit', $q) }}" class="btn btn-warning"><i class="bi bi-pencil-square"></i> Edit</a>
                    @endcanroute
                    @canroute('purchases.purchasesquotations.send')
                    <form action="{{ route('purchases.purchasesquotations.send', $q) }}" method="POST"
                        onsubmit="return confirm('Mark as sent? The products can no longer be changed.');">
                        @csrf
                        <button type="submit" class="btn btn-success"><i class="bi bi-send"></i> Mark as sent</button>
                    </form>
                    @endcanroute
                    @canroute('purchases.purchasesquotations.destroy')
                    <form action="{{ route('purchases.purchasesquotations.destroy', $q) }}" method="POST"
                        onsubmit="return confirm('Delete this draft?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash"></i> Delete</button>
                    </form>
                    @endcanroute
                @endif
                @canroute('purchases.purchasesquotations.index')
                <a href="{{ route('purchases.purchasesquotations.index') }}" class="btn btn-outline-secondary">Back</a>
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
        @if($q->status === 'cancelled')
            <div class="alert alert-danger">
                <i class="bi bi-x-octagon"></i> Cancelled on {{ optional($q->cancelled_at)->format('Y-m-d H:i') }}.
                @if($q->cancellation_reason) Reason: {{ $q->cancellation_reason }} @endif
            </div>
        @endif
        @if($q->status === 'ordered')
            <div class="alert alert-{{ $open ? 'warning' : 'success' }}">
                @if($q->order)
                    Purchase order
                    @canroute('purchases.purchasesorders.show')
                    <a href="{{ route('purchases.purchasesorders.show', $q->order) }}">{{ $q->order->po_number }}</a>
                    @else
                    {{ $q->order->po_number }}
                    @endcanroute
                    was created from this request.
                    @if($open) It was cancelled, so you can choose an offer again. @endif
                @else
                    The purchase order created from this request was deleted, so you can choose an offer again.
                @endif
            </div>
        @endif

        <div class="card shadow-sm mb-3">
            <div class="card-header fw-semibold">General information</div>
            <div class="card-body row g-3">
                <div class="col-md-3">
                    <small class="text-muted d-block">Purchase request</small>
                    @if($q->purchaseRequest)
                        @canroute('purchases.purchasesrequests.show')
                        <a href="{{ route('purchases.purchasesrequests.show', $q->purchaseRequest) }}">{{ $q->purchaseRequest->pr_number }}</a>
                        @else
                        {{ $q->purchaseRequest->pr_number }}
                        @endcanroute
                    @else
                        —
                    @endif
                </div>
                <div class="col-md-3"><small class="text-muted d-block">Date</small>{{ $q->date->format('Y-m-d') }}</div>
                <div class="col-md-3"><small class="text-muted d-block">Answer wanted by</small>{{ optional($q->response_deadline)->format('Y-m-d') ?? '—' }}</div>
                <div class="col-md-3"><small class="text-muted d-block">Delivery wanted by</small>{{ optional($q->expected_date)->format('Y-m-d') ?? '—' }}</div>
                <div class="col-md-3"><small class="text-muted d-block">Currency</small>{{ $q->currency }}</div>
                <div class="col-md-3"><small class="text-muted d-block">Created by</small>{{ $q->createdBy->name ?? '—' }}</div>
                <div class="col-md-3"><small class="text-muted d-block">Sent on</small>{{ optional($q->sent_at)->format('Y-m-d H:i') ?? '—' }}</div>
                @if($q->notes)<div class="col-12"><small class="text-muted d-block">Message to the suppliers</small>{!! nl2br(e($q->notes)) !!}</div>@endif
                @if($q->internal_notes)<div class="col-12"><small class="text-muted d-block">Internal notes</small>{!! nl2br(e($q->internal_notes)) !!}</div>@endif
            </div>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-header fw-semibold">Suppliers</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>Supplier</th><th>Answer</th><th>Their quotation n°</th><th>Valid until</th><th class="text-end" style="width:260px;">Action</th></tr>
                        </thead>
                        <tbody>
                            @foreach($q->offers as $offer)
                                <tr>
                                    <td>{{ $offer->supplier->name ?? '—' }}
                                        @if($offer->notes)<small class="text-muted d-block">{{ $offer->notes }}</small>@endif
                                    </td>
                                    <td><span class="badge bg-{{ $offer::STATUS_COLORS[$offer->status] ?? 'secondary' }}">{{ $offer::STATUSES[$offer->status] ?? $offer->status }}</span></td>
                                    <td>{{ $offer->reference ?? '—' }}</td>
                                    <td>
                                        {{ optional($offer->valid_until)->format('Y-m-d') ?? '—' }}
                                        @if($open && $offer->isExpired())<span class="badge bg-danger">Expired</span>@endif
                                    </td>
                                    <td class="text-end">
                                        @canroute('purchases.purchasesquotations.print')
                                        <a href="{{ route('purchases.purchasesquotations.print', [$q, $offer]) }}" class="btn btn-sm btn-outline-dark"><i class="bi bi-printer"></i> Request</a>
                                        @endcanroute
                                        @if($open)
                                            @canroute('purchases.purchasesquotations.offer')
                                            <a href="{{ route('purchases.purchasesquotations.offer', [$q, $offer]) }}" class="btn btn-sm btn-primary">
                                                <i class="bi bi-pencil-square"></i> {{ $offer->status === 'waiting' ? 'Enter prices' : 'Edit answer' }}</a>
                                            @endcanroute
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            @if($open && $otherSuppliers->isNotEmpty())
                @canroute('purchases.purchasesquotations.invite')
                <div class="card-footer">
                    <form method="POST" action="{{ route('purchases.purchasesquotations.invite', $q) }}" class="d-flex gap-2">
                        @csrf
                        <div class="flex-grow-1" style="max-width:280px;">
                            <select name="supplier_id" data-picker="supplier" class="form-select form-select-sm" required aria-label="Supplier to add">
                                <option value="">Ask another supplier...</option>
                                @foreach($otherSuppliers as $supplier)
                                    <option value="{{ $supplier->id }}" data-details="{{ json_encode($supplier->pickerDetails()) }}">{{ $supplier->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button class="btn btn-sm btn-outline-primary">Add</button>
                    </form>
                </div>
                @endcanroute
            @endif
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-header fw-semibold">{{ $offers->isEmpty() ? 'Products to quote' : 'Price comparison' }}</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Product</th>
                                <th class="text-end">Quantity</th>
                                @foreach($offers as $offer)
                                    <th class="text-end">{{ $offer->supplier->name ?? '—' }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($q->lines as $line)
                                <tr>
                                    <td>{{ $line->product->name ?? '—' }}
                                        @if($line->description !== ($line->product->name ?? null))<small class="text-muted d-block">{{ $line->description }}</small>@endif
                                    </td>
                                    <td class="text-end text-nowrap">{{ $qty($line->quantity) }} {{ $line->unit }}</td>
                                    @foreach($offers as $offer)
                                        @php $price = $comparison['prices'][$offer->id]->get($line->id); @endphp
                                        @if($price)
                                            <td class="text-end {{ $offers->count() > 1 && (float) $price->total === $comparison['best_lines'][$line->id] ? 'table-success fw-semibold' : '' }}">
                                                {{ number_format($price->total, 2) }}
                                                <small class="text-muted d-block fw-normal">{{ number_format($price->unit_price, 2) }} each{{ (float) $price->discount_percent > 0 ? ', −' . (float) $price->discount_percent . '%' : '' }}</small>
                                            </td>
                                        @else
                                            <td class="text-end text-danger"><small>Not quoted</small></td>
                                        @endif
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                        @if($offers->isNotEmpty())
                            <tfoot>
                                @foreach(['Subtotal' => 'subtotal', 'VAT' => 'tax', 'Shipping' => 'shipping_cost'] as $label => $field)
                                    <tr>
                                        <td colspan="2" class="text-end text-muted">{{ $label }}</td>
                                        @foreach($offers as $offer)<td class="text-end">{{ number_format($offer->$field, 2) }}</td>@endforeach
                                    </tr>
                                @endforeach
                                <tr class="fw-bold">
                                    <td colspan="2" class="text-end">Total ({{ $q->currency }})</td>
                                    @foreach($offers as $offer)
                                        @php
                                            $complete = in_array($offer->id, $comparison['complete_ids']);
                                            $best = $complete && count($comparison['complete_ids']) > 1 && (float) $offer->total === $comparison['best_total'];
                                        @endphp
                                        <td class="text-end {{ $best ? 'table-success' : '' }}">
                                            {{ number_format($offer->total, 2) }}
                                            @if($best)<span class="badge bg-success">Lowest</span>@endif
                                            @unless($complete)<small class="d-block fw-normal text-danger">{{ $lineCount - $offer->lines->count() }} product(s) missing</small>@endunless
                                        </td>
                                    @endforeach
                                </tr>
                                <tr>
                                    <td colspan="2" class="text-end text-muted">Delivery time</td>
                                    @foreach($offers as $offer)
                                        <td class="text-end">
                                            {{ $offer->delivery_days !== null ? $offer->delivery_days . ' days' : '—' }}
                                            @if(count($comparison['complete_ids']) > 1 && $offer->delivery_days !== null && in_array($offer->id, $comparison['complete_ids']) && $offer->delivery_days === $comparison['best_delivery'])<span class="badge bg-info">Fastest</span>@endif
                                        </td>
                                    @endforeach
                                </tr>
                                <tr>
                                    <td colspan="2" class="text-end text-muted">Payment terms</td>
                                    @foreach($offers as $offer)<td class="text-end">{{ $offer->payment_terms ?? '—' }}</td>@endforeach
                                </tr>
                                @if($canOrder)
                                    <tr>
                                        <td colspan="2"></td>
                                        @foreach($offers as $offer)
                                            @php
                                                $warning = trim(($offer->isExpired() ? 'This offer has expired. ' : '')
                                                    . ($offer->lines->count() < $lineCount ? 'Products this supplier did not quote will not be ordered. ' : ''));
                                            @endphp
                                            <td class="text-end">
                                                <form method="POST" action="{{ route('purchases.purchasesquotations.convert', [$q, $offer]) }}"
                                                    data-confirm="{{ trim($warning . ' Create a draft purchase order for ' . ($offer->supplier->name ?? '') . '?') }}"
                                                    onsubmit="return confirm(this.dataset.confirm);">
                                                    @csrf
                                                    <button class="btn btn-sm btn-success"><i class="bi bi-cart-check"></i> Order from this supplier</button>
                                                </form>
                                            </td>
                                        @endforeach
                                    </tr>
                                @endif
                            </tfoot>
                        @endif
                    </table>
                </div>
            </div>
            @if($offers->count() > 1)
                <div class="card-footer"><small class="text-muted">Green marks the lowest price. "Lowest" and "Fastest" only compare suppliers who quoted every product.</small></div>
            @endif
        </div>

        @if(in_array($q->status, ['draft', 'sent']) && $user?->canAccessRoute('purchases.purchasesquotations.cancel'))
            <div class="card shadow-sm mb-5">
                <div class="card-header fw-semibold">Cancel this quotation request</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('purchases.purchasesquotations.cancel', $q) }}" class="row g-2 align-items-end"
                        onsubmit="return confirm('Cancel this quotation request?');">
                        @csrf
                        <div class="col-md-9">
                            <label class="form-label mb-1" for="cancellation_reason">Cancellation reason</label>
                            <input type="text" name="cancellation_reason" id="cancellation_reason" maxlength="255" class="form-control">
                        </div>
                        <div class="col-md-3"><button type="submit" class="btn btn-danger w-100"><i class="bi bi-x-circle"></i> Cancel request</button></div>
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
