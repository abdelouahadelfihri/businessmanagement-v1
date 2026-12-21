{{--
    Order figures (one line per currency) and the full order list of a customer or supplier.
    Expects $orders (paginator), $totals (orderTotals()), $title, $excluded, $route,
    $number / $date / $amount (column names), $labels and $colors (by status).
    With $allUrl (edit pages) only the latest orders are shown and links open in a new tab, so nothing typed is lost.
--}}
@php $money = fn($v) => number_format((float) $v, 2); @endphp

<div class="card shadow-sm mb-3" id="orders">
    <div class="card-header fw-semibold"><i class="bi bi-cart"></i> {{ $title }} <span class="badge bg-light text-dark ms-1">{{ $orders->total() }}</span></div>

    @if($orders->total())
        <div class="card-body border-bottom">
            @forelse($totals as $row)
                <div class="row g-3 {{ $loop->last ? '' : 'mb-3' }}">
                    @foreach([
                        ['Smallest order', $row->smallest, 'bi-arrow-down-circle', 'secondary'],
                        ['Biggest order', $row->biggest, 'bi-arrow-up-circle', 'primary'],
                        ["Total of {$row->orders_count} " . Str::plural('order', $row->orders_count), $row->total, 'bi-calculator', 'success'],
                    ] as [$name, $value, $icon, $tone])
                        <div class="col-sm-4">
                            <small class="text-muted d-block"><i class="bi {{ $icon }} text-{{ $tone }}"></i> {{ $name }}</small>
                            <span class="fw-bold text-break">{{ $money($value) }} {{ $row->currency }}</span>
                        </div>
                    @endforeach
                </div>
            @empty
                <span class="text-muted">No confirmed orders yet.</span>
            @endforelse
            <div class="form-text mb-0">Amounts include VAT. {{ $excluded }} orders are listed but not counted.</div>
        </div>
    @endif

    <div class="table-responsive">
        <table class="table align-middle mb-0 small text-nowrap">
            <thead class="table-light">
                <tr><th>Order</th><th>Date</th><th class="text-end">Total</th><th>Status</th></tr>
            </thead>
            <tbody>
                @forelse($orders as $order)
                    <tr>
                        <td>@canroute($route)<a href="{{ route($route, $order) }}" @if($allUrl) target="_blank" @endif>{{ $order->$number }}</a>@else{{ $order->$number }}@endcanroute</td>
                        <td>{{ $order->$date?->format('Y-m-d') ?? '—' }}</td>
                        <td class="text-end">{{ $money($order->$amount) }} {{ $order->currency }}</td>
                        <td><span class="badge bg-{{ $colors[$order->status] ?? 'secondary' }}">{{ $labels[$order->status] ?? ucfirst(str_replace('_', ' ', $order->status)) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center text-muted">No orders yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($orders->hasPages() && $allUrl)
        <div class="card-body py-2 small"><a href="{{ $allUrl }}" target="_blank">See all {{ $orders->total() }} orders</a></div>
    @elseif($orders->hasPages())
        <div class="card-body pb-0 d-print-none">{{ $orders->links('pagination::bootstrap-5') }}</div>
    @endif
</div>
