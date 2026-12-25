@extends('layouts.app')

@section('content')
    <div class="container mt-4">
        <h1 class="mb-4">New Sales Delivery</h1>

        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        @if(!$saleOrder)
            {{-- Step 1: choose the order to deliver --}}
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Which order do you want to deliver?</div>
                <div class="card-body">
                    @if($orders->isEmpty())
                        <div class="alert alert-info mb-0">
                            No order is waiting for delivery. Orders must be <strong>confirmed</strong> or
                            <strong>processing</strong> to be delivered.
                        </div>
                    @else
                        @canroute('sales.salesdeliveries.create')
                        <form method="GET" action="{{ route('sales.salesdeliveries.create') }}"
                            class="row g-2 align-items-end">
                            <div class="col-md-9">
                                <label class="form-label mb-1" for="sales_order_id">Sales order *</label>
                                <select name="sales_order_id" id="sales_order_id" data-picker="sales order" class="form-select" required>
                                    <option value="">Select an order</option>
                                    @foreach($orders as $order)
                                        <option value="{{ $order->id }}" data-details="{{ json_encode($order->pickerDetails()) }}">
                                            {{ $order->order_number }} — {{ $order->customer->name ?? '—' }}
                                            ({{ ucfirst($order->status) }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <button type="submit" class="btn btn-primary w-100">
                                    Continue <i class="bi bi-arrow-right"></i>
                                </button>
                            </div>
                        </form>
                        @endcanroute
                    @endif
                </div>
            </div>
            <div class="mt-3">
                @canroute('sales.salesdeliveries.index')
                <a href="{{ route('sales.salesdeliveries.index') }}" class="btn btn-outline-secondary">Back</a>
                @endcanroute
            </div>
        @else
            {{-- Step 2: the delivery form --}}
            <form method="POST" action="{{ route('sales.salesdeliveries.store') }}">
                @csrf
                @include('sales.salesdeliveries._form')
            </form>
        @endif
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
@endpush
