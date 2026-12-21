@extends('layouts.app')

@section('title', $supplier->name)

@section('content')
    @php
        $s = $supplier;
        $money = fn($v) => number_format((float) $v, 2);
        $orderColors = [
            'draft' => 'secondary', 'pending_approval' => 'warning', 'approved' => 'primary', 'sent' => 'info',
            'partially_received' => 'warning', 'received' => 'success', 'closed' => 'dark', 'cancelled' => 'danger',
        ];
        $paymentColors = ['unpaid' => 'danger', 'partial' => 'warning', 'paid' => 'success'];
        $label = fn($v) => ucfirst(str_replace('_', ' ', (string) $v));
        $hasDocs = $s->requests_count || $s->orders_count || $s->receipts_count || $s->invoices_count || $s->returns_count;
    @endphp

    <div class="container mt-4">
        <div class="d-flex justify-content-between align-items-start align-items-md-center mb-4 flex-column flex-md-row gap-2">
            <h1 class="mb-0">
                {{ $s->name }}
                <span class="badge bg-{{ $s->is_active ? 'success' : 'secondary' }} fs-6 align-middle">
                    {{ $s->is_active ? 'Active' : 'Inactive' }}
                </span>
                <small class="d-block fs-6 text-muted mt-1">
                    {{ $s->code }} · {{ \App\Models\MasterData\Supplier::TYPES[$s->type] ?? '' }}
                    @if($s->rating)
                        · <span class="text-warning">{{ str_repeat('★', $s->rating) }}</span>{{ str_repeat('☆', 5 - $s->rating) }}
                    @endif
                </small>
            </h1>

            <div class="d-flex flex-wrap gap-2">
                @canroute('purchases.purchasesorders.create')
                <a href="{{ route('purchases.purchasesorders.create', ['supplier_id' => $s->id]) }}" class="btn btn-outline-primary">
                    <i class="bi bi-bag-plus"></i> New purchase order
                </a>
                @endcanroute
                @canroute('masterdata.suppliers.edit')
                <a href="{{ route('masterdata.suppliers.edit', $s) }}" class="btn btn-warning">
                    <i class="bi bi-pencil-square"></i> Edit
                </a>
                @endcanroute
                @unless($hasDocs)
                    @canroute('masterdata.suppliers.destroy')
                    <form action="{{ route('masterdata.suppliers.destroy', $s) }}" method="POST"
                        onsubmit="return confirm('Delete this supplier?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger"><i class="bi bi-trash"></i> Delete</button>
                    </form>
                    @endcanroute
                @endunless
                @canroute('masterdata.suppliers.index')
                <a href="{{ route('masterdata.suppliers.index') }}" class="btn btn-outline-secondary">Back</a>
                @endcanroute
            </div>
        </div>

        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        @if($stats['credit'] > 0)
            <div class="alert alert-info">
                <i class="bi bi-file-earmark-minus"></i>
                <strong>{{ $money($stats['credit']) }} {{ $s->currency }}</strong> of supplier credit has not been used yet.
                @canroute('purchases.purchasescreditnotes.index')
                <a href="{{ route('purchases.purchasescreditnotes.index', ['supplier_id' => $s->id, 'unused' => 1]) }}">See credit notes</a>
                @endcanroute
            </div>
        @endif

        @include('masterdata.partners._missing', ['missing' => $s->missingDetails(), 'editRoute' => 'masterdata.suppliers.edit', 'model' => $s])

        <div class="row g-3">
            <div class="col-lg-5 col-xxl-4">
                @include('masterdata.partners._facts', ['title' => 'Contact details', 'icon' => 'bi-telephone', 'rows' => [
                    'Email' => ['value' => $s->email, 'href' => 'mailto:' . $s->email],
                    'Phone' => ['value' => $s->phone, 'href' => 'tel:' . $s->phone],
                    'Mobile' => ['value' => $s->mobile, 'href' => 'tel:' . $s->mobile],
                    'Website' => ['value' => $s->website, 'href' => (string) $s->website],
                    'Address' => ['value' => $s->full_address, 'multiline' => true, 'copy' => true],
                    'Supplier since' => $s->created_at?->format('Y-m-d'),
                ]])
                @include('masterdata.partners._facts', ['title' => 'Legal identifiers', 'icon' => 'bi-building-check', 'rows' => [
                    'ICE' => ['value' => $s->ice, 'copy' => true],
                    'IF (tax ID)' => ['value' => $s->tax_id, 'copy' => true],
                    'RC (trade register)' => ['value' => $s->trade_register, 'copy' => true],
                    'Patente' => ['value' => $s->patente, 'copy' => true],
                ]])
                @include('masterdata.partners._facts', ['title' => 'Bank details', 'icon' => 'bi-bank', 'rows' => [
                    'Bank' => $s->bank_name,
                    'RIB' => ['value' => $s->rib, 'copy' => true],
                    'SWIFT / BIC' => ['value' => $s->swift, 'copy' => true],
                ]])
                @include('masterdata.partners._facts', ['title' => 'Purchasing terms', 'icon' => 'bi-briefcase', 'rows' => [
                    'Payment terms' => $s->payment_terms_days . ' days',
                    'Payment method' => \App\Models\MasterData\Supplier::PAYMENT_METHODS[$s->payment_method] ?? null,
                    'Currency' => $s->currency,
                    'Lead time' => $s->lead_time_days !== null ? $s->lead_time_days . ' days' : null,
                    'Minimum order' => $s->minimum_order > 0 ? $money($s->minimum_order) . ' ' . $s->currency : null,
                    'Discount granted' => $money($s->discount_percent) . ' %',
                ]])
            </div>

            <div class="col-lg-7 col-xxl-8">
                <div class="row g-3 mb-3">
                    @foreach([
                        ['Total purchased', $money($stats['purchased']) . ' ' . $s->currency, 'bi-bag', 'primary'],
                        ['Total paid', $money($stats['paid']) . ' ' . $s->currency, 'bi-cash-coin', 'success'],
                        ['Amount due', $money($stats['due']) . ' ' . $s->currency, 'bi-credit-card', $stats['due'] > 0 ? 'danger' : 'secondary'],
                        ['Overdue invoices', $stats['overdue'], 'bi-exclamation-triangle', $stats['overdue'] ? 'danger' : 'secondary'],
                    ] as [$title, $value, $icon, $tone])
                        <div class="col-6 col-xl-3">
                            <div class="card shadow-sm h-100">
                                <div class="card-body">
                                    <small class="text-muted d-block mb-1"><i class="bi {{ $icon }} text-{{ $tone }}"></i> {{ $title }}</small>
                                    <div class="fs-5 fw-bold text-break">{{ $value }}</div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                @include('crm.contacts._list', ['owner' => $s])

                @include('masterdata.partners._orders', [
                    'title' => 'Purchase orders', 'excluded' => 'Draft, unapproved and cancelled', 'totals' => $orderTotals,
                    'route' => 'purchases.purchasesorders.show', 'number' => 'po_number', 'date' => 'order_date', 'amount' => 'total_amount',
                    'labels' => [], 'colors' => $orderColors,
                ])

                {{-- Activity --}}
                <div class="card shadow-sm mb-3">
                    <div class="card-header fw-semibold d-flex flex-wrap gap-2 gap-md-3">
                        <span>Activity</span>
                        <span class="badge bg-light text-dark">{{ $s->requests_count }} requests</span>
                        <span class="badge bg-light text-dark">{{ $s->orders_count }} orders</span>
                        <span class="badge bg-light text-dark">{{ $s->receipts_count }} receipts</span>
                        <span class="badge bg-light text-dark">{{ $s->invoices_count }} invoices</span>
                        <span class="badge bg-light text-dark">{{ $s->returns_count }} returns</span>
                    </div>
                    <div class="card-body row g-3">
                        <div class="col-12">
                            <h6 class="fw-semibold">Recent invoices</h6>
                            <div class="table-responsive">
                                <table class="table table-bordered align-middle mb-0 small text-nowrap">
                                    <thead class="table-light">
                                        <tr><th>Invoice</th><th>Date</th><th>Due</th><th class="text-end">Total</th><th>Payment</th></tr>
                                    </thead>
                                    <tbody>
                                        @forelse($recentInvoices as $invoice)
                                            <tr>
                                                <td>
                                                    @canroute('purchases.purchasesinvoices.show')
                                                    <a href="{{ route('purchases.purchasesinvoices.show', $invoice) }}">{{ $invoice->invoice_number }}</a>
                                                    @else
                                                    {{ $invoice->invoice_number }}
                                                    @endcanroute
                                                    @if($invoice->supplier_invoice_number)
                                                        <small class="d-block text-muted">{{ $invoice->supplier_invoice_number }}</small>
                                                    @endif
                                                </td>
                                                <td>{{ optional($invoice->date)->format('Y-m-d') }}</td>
                                                <td>{{ optional($invoice->due_date)->format('Y-m-d') ?? '—' }}</td>
                                                <td class="text-end">{{ $money($invoice->total) }}</td>
                                                <td>
                                                    @if($invoice->status === 'validated')
                                                        <span class="badge bg-{{ $paymentColors[$invoice->payment_status] ?? 'secondary' }}">{{ $label($invoice->payment_status ?? 'unpaid') }}</span>
                                                    @else
                                                        <span class="badge bg-secondary">{{ $label($invoice->status) }}</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="5" class="text-center text-muted">No invoices yet.</td></tr>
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
                        <p class="text-muted mb-0">{!! nl2br(e($s->notes ?: '—')) !!}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
