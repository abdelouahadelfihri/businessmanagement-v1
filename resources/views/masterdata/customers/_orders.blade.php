@include('masterdata.partners._orders', [
    'allUrl' => $allUrl ?? null,
    'title' => 'Sales orders', 'excluded' => 'Draft and cancelled', 'totals' => $orderTotals,
    'route' => 'sales.salesorders.show', 'number' => 'order_number', 'date' => 'date', 'amount' => 'total',
    'labels' => \App\Models\Sales\SaleOrder::STATUSES, 'colors' => \App\Models\Sales\SaleOrder::STATUS_COLORS,
])
