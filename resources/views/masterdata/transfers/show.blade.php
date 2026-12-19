@extends('layouts.app')

@section('content')
    @php
        $t = $transfer;
        $qty = fn($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
    @endphp

    <div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <h1 class="mb-0">
                Transfer {{ $t->transfer_number }}
                <span class="badge bg-{{ $t::STATUS_COLORS[$t->status] ?? 'secondary' }} fs-6 align-middle">{{ $t::STATUSES[$t->status] ?? $t->status }}</span>
            </h1>

            <div class="d-flex gap-2 d-print-none">
                @if($t->isDraft())
                    @canroute('masterdata.transfers.edit')
                    <a href="{{ route('masterdata.transfers.edit', $t) }}" class="btn btn-warning"><i class="bi bi-pencil-square"></i> Edit</a>
                    @endcanroute
                    @canroute('masterdata.transfers.complete')
                    <form action="{{ route('masterdata.transfers.complete', $t) }}" method="POST"
                        onsubmit="return confirm('Complete this transfer? The stock will be moved.');">
                        @csrf
                        <button type="submit" class="btn btn-success"><i class="bi bi-check2-circle"></i> Complete</button>
                    </form>
                    @endcanroute
                    @canroute('masterdata.transfers.destroy')
                    <form action="{{ route('masterdata.transfers.destroy', $t) }}" method="POST"
                        onsubmit="return confirm('Delete this draft transfer?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash"></i> Delete</button>
                    </form>
                    @endcanroute
                @endif
                <button type="button" class="btn btn-outline-dark" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
                @canroute('masterdata.transfers.index')
                <a href="{{ route('masterdata.transfers.index') }}" class="btn btn-outline-secondary">Back</a>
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
        @if($t->status === 'cancelled')
            <div class="alert alert-danger">
                <i class="bi bi-x-octagon"></i> Cancelled on {{ optional($t->cancelled_at)->format('Y-m-d H:i') }}.
                @if($t->cancellation_reason) Reason: {{ $t->cancellation_reason }} @endif
            </div>
        @endif

        <div class="card shadow-sm mb-3">
            <div class="card-header fw-semibold">General information</div>
            <div class="card-body row g-3">
                <div class="col-md-4"><small class="text-muted d-block">From warehouse</small>{{ $t->fromWarehouse->name ?? '—' }}</div>
                <div class="col-md-4"><small class="text-muted d-block">To warehouse</small>{{ $t->toWarehouse->name ?? '—' }}</div>
                <div class="col-md-4"><small class="text-muted d-block">Date</small>{{ $t->transfer_date->format('Y-m-d') }}</div>
                <div class="col-md-4"><small class="text-muted d-block">Created by</small>{{ $t->createdBy->name ?? '—' }}</div>
                <div class="col-md-4"><small class="text-muted d-block">Completed by</small>{{ $t->completedBy->name ?? '—' }}</div>
                <div class="col-md-4"><small class="text-muted d-block">Completed at</small>{{ optional($t->completed_at)->format('Y-m-d H:i') ?? '—' }}</div>
                <div class="col-12"><small class="text-muted d-block">Remarks</small>{!! nl2br(e($t->remarks ?: '—')) !!}</div>
            </div>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-header fw-semibold">Products</div>
            <div class="card-body p-0">
                <table class="table table-bordered align-middle mb-0">
                    <thead class="table-light"><tr><th>Product</th><th class="text-end">Quantity</th></tr></thead>
                    <tbody>
                        @foreach($t->lines as $line)
                            <tr>
                                <td>{{ $line->product->name ?? '—' }}</td>
                                <td class="text-end">{{ $qty($line->quantity) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if($t->stockMovements->isNotEmpty())
            <div class="card shadow-sm mb-3 d-print-none">
                <div class="card-header fw-semibold">Stock movements</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr><th>Date</th><th>Product</th><th>Warehouse</th><th>Type</th><th class="text-end">Qty</th><th>Reason</th></tr>
                            </thead>
                            <tbody>
                                @foreach($t->stockMovements as $m)
                                    <tr>
                                        <td>{{ $m->created_at->format('Y-m-d H:i') }}</td>
                                        <td>{{ $m->product->name ?? '—' }}</td>
                                        <td>{{ $m->warehouse->name ?? '—' }}</td>
                                        <td><span class="badge bg-{{ $m->signedQuantity() > 0 ? 'success' : 'danger' }}">{{ $m->signedQuantity() > 0 ? 'IN' : 'OUT' }}</span></td>
                                        <td class="text-end">{{ $qty($m->quantity) }}</td>
                                        <td>{{ $m->reason }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif

        @if($t->status !== 'cancelled' && auth()->user()?->canAccessRoute('masterdata.transfers.cancel'))
            <div class="card shadow-sm mb-5 d-print-none">
                <div class="card-header fw-semibold">Cancel this transfer</div>
                <div class="card-body">
                    @if($t->status === 'posted')
                        <div class="alert alert-warning py-2">
                            <i class="bi bi-arrow-counterclockwise"></i> Cancelling brings the goods back to
                            <strong>{{ $t->fromWarehouse->name ?? '—' }}</strong>.
                        </div>
                    @endif
                    <form method="POST" action="{{ route('masterdata.transfers.cancel', $t) }}" class="row g-2 align-items-end"
                        onsubmit="return confirm('Cancel this transfer?');">
                        @csrf
                        <div class="col-md-9">
                            <label class="form-label mb-1" for="cancellation_reason">Cancellation reason</label>
                            <input type="text" name="cancellation_reason" id="cancellation_reason" maxlength="255" class="form-control">
                        </div>
                        <div class="col-md-3"><button type="submit" class="btn btn-danger w-100"><i class="bi bi-x-circle"></i> Cancel transfer</button></div>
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
