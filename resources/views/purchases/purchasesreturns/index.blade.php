@extends('layouts.app')

@section('content')
    <div class="container mt-4">
        <h1 class="mb-4">List of Purchase Returns</h1>

        <div class="mb-3">
            @canroute('purchases.purchasesreturns.create')
            <a class="btn btn-primary rounded-pill shadow-sm d-inline-flex align-items-center gap-2"
                href="{{ route('purchases.purchasesreturns.create') }}">
                <i class="bi bi-plus-lg"></i> Add a New Purchase Return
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
            'route' => 'purchases.purchasesreturns.index',
            'queries' => \App\Models\Purchases\PurchaseReturn::QUICK_QUERIES,
            'counts' => $quickCounts,
            'current' => $quick,
        ])

        {{-- Filter & search form --}}
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <form method="GET" action="{{ route('purchases.purchasesreturns.index') }}" class="row g-2 align-items-end">
                    @if($quick)
                        <input type="hidden" name="quick" value="{{ $quick }}">
                    @endif
                    <div class="col-md-4">
                        <label for="search" class="form-label mb-1">Search</label>
                        <input type="text" name="search" id="search" class="form-control"
                            placeholder="Return n°, receipt n°, supplier, reference..." value="{{ request('search') }}">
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
                        <label for="warehouse_id" class="form-label mb-1">Warehouse</label>
                        <select name="warehouse_id" id="warehouse_id" data-picker="warehouse" class="form-select">
                            <option value="">All warehouses</option>
                            @foreach($warehouses as $warehouse)
                                <option value="{{ $warehouse->id }}" data-details="{{ json_encode($warehouse->pickerDetails()) }}" @selected(request('warehouse_id') == $warehouse->id)>{{ $warehouse->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label for="status" class="form-label mb-1">Status</label>
                        <select name="status" id="status" class="form-select">
                            <option value="">All statuses</option>
                            @foreach(\App\Models\Purchases\PurchaseReturn::STATUSES as $key => $label)
                                <option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label for="reason_type" class="form-label mb-1">Reason</label>
                        <select name="reason_type" id="reason_type" class="form-select">
                            <option value="">All reasons</option>
                            @foreach(\App\Models\Purchases\PurchaseReturn::REASONS as $key => $label)
                                <option value="{{ $key }}" @selected(request('reason_type') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-2">
                        <label for="date_from" class="form-label mb-1">From</label>
                        <input type="date" name="date_from" id="date_from" class="form-control"
                            value="{{ request('date_from') }}">
                    </div>

                    <div class="col-md-2">
                        <label for="date_to" class="form-label mb-1">To</label>
                        <input type="date" name="date_to" id="date_to" class="form-control"
                            value="{{ request('date_to') }}">
                    </div>

                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary" title="Filter">
                            <i class="bi bi-funnel"></i>
                        </button>
                        <a href="{{ route('purchases.purchasesreturns.index') }}" class="btn btn-outline-secondary"
                            title="Reset filters">
                            <i class="bi bi-x-circle"></i>
                        </a>
                    </div>
                </form>
            </div>
        </div>

        @if($purchaseReturns->isEmpty())
            <div class="alert alert-info">No purchase returns found.</div>
        @else
            <div class="card shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table id="purchaseReturnsTable"
                            class="table table-striped table-hover table-bordered align-middle mb-0">
                            <thead class="table-dark">
                                <tr>
                                    <th>#</th>
                                    <th>Return n°</th>
                                    <th>Receipt</th>
                                    <th>Supplier</th>
                                    <th>Warehouse</th>
                                    <th>Date</th>
                                    <th>Reason</th>
                                    <th class="text-end">Total</th>
                                    <th>Status</th>
                                    <th class="text-center" style="width: 170px;">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($purchaseReturns as $return)
                                    <tr>
                                        <td>{{ $return->id }}</td>
                                        <td>{{ $return->return_number }}</td>
                                        <td>
                                            @if($return->receipt)
                                                @canroute('purchases.purchasesreceipts.show')
                                                <a href="{{ route('purchases.purchasesreceipts.show', $return->receipt) }}">{{ $return->receipt->receipt_number }}</a>
                                                @else
                                                {{ $return->receipt->receipt_number }}
                                                @endcanroute
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td>{{ $return->supplier->name ?? '—' }}</td>
                                        <td>{{ $return->warehouse->name ?? '—' }}</td>
                                        <td>{{ optional($return->date)->format('Y-m-d') }}</td>
                                        <td>{{ \App\Models\Purchases\PurchaseReturn::REASONS[$return->reason_type] ?? ($return->reason_type ?? '—') }}</td>
                                        <td class="text-end">{{ number_format($return->total, 2) }} {{ $return->currency }}</td>
                                        <td>
                                            <span
                                                class="badge bg-{{ \App\Models\Purchases\PurchaseReturn::STATUS_COLORS[$return->status] ?? 'secondary' }}">
                                                {{ \App\Models\Purchases\PurchaseReturn::STATUSES[$return->status] ?? ucfirst($return->status) }}
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <div class="d-flex justify-content-center gap-1">
                                                @canroute('purchases.purchasesreturns.show')
                                                <a href="{{ route('purchases.purchasesreturns.show', $return) }}"
                                                    class="btn btn-sm btn-info" title="View">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                                @endcanroute

                                                @if($return->isDraft())
                                                    @canroute('purchases.purchasesreturns.edit')
                                                    <a href="{{ route('purchases.purchasesreturns.edit', $return) }}"
                                                        class="btn btn-sm btn-warning" title="Edit">
                                                        <i class="bi bi-pencil-square"></i>
                                                    </a>
                                                    @endcanroute

                                                    @canroute('purchases.purchasesreturns.validate')
                                                    <form action="{{ route('purchases.purchasesreturns.validate', $return) }}"
                                                        method="POST"
                                                        onsubmit="return confirm('Validate this return? The goods will be taken out of the stock.');">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-success" title="Validate">
                                                            <i class="bi bi-check2-circle"></i>
                                                        </button>
                                                    </form>
                                                    @endcanroute

                                                    @canroute('purchases.purchasesreturns.destroy')
                                                    <form action="{{ route('purchases.purchasesreturns.destroy', $return) }}"
                                                        method="POST" onsubmit="return confirm('Delete this draft return?');">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-sm btn-danger" title="Delete">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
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
                    <small class="text-muted">
                        Showing {{ $purchaseReturns->firstItem() }} to {{ $purchaseReturns->lastItem() }}
                        of {{ $purchaseReturns->total() }} returns
                    </small>
                    {{ $purchaseReturns->links() }}
                </div>
            </div>
        @endif
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
@endpush

@push('scripts')
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
    <script>
        $(document).ready(function () {
            $('#purchaseReturnsTable').DataTable({
                paging: false,
                searching: false,
                info: false,
                ordering: true,
                columnDefs: [{ orderable: false, targets: -1 }]
            });
        });
    </script>
@endpush
