@extends('layouts.app')

@section('content')
    <div class="container mt-4">
        <h1 class="mb-4">List of Transfers</h1>

        <div class="mb-3">
            @canroute('masterdata.transfers.create')
            <a class="btn btn-primary rounded-pill shadow-sm d-inline-flex align-items-center gap-2"
                href="{{ route('masterdata.transfers.create') }}">
                <i class="bi bi-plus-lg"></i> Add a New Transfer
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
            'route' => 'masterdata.transfers.index',
            'queries' => \App\Models\MasterData\Transfer::QUICK_QUERIES,
            'counts' => $quickCounts,
            'current' => $quick,
        ])

        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <form method="GET" action="{{ route('masterdata.transfers.index') }}" class="row g-2 align-items-end">
                    @if($quick)
                        <input type="hidden" name="quick" value="{{ $quick }}">
                    @endif
                    <div class="col-md-4">
                        <label for="search" class="form-label mb-1">Search</label>
                        <input type="text" name="search" id="search" class="form-control"
                            placeholder="Transfer n°, product, remarks..." value="{{ request('search') }}">
                    </div>
                    @foreach(['from_warehouse_id' => 'From warehouse', 'to_warehouse_id' => 'To warehouse'] as $field => $title)
                        <div class="col-md-4">
                            <label for="{{ $field }}" class="form-label mb-1">{{ $title }}</label>
                            <select name="{{ $field }}" id="{{ $field }}" data-picker="warehouse" class="form-select">
                                <option value="">All warehouses</option>
                                @foreach($warehouses as $warehouse)
                                    <option value="{{ $warehouse->id }}" data-details="{{ json_encode($warehouse->pickerDetails()) }}" @selected(request($field) == $warehouse->id)>{{ $warehouse->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                    <div class="col-md-4">
                        <label for="status" class="form-label mb-1">Status</label>
                        <select name="status" id="status" class="form-select">
                            <option value="">All statuses</option>
                            @foreach(\App\Models\MasterData\Transfer::STATUSES as $key => $label)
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
                        <a href="{{ route('masterdata.transfers.index') }}" class="btn btn-outline-secondary" title="Reset filters"><i class="bi bi-x-circle"></i></a>
                    </div>
                </form>
            </div>
        </div>

        @if($transfers->isEmpty())
            <div class="alert alert-info">No transfers found.</div>
        @else
            <div class="card shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover table-bordered align-middle mb-0">
                            <thead class="table-dark">
                                <tr>
                                    <th>Transfer n°</th>
                                    <th>Date</th>
                                    <th>From</th>
                                    <th>To</th>
                                    <th class="text-end">Products</th>
                                    <th>Status</th>
                                    <th class="text-center" style="width: 170px;">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($transfers as $transfer)
                                    <tr>
                                        <td>{{ $transfer->transfer_number }}</td>
                                        <td>{{ $transfer->transfer_date->format('Y-m-d') }}</td>
                                        <td>{{ $transfer->fromWarehouse->name ?? '—' }}</td>
                                        <td>{{ $transfer->toWarehouse->name ?? '—' }}</td>
                                        <td class="text-end">{{ $transfer->lines_count }}</td>
                                        <td><span class="badge bg-{{ $transfer::STATUS_COLORS[$transfer->status] ?? 'secondary' }}">{{ $transfer::STATUSES[$transfer->status] ?? $transfer->status }}</span></td>
                                        <td class="text-center">
                                            <div class="d-flex justify-content-center gap-1">
                                                @canroute('masterdata.transfers.show')
                                                <a href="{{ route('masterdata.transfers.show', $transfer) }}" class="btn btn-sm btn-info" title="View"><i class="bi bi-eye"></i></a>
                                                @endcanroute
                                                @if($transfer->isDraft())
                                                    @canroute('masterdata.transfers.edit')
                                                    <a href="{{ route('masterdata.transfers.edit', $transfer) }}" class="btn btn-sm btn-warning" title="Edit"><i class="bi bi-pencil-square"></i></a>
                                                    @endcanroute
                                                    @canroute('masterdata.transfers.complete')
                                                    <form action="{{ route('masterdata.transfers.complete', $transfer) }}" method="POST"
                                                        onsubmit="return confirm('Complete this transfer? The stock will be moved.');">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-success" title="Complete"><i class="bi bi-check2-circle"></i></button>
                                                    </form>
                                                    @endcanroute
                                                    @canroute('masterdata.transfers.destroy')
                                                    <form action="{{ route('masterdata.transfers.destroy', $transfer) }}" method="POST"
                                                        onsubmit="return confirm('Delete this draft transfer?');">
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
                    <small class="text-muted">Showing {{ $transfers->firstItem() }} to {{ $transfers->lastItem() }} of {{ $transfers->total() }} transfers</small>
                    {{ $transfers->links() }}
                </div>
            </div>
        @endif
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
@endpush
