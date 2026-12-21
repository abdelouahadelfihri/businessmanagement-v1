@include('masterdata.partners._orders', [
    'allUrl' => $allUrl ?? null,
    'title' => 'Purchase orders', 'excluded' => 'Draft, unapproved and cancelled', 'totals' => $orderTotals,
    'route' => 'purchases.purchasesorders.show', 'number' => 'po_number', 'date' => 'order_date', 'amount' => 'total_amount',
    'labels' => [], 'colors' => [
        'draft' => 'secondary', 'pending_approval' => 'warning', 'approved' => 'primary', 'sent' => 'info',
        'partially_received' => 'warning', 'received' => 'success', 'closed' => 'dark', 'cancelled' => 'danger',
    ],
])
