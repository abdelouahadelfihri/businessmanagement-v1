@extends('layouts.app')

@section('content')
    @php
        $types = ['in' => 'In', 'out' => 'Out', 'transfer_in' => 'Transfer in', 'transfer_out' => 'Transfer out'];
        $colors = ['in' => 'success', 'out' => 'danger', 'transfer_in' => 'info', 'transfer_out' => 'warning'];
        $qty = fn($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
    @endphp

    <div class="container mt-4">
        <h1 class="mb-4">List of Stock Movements</h1>

        <div class="mb-3 d-flex gap-2">
            @canroute('masterdata.stocksmovements.create')
            <a class="btn btn-primary rounded-pill shadow-sm d-inline-flex align-items-center gap-2"
                href="{{ route('masterdata.stocksmovements.create') }}">
                <i class="bi bi-plus-lg"></i> Add a Movement
            </a>
            @endcanroute
            @canroute('masterdata.transfers.create')
            <a class="btn btn-outline-primary rounded-pill shadow-sm d-inline-flex align-items-center gap-2"
                href="{{ route('masterdata.transfers.create') }}">
                <i class="bi bi-arrow-left-right"></i> Transfer Stock
            </a>
            @endcanroute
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

        {{-- Ready-made lists --}}
        @include('partials.quick-queries', [
            'route' => 'masterdata.stocksmovements.index',
            'queries' => \App\Models\MasterData\StockMovement::QUICK_QUERIES,
            'counts' => $quickCounts,
            'current' => $quick,
        ])

        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <form method="GET" action="{{ route('masterdata.stocksmovements.index') }}" class="row g-2 align-items-end">
                    @if($quick)
                        <input type="hidden" name="quick" value="{{ $quick }}">
                    @endif
                    <div class="col-md-4">
                        <label for="search" class="form-label mb-1">Search</label>
                        <input type="text" name="search" id="search" class="form-control" placeholder="Product, document n°, reason..." value="{{ request('search') }}">
                    </div>
                    <div class="col-md-4">
                        <label for="warehouse_id" class="form-label mb-1">Warehouse</label>
                        <select name="warehouse_id" id="warehouse_id" data-picker="warehouse" class="form-select">
                            <option value="">All warehouses</option>
                            @foreach($warehouses as $warehouse)
                                <option value="{{ $warehouse->id }}" data-details="{{ json_encode($warehouse->pickerDetails()) }}" @selected(request('warehouse_id') == $warehouse->id)>{{ $warehouse->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label for="type" class="form-label mb-1">Type</label>
                        <select name="type" id="type" class="form-select">
                            <option value="">All types</option>
                            @foreach($types as $key => $label)
                                <option value="{{ $key }}" @selected(request('type') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label for="origin" class="form-label mb-1">Origin</label>
                        <select name="origin" id="origin" class="form-select">
                            <option value="">All</option>
                            <option value="manual" @selected(request('origin') === 'manual')>Entered manually</option>
                            <option value="document" @selected(request('origin') === 'document')>From a document</option>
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
                        <a href="{{ route('masterdata.stocksmovements.index') }}" class="btn btn-outline-secondary" title="Reset filters"><i class="bi bi-x-circle"></i></a>
                    </div>
                </form>
            </div>
        </div>

        @if($movements->isEmpty())
            <div class="alert alert-info">No stock movements found.</div>
        @else
            <div class="card shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover table-bordered align-middle mb-0">
                            <thead class="table-dark">
                                <tr>
                                    <th>Date</th>
                                    <th>Product</th>
                                    <th>Warehouse</th>
                                    <th>Type</th>
                                    <th class="text-end">Quantity</th>
                                    <th>Reason</th>
                                    <th class="text-center" style="width: 110px;">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($movements as $m)
                                    <tr>
                                        <td>{{ $m->date->format('Y-m-d') }}</td>
                                        <td>{{ $m->product->name ?? '—' }}</td>
                                        <td>
                                            {{ $m->warehouse->name ?? '—' }}
                                            @if($m->sourceWarehouse)<small class="text-muted">from {{ $m->sourceWarehouse->name }}</small>@endif
                                        </td>
                                        <td><span class="badge bg-{{ $colors[$m->type] ?? 'secondary' }}">{{ $types[$m->type] ?? ucfirst($m->type) }}</span></td>
                                        <td class="text-end">{{ $m->signedQuantity() < 0 ? '−' : '+' }}{{ $qty($m->quantity) }}</td>
                                        <td>{{ $m->reason ?? '—' }}</td>
                                        <td class="text-center">
                                            @if($m->isManual())
                                                <div class="d-flex justify-content-center gap-1">
                                                    @canroute('masterdata.stocksmovements.edit')
                                                    <a href="{{ route('masterdata.stocksmovements.edit', $m) }}" class="btn btn-sm btn-warning" title="Edit"><i class="bi bi-pencil-square"></i></a>
                                                    @endcanroute
                                                    @canroute('masterdata.stocksmovements.destroy')
                                                    <form action="{{ route('masterdata.stocksmovements.destroy', $m) }}" method="POST"
                                                        onsubmit="return confirm('Delete this movement? The stock will be corrected.');">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-sm btn-danger" title="Delete"><i class="bi bi-trash"></i></button>
                                                    </form>
                                                    @endcanroute
                                                </div>
                                            @else
                                                <small class="text-muted">Document</small>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-between align-items-center">
                    <small class="text-muted">Showing {{ $movements->firstItem() }} to {{ $movements->lastItem() }} of {{ $movements->total() }} movements</small>
                    {{ $movements->links() }}
                </div>
            </div>
        @endif
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
@endpush
