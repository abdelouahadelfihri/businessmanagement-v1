{{-- Given to one supplier: must never mention the other suppliers, their prices or the internal notes --}}
@php $qty = fn($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0'; @endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $quotation->quotation_number }}, {{ $offer->supplier->name }}</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
</head>
<body class="bg-white">
    <div class="container py-4">
        <div class="d-flex gap-2 mb-4 d-print-none">
            <button type="button" class="btn btn-dark" onclick="window.print()">Print</button>
            @canroute('purchases.purchasesquotations.show')
            <a href="{{ route('purchases.purchasesquotations.show', $quotation) }}" class="btn btn-outline-secondary">Back</a>
            @endcanroute
        </div>

        @include('partials.company-header')

        <div class="d-flex justify-content-between align-items-start mb-4">
            <div>
                <h1 class="h3 mb-1">Request for quotation</h1>
                <div>{{ $quotation->quotation_number }}</div>
                <div class="text-muted">{{ $quotation->date->format('Y-m-d') }}</div>
            </div>
            <div class="text-end">
                <small class="text-muted">To</small>
                <div class="fw-semibold">{{ $offer->supplier->name }}</div>
                <div>{!! nl2br(e($offer->supplier->full_address)) !!}</div>
            </div>
        </div>

        <p>Please send us your best price and delivery time for the products below.</p>
        <ul class="list-unstyled">
            @if($quotation->response_deadline)<li><strong>Answer wanted by:</strong> {{ $quotation->response_deadline->format('Y-m-d') }}</li>@endif
            @if($quotation->expected_date)<li><strong>Delivery wanted by:</strong> {{ $quotation->expected_date->format('Y-m-d') }}</li>@endif
            <li><strong>Currency:</strong> {{ $quotation->currency }}</li>
        </ul>

        <table class="table table-bordered">
            <thead>
                <tr><th>Product</th><th class="text-end">Quantity</th><th>Unit</th><th style="width:130px;">Unit price</th><th style="width:100px;">VAT %</th><th style="width:140px;">Total</th></tr>
            </thead>
            <tbody>
                @foreach($quotation->lines as $line)
                    <tr>
                        <td>{{ $line->product->name ?? $line->description }}
                            @if($line->product && $line->description !== $line->product->name)<small class="text-muted d-block">{{ $line->description }}</small>@endif
                        </td>
                        <td class="text-end">{{ $qty($line->quantity) }}</td>
                        <td>{{ $line->unit }}</td>
                        <td></td><td></td><td></td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if($quotation->notes)
            <p>{!! nl2br(e($quotation->notes)) !!}</p>
        @endif
    </div>
</body>
</html>
