@extends('layouts.app')

@section('content')
    <div class="container mt-4">
        <h1 class="mb-4">List of Supplier Quotation Requests</h1>

        <div class="mb-3">
            @canroute('purchases.purchasesquotations.create')
            <a class="btn btn-primary rounded-pill shadow-sm d-inline-flex align-items-center gap-2"
                href="{{ route('purchases.purchasesquotations.create') }}">
                <i class="bi bi-plus-lg"></i> Add a New Quotation Request
            </a>
            @endcanroute
        </div>

        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        {{-- Ready-made lists --}}
        @include('partials.quick-queries', [
            'route' => 'purchases.purchasesquotations.index',
            'queries' => \App\Models\Purchases\PurchaseQuotation::QUICK_QUERIES,
            'counts' => $quickCounts,
            'current' => $quick,
        ])

        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <form method="GET" action="{{ route('purchases.purchasesquotations.index') }}" class="row g-2 align-items-end">
                    @if($quick)
                        <input type="hidden" name="quick" value="{{ $quick }}">
                    @endif
                    <div class="col-md-4">
                        <label for="search" class="form-label mb-1">Search</label>
                        <input type="text" name="search" id="search" class="form-control" placeholder="Request n°, product..." value="{{ request('search') }}">
                    </div>
                    <div class="col-md-4">
                        <label for="supplier_id" class="form-label mb-1">Supplier</label>
                        <select name="supplier_id" id="supplier_id" data-picker="supplier" class="form-select">
                            <option value="">All suppliers</option>
                            @foreach($suppliers as $supplier)
                                <option value="{{ $supplier->id }}" data-details="{{ json_encode($supplier->pickerDetails()) }}" @selected(request('supplier_id') == $supplier->id)>{{ $supplier->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label for="status" class="form-label mb-1">Status</label>
                        <select name="status" id="status" class="form-select">
                            <option value="">All statuses</option>
                            @foreach(\App\Models\Purchases\PurchaseQuotation::STATUSES as $key => $label)
                                <option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="date_from" class="form-label mb-1">From</label>
                        <input type="date" name="date_from" id="date_from" class="form-control" value="{{ request('date_from') }}">
                    </div>
                    <div class="col-md-3">
                        <label for="date_to" class="form-label mb-1">To</label>
                        <input type="date" name="date_to" id="date_to" class="form-control" value="{{ request('date_to') }}">
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary" title="Filter"><i class="bi bi-funnel"></i></button>
                        <a href="{{ route('purchases.purchasesquotations.index') }}" class="btn btn-outline-secondary" title="Reset filters"><i class="bi bi-x-circle"></i></a>
                    </div>
                </form>
            </div>
        </div>

        @if($quotations->isEmpty())
            <div class="alert alert-info">No quotation requests found.</div>
        @else
            <div class="card shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover table-bordered align-middle mb-0">
                            <thead class="table-dark">
                                <tr>
                                    <th>Request n°</th>
                                    <th>Date</th>
                                    <th>Suppliers</th>
                                    <th>Answers</th>
                                    <th>Answer wanted by</th>
                                    <th>Status</th>
                                    <th>Order</th>
                                    <th class="text-center" style="width: 130px;">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($quotations as $q)
                                    @php $answered = $q->offers->where('status', '!=', 'waiting')->count(); @endphp
                                    <tr>
                                        <td>{{ $q->quotation_number }}</td>
                                        <td>{{ $q->date->format('Y-m-d') }}</td>
                                        <td>{{ $q->offers->map(fn($o) => $o->supplier->name ?? '—')->join(', ') }}</td>
                                        <td>{{ $answered }} / {{ $q->offers->count() }}</td>
                                        <td>
                                            {{ optional($q->response_deadline)->format('Y-m-d') ?? '—' }}
                                            @if($q->status === 'sent' && $q->response_deadline?->lt(today()) && $answered < $q->offers->count())<span class="badge bg-danger">Late</span>@endif
                                        </td>
                                        <td><span class="badge bg-{{ $q::STATUS_COLORS[$q->status] ?? 'secondary' }}">{{ $q::STATUSES[$q->status] ?? $q->status }}</span></td>
                                        <td>{{ $q->order->po_number ?? '—' }}</td>
                                        <td class="text-center">
                                            <div class="d-flex justify-content-center gap-1">
                                                @canroute('purchases.purchasesquotations.show')
                                                <a href="{{ route('purchases.purchasesquotations.show', $q) }}" class="btn btn-sm btn-info" title="View"><i class="bi bi-eye"></i></a>
                                                @endcanroute
                                                @if($q->isDraft())
                                                    @canroute('purchases.purchasesquotations.edit')
                                                    <a href="{{ route('purchases.purchasesquotations.edit', $q) }}" class="btn btn-sm btn-warning" title="Edit"><i class="bi bi-pencil-square"></i></a>
                                                    @endcanroute
                                                    @canroute('purchases.purchasesquotations.destroy')
                                                    <form action="{{ route('purchases.purchasesquotations.destroy', $q) }}" method="POST" onsubmit="return confirm('Delete this draft?');">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-sm btn-danger" title="Delete"><i class="bi bi-trash"></i></button>
                                                    </form>
                                                    @endcanroute
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-between align-items-center">
                    <small class="text-muted">Showing {{ $quotations->firstItem() }} to {{ $quotations->lastItem() }} of {{ $quotations->total() }} requests</small>
                    {{ $quotations->links() }}
                </div>
            </div>
        @endif
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
@endpush
