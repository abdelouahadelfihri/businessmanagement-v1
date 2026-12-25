@php
    $val = function ($field, $default = null) use ($note) {
        $v = old($field, $note->$field ?? $default);
        return $v instanceof \Carbon\CarbonInterface ? $v->format('Y-m-d') : $v;
    };
    $rows = array_values(old('items', $lines));
    $currencyLocked = (bool) $note->purchase_return_id;
@endphp

@if($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

@unless($note->exists)
    <input type="hidden" name="supplier_id" value="{{ $note->supplier_id }}">
    <input type="hidden" name="purchase_return_id" value="{{ $note->purchase_return_id }}">
@endunless

<div class="card shadow-sm mb-3">
    <div class="card-header fw-semibold">General information</div>
    <div class="card-body row g-3">
        <div class="col-md-4">
            <small class="text-muted d-block">Supplier</small>
            {{ $note->supplier->name ?? '—' }}
        </div>
        <div class="col-md-4">
            <small class="text-muted d-block">Purchase return</small>
            @if($note->purchaseReturn)
                @canroute('purchases.purchasesreturns.show')
                <a href="{{ route('purchases.purchasesreturns.show', $note->purchaseReturn) }}">{{ $note->purchaseReturn->return_number }}</a>
                @else
                {{ $note->purchaseReturn->return_number }}
                @endcanroute
                (max. {{ number_format($note->purchaseReturn->total, 2) }})
            @else
                —
            @endif
        </div>
        <div class="col-md-4">
            <label class="form-label">Currency *</label>
            @if($currencyLocked)
                <input type="text" name="currency" class="form-control" value="{{ $note->currency }}" readonly>
            @else
                <select name="currency" class="form-select" required>
                    @foreach(\App\Support\Settings::currencies() as $currency)
                        <option value="{{ $currency }}" @selected($val('currency', \App\Support\Settings::defaultCurrency()) === $currency)>{{ $currency }}</option>
                    @endforeach
                </select>
            @endif
        </div>

        <div class="col-md-4">
            <label class="form-label">Credit note date *</label>
            <input type="date" name="date" class="form-control" value="{{ $val('date', now()->format('Y-m-d')) }}" required>
        </div>
        <div class="col-md-4">
            <label class="form-label">Supplier's credit note n°</label>
            <input type="text" name="supplier_credit_number" class="form-control" maxlength="100"
                value="{{ $val('supplier_credit_number') }}">
        </div>
        <div class="col-md-4">
            <label class="form-label">Deduct from invoice</label>
            <select name="purchase_invoice_id" id="purchase_invoice_id" data-picker="purchase invoice" class="form-select">
                <option value="">— none, keep as supplier credit —</option>
                @foreach($invoices as $invoice)
                    <option value="{{ $invoice->id }}" data-details="{{ json_encode($invoice->pickerDetails()) }}" @selected($val('purchase_invoice_id') == $invoice->id)>
                        {{ $invoice->invoice_number }} — due {{ number_format($invoice->balance_due, 2) }} {{ $invoice->currency }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="col-md-4">
            <label class="form-label">Reason *</label>
            <select name="reason_type" class="form-select" required>
                <option value="">Select a reason</option>
                @foreach(\App\Models\Purchases\PurchaseCreditNote::REASONS as $key => $label)
                    <option value="{{ $key }}" @selected($val('reason_type') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-8">
            <label class="form-label">Reason details</label>
            <input type="text" name="reason" class="form-control" maxlength="1000" value="{{ $val('reason') }}">
        </div>
    </div>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold">Credited lines</span>
        <button type="button" class="btn btn-sm btn-outline-primary" id="addLine"><i class="bi bi-plus-lg"></i> Add line</button>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-bordered align-middle mb-0" id="linesTable">
                <thead class="table-light">
                    <tr>
                        <th style="min-width:240px;">Product</th>
                        <th style="min-width:180px;">Description *</th>
                        <th style="min-width:80px;">Unit</th>
                        <th style="min-width:100px;">Qty *</th>
                        <th style="min-width:110px;">Unit price *</th>
                        <th style="min-width:90px;">Disc. %</th>
                        <th style="min-width:90px;">VAT %</th>
                        <th class="text-end" style="min-width:110px;">Line total</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $i => $row)
                        @include('purchases.purchasescreditnotes._line', ['i' => $i, 'row' => $row])
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

<template id="lineTemplate">
    @include('purchases.purchasescreditnotes._line', ['i' => '__i__', 'row' => []])
</template>

<div class="row g-3 mb-3">
    <div class="col-md-8">
        <div class="card shadow-sm h-100">
            <div class="card-body row g-3">
                <div class="col-12">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" class="form-control" rows="2" maxlength="2000">{{ $val('notes') }}</textarea>
                </div>
                <div class="col-12">
                    <label class="form-label">Internal notes</label>
                    <textarea name="internal_notes" class="form-control" rows="2" maxlength="2000">{{ $val('internal_notes') }}</textarea>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between mb-2"><span>Subtotal</span><strong id="subtotalText">0.00</strong></div>
                <div class="d-flex justify-content-between mb-2"><span>VAT</span><strong id="taxText">0.00</strong></div>
                <hr>
                <div class="d-flex justify-content-between fs-5"><span>Total credit</span><strong id="totalText">0.00</strong></div>
            </div>
        </div>
    </div>
</div>

<div class="alert alert-info">
    <i class="bi bi-info-circle"></i>
    Validating takes the credit off the selected invoice. Anything left over stays available for another
    invoice or a refund. A credit note never changes the stock.
</div>

<div class="d-flex gap-2 mb-5">
    <button type="submit" class="btn btn-secondary"><i class="bi bi-save"></i> Save as draft</button>
    @canroute('purchases.purchasescreditnotes.validate')
    <button type="submit" name="validate_now" value="1" class="btn btn-success"
        onclick="return confirm('Validate this credit note now?');">
        <i class="bi bi-check2-circle"></i> Save &amp; validate
    </button>
    @endcanroute
    @canroute('purchases.purchasescreditnotes.index')
    <a href="{{ route('purchases.purchasescreditnotes.index') }}" class="btn btn-outline-secondary">Cancel</a>
    @endcanroute
</div>

@push('scripts')
    <script>
        (function () {
            const body = document.querySelector('#linesTable tbody');
            const template = document.getElementById('lineTemplate'); // read for each new line: products created meanwhile are added to it
            let next = {{ count($rows) }};
            const round = n => Math.round((n + Number.EPSILON) * 100) / 100;

            function recalc() {
                let subtotal = 0, tax = 0;
                body.querySelectorAll('tr').forEach(row => {
                    const num = f => parseFloat(row.querySelector('[data-f="' + f + '"]').value) || 0;
                    const net = round(num('quantity') * num('unit_price') * (1 - num('discount_percent') / 100));
                    const vat = round(net * num('tax_rate') / 100);
                    row.querySelector('.line-total').textContent = (net + vat).toFixed(2);
                    subtotal += net;
                    tax += vat;
                });
                document.getElementById('subtotalText').textContent = subtotal.toFixed(2);
                document.getElementById('taxText').textContent = tax.toFixed(2);
                document.getElementById('totalText').textContent = (subtotal + tax).toFixed(2);
            }

            document.getElementById('addLine').addEventListener('click', () => {
                body.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__i__', next++));
                recalc();
            });

            body.addEventListener('click', e => {
                if (e.target.closest('.remove-line') && body.rows.length > 1) {
                    e.target.closest('tr').remove();
                    recalc();
                }
            });

            body.addEventListener('change', e => {
                if (e.target.dataset.f !== 'product_id' || !e.target.value) return;
                const description = e.target.closest('tr').querySelector('[data-f="description"]');
                if (!description.value) description.value = e.target.selectedOptions[0].text.trim();
            });

            body.addEventListener('input', recalc);
            recalc();
        })();
    </script>
@endpush
