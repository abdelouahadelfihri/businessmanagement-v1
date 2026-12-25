@extends('layouts.app')

@section('content')
    <div class="container mt-4">
        <h1 class="mb-4">New Purchase Return</h1>

        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        @if(!$receipt)
            {{-- Step 1: choose the receipt the goods came in with --}}
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Which receipt are you returning goods from?</div>
                <div class="card-body">
                    @if($receipts->isEmpty())
                        <div class="alert alert-info mb-0">
                            Nothing can be returned yet. Only
                            <strong>validated receipts</strong> with goods left to return are listed here.
                        </div>
                    @else
                        @canroute('purchases.purchasesreturns.create')
                        <form method="GET" action="{{ route('purchases.purchasesreturns.create') }}"
                            class="row g-2 align-items-end">
                            <div class="col-md-9">
                                <label class="form-label mb-1">Purchase receipt *</label>
                                <select name="purchase_receipt_id" id="purchase_receipt_id" data-picker="purchase receipt" class="form-select" required>
                                    <option value="">Select a receipt</option>
                                    @foreach($receipts as $item)
                                        <option value="{{ $item->id }}" data-details="{{ json_encode($item->pickerDetails()) }}">
                                            {{ $item->receipt_number }} — {{ $item->supplier->name ?? '—' }}
                                            ({{ optional($item->date)->format('Y-m-d') }})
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
                @canroute('purchases.purchasesreturns.index')
                <a href="{{ route('purchases.purchasesreturns.index') }}" class="btn btn-outline-secondary">Back</a>
                @endcanroute
            </div>
        @else
            {{-- Step 2: the return form --}}
            <form method="POST" action="{{ route('purchases.purchasesreturns.store') }}">
                @csrf
                @include('purchases.purchasesreturns._form')
            </form>
        @endif
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
@endpush
