@extends('layouts.app')

@section('title', 'Stock by warehouse')

@section('content')
    @php
        $qty = fn($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
        $currency = \App\Support\Settings::defaultCurrency();
    @endphp

    <div class="container mt-4">
        <h1 class="mb-4">Stock by Warehouse</h1>

        {{-- Ready-made lists --}}
        @include('partials.quick-queries', [
            'route' => 'masterdata.warehousesstocks.index',
            'queries' => \App\Models\MasterData\WarehouseStock::QUICK_QUERIES,
            'counts' => $quickCounts,
            'current' => $quick,
        ])

        {{-- Filter & search form --}}
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <form method="GET" action="{{ route('masterdata.warehousesstocks.index') }}" class="row g-2 align-items-end">
                    @if($quick)
                        <input type="hidden" name="quick" value="{{ $quick }}">
                    @endif
                    <div class="col-md-6">
                        <label for="search" class="form-label mb-1">Product</label>
                        <input type="text" name="search" id="search" class="form-control"
                            placeholder="Name, code, barcode or brand..." value="{{ request('search') }}">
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
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary w-100"><i class="bi bi-funnel"></i> Filter</button>
                        <a href="{{ route('masterdata.warehousesstocks.index') }}" class="btn btn-outline-secondary" title="Reset filters">
                            <i class="bi bi-x-circle"></i>
                        </a>
                    </div>
                </form>
            </div>
        </div>

        @if($stocks->isEmpty())
            <div class="alert alert-info">No stock found.</div>
        @else
            <div class="card shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table id="warehousesStocksTable" class="table table-striped table-hover table-bordered align-middle mb-0 text-nowrap">
                            <thead class="table-dark">
                                <tr>
                                    <th>Warehouse</th>
                                    <th>Product</th>
                                    <th class="text-end">Quantity</th>
                                    <th class="text-end">Value ({{ $currency }})</th>
                                    <th>Last change</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($stocks as $stock)
                                    <tr>
                                        <td>
                                            @canroute('masterdata.warehouses.show')
                                            <a href="{{ route('masterdata.warehouses.show', $stock->warehouse) }}" class="text-decoration-none">{{ $stock->warehouse->name }}</a>
                                            @else
                                            {{ $stock->warehouse->name }}
                                            @endcanroute
                                        </td>
                                        <td>
                                            @canroute('masterdata.products.show')
                                            <a href="{{ route('masterdata.products.show', $stock->product) }}" class="fw-semibold text-decoration-none">{{ $stock->product->name }}</a>
                                            @else
                                            {{ $stock->product->name }}
                                            @endcanroute
                                            <small class="d-block text-muted">{{ $stock->product->code }}</small>
                                        </td>
                                        <td class="text-end fw-semibold {{ $stock->quantity < 0 ? 'text-danger' : ($stock->quantity == 0 ? 'text-muted' : '') }}"
                                            data-order="{{ $stock->quantity }}">
                                            {{ $qty($stock->quantity) }} <small class="text-muted">{{ $stock->product->unit_label }}</small>
                                        </td>
                                        <td class="text-end" data-order="{{ $stock->quantity * $stock->product->purchase_price }}">
                                            {{ number_format($stock->quantity * $stock->product->purchase_price, 2) }}
                                        </td>
                                        <td>{{ optional($stock->updated_at)->format('Y-m-d H:i') ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="card-footer d-flex flex-column flex-md-row justify-content-between align-items-center gap-2">
                    <small class="text-muted">
                        Showing {{ $stocks->firstItem() }} to {{ $stocks->lastItem() }}
                        of {{ $stocks->total() }} lines
                    </small>
                    {{ $stocks->links() }}
                </div>
            </div>
        @endif
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
@endpush

@push('scripts')
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
    <script>
        $(document).ready(function () {
            $('#warehousesStocksTable').DataTable({
                paging: false,
                searching: false,
                info: false,
                ordering: true,
                order: [],
                autoWidth: false
            });
        });
    </script>
@endpush
