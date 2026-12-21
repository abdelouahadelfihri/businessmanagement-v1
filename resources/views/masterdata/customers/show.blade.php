@extends('layouts.app')

@section('title', $customer->name)

@section('content')
    @php
        $c = $customer;
        $money = fn($v) => number_format((float) $v, 2);
        $invoiceLabels = \App\Models\Sales\SaleInvoice::STATUSES;
        $invoiceColors = \App\Models\Sales\SaleInvoice::STATUS_COLORS;
        $orderLabels = \App\Models\Sales\SaleOrder::STATUSES;
        $orderColors = \App\Models\Sales\SaleOrder::STATUS_COLORS;
        $overLimit = $c->credit_limit > 0 && $stats['outstanding'] > $c->credit_limit;
    @endphp

    <div class="container mt-4">
        <div class="d-flex justify-content-between align-items-start align-items-md-center mb-4 flex-column flex-md-row gap-2">
            <h1 class="mb-0">
                {{ $c->name }}
                <span class="badge bg-{{ $c->is_active ? 'success' : 'secondary' }} fs-6 align-middle">
                    {{ $c->is_active ? 'Active' : 'Inactive' }}
                </span>
                <small class="d-block fs-6 text-muted mt-1">
                    {{ $c->code }} · {{ \App\Models\MasterData\Customer::TYPES[$c->type] ?? '' }}
                </small>
            </h1>

            <div class="d-flex flex-wrap gap-2">
                @canroute('sales.salesquotations.create')
                <a href="{{ route('sales.salesquotations.create', ['customer_id' => $c->id]) }}" class="btn btn-outline-primary">
                    <i class="bi bi-file-earmark-plus"></i> New quotation
                </a>
                @endcanroute
                @canroute('masterdata.customers.edit')
                <a href="{{ route('masterdata.customers.edit', $c) }}" class="btn btn-warning">
                    <i class="bi bi-pencil-square"></i> Edit
                </a>
                @endcanroute
                @unless($c->quotations_count || $c->orders_count || $c->invoices_count || $c->returns_count)
                    @canroute('masterdata.customers.destroy')
                    <form action="{{ route('masterdata.customers.destroy', $c) }}" method="POST"
                        onsubmit="return confirm('Delete this customer?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger"><i class="bi bi-trash"></i> Delete</button>
                    </form>
                    @endcanroute
                @endunless
                @canroute('masterdata.customers.index')
                <a href="{{ route('masterdata.customers.index') }}" class="btn btn-outline-secondary">Back</a>
                @endcanroute
            </div>
        </div>

        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        @if($c->sourceProspect)
            <div class="alert alert-info">
                <i class="bi bi-bullseye"></i>
                Converted from prospect
                @canroute('crm.prospects.show')
                <a href="{{ route('crm.prospects.show', $c->sourceProspect) }}" class="alert-link">{{ $c->sourceProspect->code }}</a>
                @else
                {{ $c->sourceProspect->code }}
                @endcanroute
                on {{ optional($c->sourceProspect->converted_at)->format('Y-m-d') }}
                (source: {{ \App\Models\CRM\Prospect::SOURCES[$c->sourceProspect->source] ?? '—' }}).
            </div>
        @endif

        @if($overLimit)
            <div class="alert alert-warning">
                <i class="bi bi-exclamation-triangle-fill"></i>
                Outstanding balance ({{ $money($stats['outstanding']) }} {{ $c->currency }}) is above the credit limit
                of {{ $money($c->credit_limit) }} {{ $c->currency }}.
            </div>
        @endif

        @include('masterdata.partners._missing', ['missing' => $c->missingDetails(), 'editRoute' => 'masterdata.customers.edit', 'model' => $c])

        <div class="row g-3">
            <div class="col-lg-5 col-xxl-4">
                @include('masterdata.partners._facts', ['title' => 'Contact details', 'icon' => 'bi-telephone', 'rows' => [
                    'Email' => ['value' => $c->email, 'href' => 'mailto:' . $c->email],
                    'Phone' => ['value' => $c->phone, 'href' => 'tel:' . $c->phone],
                    'Mobile' => ['value' => $c->mobile, 'href' => 'tel:' . $c->mobile],
                    'Website' => ['value' => $c->website, 'href' => (string) $c->website],
                    'Address' => ['value' => $c->full_address, 'multiline' => true, 'copy' => true],
                    'Shipping address' => ['value' => $c->shipping_address ?: 'Same as billing', 'multiline' => true],
                    'Customer since' => $c->created_at?->format('Y-m-d'),
                ]])
                @include('masterdata.partners._facts', ['title' => 'Legal identifiers', 'icon' => 'bi-building-check', 'rows' => [
                    'ICE' => ['value' => $c->ice, 'copy' => true],
                    'IF (tax ID)' => ['value' => $c->tax_id, 'copy' => true],
                    'RC (trade register)' => ['value' => $c->trade_register, 'copy' => true],
                    'Patente' => ['value' => $c->patente, 'copy' => true],
                ]])
                @include('masterdata.partners._facts', ['title' => 'Commercial terms', 'icon' => 'bi-briefcase', 'rows' => [
                    'Payment terms' => $c->payment_terms_days . ' days',
                    'Currency' => $c->currency,
                    'Credit limit' => $c->credit_limit > 0 ? $money($c->credit_limit) . ' ' . $c->currency : 'No limit',
                    'Default discount' => $money($c->discount_percent) . ' %',
                ]])
            </div>

            <div class="col-lg-7 col-xxl-8">
                <div class="row g-3 mb-3">
                    @foreach([
                        ['Total invoiced', $money($stats['invoiced']) . ' ' . $c->currency, 'bi-receipt', 'primary'],
                        ['Total paid', $money($stats['paid']) . ' ' . $c->currency, 'bi-cash-coin', 'success'],
                        ['Outstanding', $money($stats['outstanding']) . ' ' . $c->currency, 'bi-wallet2', $stats['outstanding'] > 0 ? 'warning' : 'secondary'],
                        ['Overdue invoices', $stats['overdue'], 'bi-exclamation-triangle', $stats['overdue'] ? 'danger' : 'secondary'],
                    ] as [$label, $value, $icon, $tone])
                        <div class="col-6 col-xl-3">
                            <div class="card shadow-sm h-100">
                                <div class="card-body">
                                    <small class="text-muted d-block mb-1"><i class="bi {{ $icon }} text-{{ $tone }}"></i> {{ $label }}</small>
                                    <div class="fs-5 fw-bold text-break">{{ $value }}</div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if($c->credit_limit > 0)
                    @php $used = round($stats['outstanding'] / $c->credit_limit * 100); @endphp
                    <div class="card shadow-sm mb-3">
                        <div class="card-body">
                            <div class="d-flex justify-content-between small mb-1">
                                <span class="text-muted">Credit used</span>
                                <span>{{ $money($stats['outstanding']) }} of {{ $money($c->credit_limit) }} {{ $c->currency }} ({{ $used }}%)</span>
                            </div>
                            <div class="progress" style="height: 8px;" role="progressbar" aria-label="Credit used" aria-valuenow="{{ min(100, $used) }}" aria-valuemin="0" aria-valuemax="100">
                                <div class="progress-bar bg-{{ $used > 100 ? 'danger' : ($used >= 80 ? 'warning' : 'success') }}" style="width: {{ min(100, $used) }}%"></div>
                            </div>
                        </div>
                    </div>
                @endif

                @include('crm.contacts._list', ['owner' => $c])

                @include('masterdata.partners._orders', [
                    'title' => 'Sales orders', 'excluded' => 'Draft and cancelled', 'totals' => $orderTotals,
                    'route' => 'sales.salesorders.show', 'number' => 'order_number', 'date' => 'date', 'amount' => 'total',
                    'labels' => $orderLabels, 'colors' => $orderColors,
                ])

                {{-- Activity --}}
                <div class="card shadow-sm mb-3">
                    <div class="card-header fw-semibold d-flex flex-wrap gap-3">
                        <span>Activity</span>
                        <span class="badge bg-light text-dark">{{ $c->quotations_count }} quotations</span>
                        <span class="badge bg-light text-dark">{{ $c->orders_count }} orders</span>
                        <span class="badge bg-light text-dark">{{ $c->invoices_count }} invoices</span>
                        <span class="badge bg-light text-dark">{{ $c->returns_count }} returns</span>
                    </div>
                    <div class="card-body row g-3">
                        <div class="col-12">
                            <div class="d-flex justify-content-between">
                                <h6 class="fw-semibold">Recent invoices</h6>
                                @canroute('sales.salesinvoices.index')
                                <a href="{{ route('sales.salesinvoices.index', ['customer_id' => $c->id]) }}" class="small">See all</a>
                                @endcanroute
                            </div>
                            <div class="table-responsive">
                                <table class="table table-bordered align-middle mb-0 small text-nowrap">
                                    <thead class="table-light">
                                        <tr><th>Invoice</th><th>Date</th><th>Due</th><th class="text-end">Total</th><th class="text-end">Balance</th><th>Status</th></tr>
                                    </thead>
                                    <tbody>
                                        @forelse($recentInvoices as $invoice)
                                            <tr>
                                                <td>@canroute('sales.salesinvoices.show')<a href="{{ route('sales.salesinvoices.show', $invoice) }}">{{ $invoice->invoice_number }}</a>@else {{ $invoice->invoice_number }}@endcanroute</td>
                                                <td>{{ optional($invoice->date)->format('Y-m-d') }}</td>
                                                <td class="{{ $invoice->isOverdue() ? 'text-danger fw-semibold' : '' }}">{{ optional($invoice->due_date)->format('Y-m-d') ?? '—' }}</td>
                                                <td class="text-end">{{ $money($invoice->total) }}</td>
                                                <td class="text-end">{{ $money($invoice->balance_due) }}</td>
                                                <td><span class="badge bg-{{ $invoiceColors[$invoice->status] ?? 'secondary' }}">{{ $invoiceLabels[$invoice->status] ?? ucfirst($invoice->status) }}</span></td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="6" class="text-center text-muted">No invoices yet.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card shadow-sm mb-4">
                    <div class="card-body">
                        <h6 class="fw-semibold">Notes</h6>
                        <p class="text-muted mb-0">{!! nl2br(e($c->notes ?: '—')) !!}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
