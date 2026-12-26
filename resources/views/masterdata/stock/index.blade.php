@extends('layouts.app')

@section('title', 'Stock by product')

@section('content')
    @php
        $stockBadge = ['ok' => 'success', 'low' => 'warning', 'out' => 'danger'];
        $stockLabel = ['ok' => 'In stock', 'low' => 'Low', 'out' => 'Out of stock'];
        $qty = fn($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
        $currency = \App\Support\Settings::defaultCurrency();
    @endphp

    <div class="container mt-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <h1 class="mb-0">Stock by Product</h1>
            <span class="text-muted">
                Total value at purchase price: <strong>{{ number_format($totalValue, 2) }} {{ $currency }}</strong>
            </span>
        </div>

        {{-- Ready-made lists --}}
        @include('partials.quick-queries', [
            'route' => 'stock.index',
            'queries' => \App\Models\MasterData\Product::STOCK_QUERIES,
            'counts' => $quickCounts,
            'current' => $quick,
        ])

        {{-- Filter & search form --}}
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <form method="GET" action="{{ route('stock.index') }}" class="row g-2 align-items-end">
                    @if($quick)
                        <input type="hidden" name="quick" value="{{ $quick }}">
                    @endif
                    <div class="col-md-6">
                        <label for="search" class="form-label mb-1">Search</label>
                        <input type="text" name="search" id="search" class="form-control"
                            placeholder="Name, code, barcode or brand..." value="{{ request('search') }}">
                    </div>
                    <div class="col-md-4">
                        <label for="category_id" class="form-label mb-1">Category</label>
                        <select name="category_id" id="category_id" data-picker="category" class="form-select">
                            <option value="">All categories</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" data-details="{{ json_encode($category->pickerDetails()) }}" @selected(request('category_id') == $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary w-100"><i class="bi bi-funnel"></i> Filter</button>
                        <a href="{{ route('stock.index') }}" class="btn btn-outline-secondary" title="Reset filters">
                            <i class="bi bi-x-circle"></i>
                        </a>
                    </div>
                </form>
            </div>
        </div>

        @if($products->isEmpty())
            <div class="alert alert-info">No products with stock tracking found.</div>
        @else
            <div class="card shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table id="stockTable" class="table table-striped table-hover table-bordered align-middle mb-0 text-nowrap">
                            <thead class="table-dark">
                                <tr>
                                    <th>Product</th>
                                    <th>Category</th>
                                    <th>By warehouse</th>
                                    <th class="text-end">Total</th>
                                    <th class="text-end">Reorder level</th>
                                    <th class="text-end">Value ({{ $currency }})</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($products as $product)
                                    @php $state = $product->stockStatus((float) $product->stock); @endphp
                                    <tr>
                                        <td>
                                            @canroute('masterdata.products.show')
                                            <a href="{{ route('masterdata.products.show', $product) }}" class="fw-semibold text-decoration-none">{{ $product->name }}</a>
                                            @else
                                            {{ $product->name }}
                                            @endcanroute
                                            <small class="d-block text-muted">{{ $product->code }}</small>
                                        </td>
                                        <td>{{ $product->category->name ?? '—' }}</td>
                                        <td>
                                            @forelse($product->warehouseStocks as $row)
                                                <div>{{ $row->warehouse->name ?? '—' }}: <strong>{{ $qty($row->quantity) }}</strong></div>
                                            @empty
                                                <span class="text-muted">—</span>
                                            @endforelse
                                        </td>
                                        <td class="text-end fw-semibold" data-order="{{ (float) $product->stock }}">
                                            {{ $qty($product->stock) }} <small class="text-muted">{{ $product->unit_label }}</small>
                                        </td>
                                        <td class="text-end">{{ $product->reorder_level ?: '—' }}</td>
                                        <td class="text-end" data-order="{{ $product->stock * $product->purchase_price }}">
                                            {{ number_format($product->stock * $product->purchase_price, 2) }}
                                        </td>
                                        <td><span class="badge bg-{{ $stockBadge[$state] }}">{{ $stockLabel[$state] }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="card-footer d-flex flex-column flex-md-row justify-content-between align-items-center gap-2">
                    <small class="text-muted">
                        Showing {{ $products->firstItem() }} to {{ $products->lastItem() }}
                        of {{ $products->total() }} products
                    </small>
                    {{ $products->links() }}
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
            $('#stockTable').DataTable({
                paging: false,
                searching: false,
                info: false,
                ordering: true,
                order: [],
                autoWidth: false,
                columnDefs: [{ orderable: false, targets: 2 }]
            });
        });
    </script>
@endpush
