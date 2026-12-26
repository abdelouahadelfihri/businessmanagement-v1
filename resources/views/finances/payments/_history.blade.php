{{-- Payments of one invoice. $invoice: SaleInvoice or PurchaseInvoice --}}
@if($invoice->payments->isNotEmpty())
    <div class="card shadow-sm mb-3">
        <div class="card-header fw-semibold">Payments</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th class="text-end">Amount</th>
                            <th>Method</th>
                            <th>Reference</th>
                            <th>Recorded by</th>
                            <th class="d-print-none"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($invoice->payments as $payment)
                            <tr>
                                <td>{{ $payment->payment_date->format('Y-m-d') }}</td>
                                <td class="text-end">{{ number_format((float) $payment->amount, 2) }} {{ $invoice->currency }}</td>
                                <td>{{ $payment->method_label ?? '—' }}</td>
                                <td>{{ $payment->reference ?? '—' }}</td>
                                <td>{{ $payment->createdBy->name ?? '—' }}</td>
                                <td class="text-end d-print-none">@include('finances.payments._delete')</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endif
