@extends('layouts.app')

@section('content')
    <div class="container mt-4">
        <h1 class="mb-4">New Stock Movement</h1>

        @if($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <form action="{{ route('masterdata.stocksmovements.store') }}" method="POST">
            @csrf
            <div class="card shadow-sm mb-3">
                <div class="card-body row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="product_id">Product *</label>
                        <div class="input-group">
                            <select name="product_id" id="product_id" data-picker="product" class="form-select" required>
                                <option value="">Select a product</option>
                                @foreach($products as $product)
                                    <option value="{{ $product->id }}" data-details="{{ json_encode($product->pickerDetails()) }}" @selected(old('product_id') == $product->id)>{{ $product->name }}</option>
                                @endforeach
                            </select>
                            @include('partials.quick-add', ['route' => 'masterdata.products.create', 'title' => 'New product'])
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="warehouse_id">Warehouse *</label>
                        <div class="input-group">
                            <select name="warehouse_id" id="warehouse_id" data-picker="warehouse" class="form-select" required>
                                <option value="">Select a warehouse</option>
                                @foreach($warehouses as $warehouse)
                                    <option value="{{ $warehouse->id }}" data-details="{{ json_encode($warehouse->pickerDetails()) }}" @selected(old('warehouse_id') == $warehouse->id)>{{ $warehouse->name }}</option>
                                @endforeach
                            </select>
                            @include('partials.quick-add', ['route' => 'masterdata.warehouses.create', 'title' => 'New warehouse'])
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="type">Type *</label>
                        <select name="type" id="type" class="form-select" required>
                            <option value="in" @selected(old('type') === 'in')>In: add to the stock</option>
                            <option value="out" @selected(old('type') === 'out')>Out: remove from the stock</option>
                            <option value="count" @selected(old('type') === 'count')>Stock count: set the real quantity</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="quantity">Quantity *</label>
                        <input type="number" name="quantity" id="quantity" class="form-control" step="0.001" min="0" value="{{ old('quantity') }}" required>
                        <small class="text-muted">For a stock count, enter what you counted.</small>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="date">Date *</label>
                        <input type="date" name="date" id="date" class="form-control" value="{{ old('date', date('Y-m-d')) }}" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="reason">Reason</label>
                        <input type="text" name="reason" id="reason" class="form-control" maxlength="200" value="{{ old('reason') }}"
                            placeholder="e.g. Opening stock, damaged goods, loss">
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2 mb-5">
                <button class="btn btn-success"><i class="bi bi-save"></i> Save</button>
                @canroute('masterdata.stocksmovements.index')
                <a href="{{ route('masterdata.stocksmovements.index') }}" class="btn btn-outline-secondary">Cancel</a>
                @endcanroute
            </div>
        </form>
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
@endpush
