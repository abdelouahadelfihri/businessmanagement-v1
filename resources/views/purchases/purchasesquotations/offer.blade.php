@extends('layouts.app')

@section('content')
    @php
        $prices = $offer->lines->keyBy('purchase_quotation_line_id');
        $qty = fn($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.') ?: '0';
        $day = fn($field, $default = null) => old($field, optional($offer->$field)->format('Y-m-d') ?? $default);
    @endphp

    <div class="container mt-4">
        <h1 class="mb-1">Prices from {{ $offer->supplier->name }}</h1>
        <p class="text-muted mb-4">{{ $quotation->quotation_number }}, in {{ $quotation->currency }}</p>

        @if($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="POST" action="{{ route('purchases.purchasesquotations.offer', [$quotation, $offer]) }}">
            @csrf
            @method('PUT')

            <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" role="switch" name="declined" value="1" id="declined"
                    @checked(old('declined', $offer->status === 'declined'))>
                <label class="form-check-label" for="declined">This supplier declined to quote</label>
            </div>

            <div id="offerFields">
                <div class="card shadow-sm mb-3">
                    <div class="card-header fw-semibold">Prices</div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-bordered align-middle mb-0" id="pricesTable">
                                <thead class="table-light">
                                    <tr>
                                        <th>Product</th>
                                        <th class="text-end">Quantity</th>
                                        <th style="width:150px;">Unit price</th>
                                        <th style="width:110px;">Disc. %</th>
                                        <th style="width:110px;">VAT %</th>
                                        <th class="text-end" style="width:130px;">Total excl. VAT</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($quotation->lines as $line)
                                        @php $price = $prices->get($line->id); $key = "prices.{$line->id}"; @endphp
                                        <tr data-quantity="{{ (float) $line->quantity }}">
                                            <td>{{ $line->product->name ?? '—' }}
                                                @if($line->description !== ($line->product->name ?? null))<small class="text-muted d-block">{{ $line->description }}</small>@endif
                                            </td>
                                            <td class="text-end">{{ $qty($line->quantity) }} {{ $line->unit }}</td>
                                            <td><input type="number" step="0.01" min="0" name="prices[{{ $line->id }}][unit_price]" data-f="price" aria-label="Unit price"
                                                    class="form-control form-control-sm" placeholder="Not quoted" value="{{ old("$key.unit_price", $price?->unit_price) }}"></td>
                                            <td><input type="number" step="0.01" min="0" max="100" name="prices[{{ $line->id }}][discount_percent]" data-f="discount" aria-label="Discount"
                                                    class="form-control form-control-sm" value="{{ old("$key.discount_percent", $price ? (float) $price->discount_percent : 0) }}"></td>
                                            <td><input type="number" step="0.01" min="0" max="100" name="prices[{{ $line->id }}][tax_rate]" data-f="tax" aria-label="VAT"
                                                    class="form-control form-control-sm" value="{{ old("$key.tax_rate", $price ? (float) $price->tax_rate : \App\Support\Settings::defaultTaxRate()) }}"></td>
                                            <td class="text-end line-total">—</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot class="table-light">
                                    <tr><th colspan="5" class="text-end">Total incl. VAT and shipping</th><th class="text-end" id="totalText">0.00</th></tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                    <div class="card-footer"><small class="text-muted">Leave the price empty for a product this supplier did not quote.</small></div>
                </div>
            </div>

            <div class="card shadow-sm mb-3">
                <div class="card-header fw-semibold">Conditions</div>
                <div class="card-body row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="reference">Supplier's quotation n°</label>
                        <input type="text" name="reference" id="reference" maxlength="100" class="form-control" value="{{ old('reference', $offer->reference) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="received_date">Received on</label>
                        <input type="date" name="received_date" id="received_date" class="form-control" value="{{ $day('received_date', now()->format('Y-m-d')) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="valid_until">Valid until</label>
                        <input type="date" name="valid_until" id="valid_until" class="form-control" value="{{ $day('valid_until') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="delivery_days">Delivery time (days)</label>
                        <input type="number" min="0" max="3650" name="delivery_days" id="delivery_days" class="form-control" value="{{ old('delivery_days', $offer->delivery_days) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="payment_terms">Payment terms</label>
                        <input type="text" name="payment_terms" id="payment_terms" maxlength="150" class="form-control" value="{{ old('payment_terms', $offer->payment_terms) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="shipping_cost">Shipping cost</label>
                        <input type="number" step="0.01" min="0" name="shipping_cost" id="shipping_cost" class="form-control" value="{{ old('shipping_cost', (float) $offer->shipping_cost) }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="notes">Notes</label>
                        <textarea name="notes" id="notes" rows="2" maxlength="2000" class="form-control">{{ old('notes', $offer->notes) }}</textarea>
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2 mb-5">
                <button type="submit" class="btn btn-success"><i class="bi bi-save"></i> Save</button>
                @canroute('purchases.purchasesquotations.show')
                <a href="{{ route('purchases.purchasesquotations.show', $quotation) }}" class="btn btn-outline-secondary">Cancel</a>
                @endcanroute
            </div>
        </form>
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
@endpush

@push('scripts')
    <script>
        (function () {
            const declined = document.getElementById('declined');
            const shipping = document.getElementById('shipping_cost');
            const round = n => Math.round((n + Number.EPSILON) * 100) / 100;

            function refresh() {
                document.getElementById('offerFields').classList.toggle('d-none', declined.checked);
                let sum = 0;
                document.querySelectorAll('#pricesTable tbody tr').forEach(row => {
                    const value = f => row.querySelector('[data-f="' + f + '"]').value;
                    const num = f => parseFloat(value(f)) || 0;
                    const quoted = value('price') !== '';
                    const net = round(Number(row.dataset.quantity) * num('price') * (1 - num('discount') / 100));
                    row.querySelector('.line-total').textContent = quoted ? net.toFixed(2) : '—';
                    if (quoted) sum += net + round(net * num('tax') / 100);
                });
                document.getElementById('totalText').textContent = (sum + (parseFloat(shipping.value) || 0)).toFixed(2);
            }

            document.querySelector('#pricesTable').addEventListener('input', refresh);
            shipping.addEventListener('input', refresh);
            declined.addEventListener('change', refresh);
            refresh();
        })();
    </script>
@endpush
