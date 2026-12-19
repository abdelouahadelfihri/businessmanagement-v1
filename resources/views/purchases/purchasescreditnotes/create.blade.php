@extends('layouts.app')

@section('content')
    <div class="container mt-4">
        <h1 class="mb-4">New Supplier Credit Note</h1>

        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        @if($note)
            <form method="POST" action="{{ route('purchases.purchasescreditnotes.store') }}">
                @csrf
                @include('purchases.purchasescreditnotes._form')
            </form>
        @else
            <p class="text-muted">What is this credit note for?</p>

            <div class="row g-3">
                <div class="col-lg-4">
                    <div class="card shadow-sm h-100">
                        <div class="card-header fw-semibold"><i class="bi bi-arrow-return-left"></i> Returned goods</div>
                        <div class="card-body">
                            @if($returns->isEmpty())
                                <p class="text-muted mb-0">No validated return is waiting for a credit note.</p>
                            @else
                                <form method="GET" action="{{ route('purchases.purchasescreditnotes.create') }}">
                                    <label class="form-label" for="purchase_return_id">Purchase return</label>
                                    <select name="purchase_return_id" id="purchase_return_id" class="form-select mb-3" required>
                                        <option value="">Select a return</option>
                                        @foreach($returns as $return)
                                            <option value="{{ $return->id }}">{{ $return->return_number }} — {{ $return->supplier->name ?? '—' }} ({{ number_format($return->total, 2) }} {{ $return->currency }})</option>
                                        @endforeach
                                    </select>
                                    <button class="btn btn-primary w-100">Continue</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="card shadow-sm h-100">
                        <div class="card-header fw-semibold"><i class="bi bi-receipt"></i> Invoice correction</div>
                        <div class="card-body">
                            @if($invoices->isEmpty())
                                <p class="text-muted mb-0">There is no validated purchase invoice.</p>
                            @else
                                <form method="GET" action="{{ route('purchases.purchasescreditnotes.create') }}">
                                    <label class="form-label" for="purchase_invoice_id">Purchase invoice</label>
                                    <select name="purchase_invoice_id" id="purchase_invoice_id" class="form-select mb-3" required>
                                        <option value="">Select an invoice</option>
                                        @foreach($invoices as $invoice)
                                            <option value="{{ $invoice->id }}">{{ $invoice->invoice_number }} — {{ $invoice->supplier->name ?? '—' }} ({{ number_format($invoice->total, 2) }} {{ $invoice->currency }})</option>
                                        @endforeach
                                    </select>
                                    <button class="btn btn-primary w-100">Continue</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="card shadow-sm h-100">
                        <div class="card-header fw-semibold"><i class="bi bi-percent"></i> Rebate or other</div>
                        <div class="card-body">
                            <form method="GET" action="{{ route('purchases.purchasescreditnotes.create') }}">
                                <label class="form-label" for="supplier_id">Supplier</label>
                                <select name="supplier_id" id="supplier_id" class="form-select mb-3" required>
                                    <option value="">Select a supplier</option>
                                    @foreach($suppliers as $supplier)
                                        <option value="{{ $supplier->id }}">{{ $supplier->name }}</option>
                                    @endforeach
                                </select>
                                <button class="btn btn-primary w-100">Continue</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
@endpush
