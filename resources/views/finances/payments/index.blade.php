@extends('layouts.app')

@section('title', 'Payments')

@section('content')
    <div class="container mt-4">
        <h1 class="mb-4">List of Payments</h1>

        <div class="mb-3">
            @canroute('finances.payments.create')
            <a class="btn btn-primary rounded-pill shadow-sm d-inline-flex align-items-center gap-2"
                href="{{ route('finances.payments.create') }}">
                <i class="bi bi-plus-lg"></i> Add a Payment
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
            'route' => 'finances.payments.index',
            'queries' => \App\Models\Finance\Payment::QUICK_QUERIES,
            'counts' => $quickCounts,
            'current' => $quick,
        ])

        {{-- Filter & search form --}}
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <form method="GET" action="{{ route('finances.payments.index') }}" class="row g-2 align-items-end">
                    @if($quick)
                        <input type="hidden" name="quick" value="{{ $quick }}">
                    @endif
                    <div class="col-md-4">
                        <label for="search" class="form-label mb-1">Search</label>
                        <input type="text" name="search" id="search" class="form-control"
                            placeholder="Invoice n°, customer, supplier, reference..." value="{{ request('search') }}">
                    </div>
                    <div class="col-md-2">
                        <label for="payment_method" class="form-label mb-1">Method</label>
                        <select name="payment_method" id="payment_method" class="form-select">
                            <option value="">All methods</option>
                            @foreach(\App\Models\Finance\Payment::METHODS as $key => $label)
                                <option value="{{ $key }}" @selected(request('payment_method') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label for="date_from" class="form-label mb-1">From</label>
                        <input type="date" name="date_from" id="date_from" class="form-control" value="{{ request('date_from') }}">
                    </div>
                    <div class="col-6 col-md-2">
                        <label for="date_to" class="form-label mb-1">To</label>
                        <input type="date" name="date_to" id="date_to" class="form-control" value="{{ request('date_to') }}">
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary w-100"><i class="bi bi-funnel"></i> Filter</button>
                        <a href="{{ route('finances.payments.index') }}" class="btn btn-outline-secondary" title="Reset filters">
                            <i class="bi bi-x-circle"></i>
                        </a>
                    </div>
                </form>
            </div>
        </div>

        @if($payments->isEmpty())
            <div class="alert alert-info">No payments found.</div>
        @else
            <div class="card shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table id="paymentsTable" class="table table-striped table-hover table-bordered align-middle mb-0 text-nowrap">
                            <thead class="table-dark">
                                <tr>
                                    <th>Date</th>
                                    <th>Type</th>
                                    <th>Invoice</th>
                                    <th>Customer / supplier</th>
                                    <th class="text-end">Amount</th>
                                    <th>Method</th>
                                    <th>Reference</th>
                                    <th>Recorded by</th>
                                    <th class="text-center" style="width: 80px;">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($payments as $payment)
                                    @php
                                        $invoice = $payment->payable;
                                        $received = $payment->isReceived();
                                        $show = $received ? 'sales.salesinvoices.show' : 'purchases.purchasesinvoices.show';
                                    @endphp
                                    <tr>
                                        <td>{{ $payment->payment_date->format('Y-m-d') }}</td>
                                        <td><span class="badge bg-{{ $received ? 'success' : 'danger' }}">{{ $received ? 'Received' : 'Paid' }}</span></td>
                                        <td>
                                            @if(!$invoice)
                                                —
                                            @elseif(auth()->user()->canAccessRoute($show))
                                                <a href="{{ route($show, $invoice) }}">{{ $invoice->invoice_number }}</a>
                                            @else
                                                {{ $invoice->invoice_number }}
                                            @endif
                                        </td>
                                        <td>{{ ($received ? $invoice?->customer : $invoice?->supplier)?->name ?? '—' }}</td>
                                        <td class="text-end fw-semibold" data-order="{{ $payment->amount }}">
                                            {{ number_format((float) $payment->amount, 2) }} {{ $invoice?->currency }}
                                        </td>
                                        <td>{{ $payment->method_label ?? '—' }}</td>
                                        <td>{{ $payment->reference ?? '—' }}</td>
                                        <td>{{ $payment->createdBy->name ?? '—' }}</td>
                                        <td class="text-center">@include('finances.payments._delete')</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="card-footer d-flex flex-column flex-md-row justify-content-between align-items-center gap-2">
                    <small class="text-muted">
                        Showing {{ $payments->firstItem() }} to {{ $payments->lastItem() }}
                        of {{ $payments->total() }} payments
                    </small>
                    {{ $payments->links() }}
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
            $('#paymentsTable').DataTable({
                paging: false,
                searching: false,
                info: false,
                ordering: true,
                order: [],
                autoWidth: false,
                columnDefs: [{ orderable: false, targets: -1 }]
            });
        });
    </script>
@endpush
