@extends('layouts.app')

@section('content')
    <div class="container mt-4">
        <h1 class="mb-4">Edit Stock Movement #{{ $movement->id }}</h1>

        @if($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <form action="{{ route('masterdata.stocksmovements.update', $movement) }}" method="POST">
            @csrf
            @method('PUT')
            <div class="card shadow-sm mb-3">
                <div class="card-body row g-3">
                    <div class="col-md-6"><small class="text-muted d-block">Product</small>{{ $movement->product->name ?? '—' }}</div>
                    <div class="col-md-6"><small class="text-muted d-block">Warehouse</small>{{ $movement->warehouse->name ?? '—' }}</div>
                    <div class="col-md-4">
                        <label class="form-label" for="type">Type *</label>
                        <select name="type" id="type" class="form-select" required>
                            <option value="in" @selected(old('type', $movement->type) === 'in')>In: add to the stock</option>
                            <option value="out" @selected(old('type', $movement->type) === 'out')>Out: remove from the stock</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="quantity">Quantity *</label>
                        <input type="number" name="quantity" id="quantity" class="form-control" step="0.001" min="0.001"
                            value="{{ old('quantity', (float) $movement->quantity) }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="date">Date *</label>
                        <input type="date" name="date" id="date" class="form-control" value="{{ old('date', $movement->date->format('Y-m-d')) }}" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="reason">Reason</label>
                        <input type="text" name="reason" id="reason" class="form-control" maxlength="255" value="{{ old('reason', $movement->reason) }}">
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2 mb-5">
                <button class="btn btn-primary"><i class="bi bi-save"></i> Update</button>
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
