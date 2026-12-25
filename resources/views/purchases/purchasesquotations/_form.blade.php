@php
    $val = function ($field) use ($quotation) {
        $v = old($field, $quotation->$field);
        return $v instanceof \Carbon\CarbonInterface ? $v->format('Y-m-d') : $v;
    };
    $rows = array_values(old('items', $lines));
    $chosen = array_map('intval', old('suppliers', $supplierIds));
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

<div class="card shadow-sm mb-3">
    <div class="card-header fw-semibold">General information</div>
    <div class="card-body row g-3">
        <div class="col-md-4">
            <label class="form-label" for="purchase_request_id">Purchase request</label>
            @if($quotation->exists)
                <input type="text" class="form-control" value="{{ $quotation->purchaseRequest->pr_number ?? '—' }}" disabled>
            @else
                <select name="purchase_request_id" id="purchase_request_id" data-picker="purchase request" class="form-select">
                    <option value="">— none —</option>
                    @foreach($purchaseRequests as $pr)
                        <option value="{{ $pr->id }}" data-details="{{ json_encode($pr->pickerDetails()) }}" @selected($val('purchase_request_id') == $pr->id)>{{ $pr->pr_number }} — {{ \Illuminate\Support\Str::limit($pr->description, 40) }}</option>
                    @endforeach
                </select>
                <small class="text-muted">Choosing an approved request fills in its products.</small>
            @endif
        </div>
        <div class="col-md-4">
            <label class="form-label" for="date">Date *</label>
            <input type="date" name="date" id="date" class="form-control" value="{{ $val('date') }}" required>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="currency">Currency *</label>
            <select name="currency" id="currency" class="form-select" required>
                @foreach(\App\Support\Settings::currencies() as $currency)
                    <option value="{{ $currency }}" @selected($val('currency') === $currency)>{{ $currency }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="response_deadline">Answer wanted by</label>
            <input type="date" name="response_deadline" id="response_deadline" class="form-control" value="{{ $val('response_deadline') }}">
        </div>
        <div class="col-md-4">
            <label class="form-label" for="expected_date">Delivery wanted by</label>
            <input type="date" name="expected_date" id="expected_date" class="form-control" value="{{ $val('expected_date') }}">
        </div>
    </div>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-header d-flex justify-content-between align-items-center gap-2">
        <span class="fw-semibold">Suppliers to ask * <span class="badge bg-primary" id="supplierCount">0</span></span>
        <div class="input-group input-group-sm" id="supplierTools" style="max-width:260px;">
            <input type="search" id="supplierFilter" class="form-control" placeholder="Find a supplier..." aria-label="Find a supplier">
            @include('partials.quick-add', ['route' => 'masterdata.suppliers.create', 'title' => 'New supplier'])
        </div>
    </div>
    <div class="card-body">
        <div class="row g-2" id="supplierList" style="max-height:220px; overflow-y:auto;">
            @forelse($suppliers as $supplier)
                <div class="col-md-4 supplier-item">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="suppliers[]" value="{{ $supplier->id }}"
                            id="supplier{{ $supplier->id }}" @checked(in_array($supplier->id, $chosen, true))>
                        <label class="form-check-label" for="supplier{{ $supplier->id }}">{{ $supplier->name }}</label>
                    </div>
                </div>
            @empty
                <p class="text-muted mb-0" id="noSuppliers">No suppliers yet.</p>
            @endforelse
        </div>
    </div>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold">Products to quote</span>
        <button type="button" class="btn btn-sm btn-outline-primary" id="addLine"><i class="bi bi-plus-lg"></i> Add product</button>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-bordered align-middle mb-0" id="linesTable">
                <thead class="table-light">
                    <tr>
                        <th style="min-width:240px;">Product *</th>
                        <th style="min-width:200px;">Description *</th>
                        <th style="width:110px;">Unit</th>
                        <th style="width:140px;">Quantity *</th>
                        <th style="width:60px;"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $i => $row)
                        @include('purchases.purchasesquotations._line', ['i' => $i, 'row' => $row])
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

<template id="supplierTemplate">
    <div class="col-md-4 supplier-item">
        <div class="form-check">
            <input class="form-check-input" type="checkbox" name="suppliers[]" checked>
            <label class="form-check-label"></label>
        </div>
    </div>
</template>

<template id="lineTemplate">
    @include('purchases.purchasesquotations._line', ['i' => '__i__', 'row' => []])
</template>

<div class="card shadow-sm mb-3">
    <div class="card-body row g-3">
        <div class="col-md-6">
            <label class="form-label" for="notes">Message to the suppliers (printed)</label>
            <textarea name="notes" id="notes" class="form-control" rows="2" maxlength="2000">{{ $val('notes') }}</textarea>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="internal_notes">Internal notes</label>
            <textarea name="internal_notes" id="internal_notes" class="form-control" rows="2" maxlength="2000">{{ $val('internal_notes') }}</textarea>
        </div>
    </div>
</div>

<div class="d-flex gap-2 mb-5">
    <button type="submit" class="btn btn-secondary"><i class="bi bi-save"></i> Save as draft</button>
    @canroute('purchases.purchasesquotations.send')
    <button type="submit" name="send_now" value="1" class="btn btn-success"
        onclick="return confirm('Mark as sent? The products can no longer be changed.');">
        <i class="bi bi-send"></i> Save &amp; mark as sent
    </button>
    @endcanroute
    @canroute('purchases.purchasesquotations.index')
    <a href="{{ route('purchases.purchasesquotations.index') }}" class="btn btn-outline-secondary">Cancel</a>
    @endcanroute
</div>

@push('scripts')
    <script>
        (function () {
            const body = document.querySelector('#linesTable tbody');
            const template = document.getElementById('lineTemplate');
            const list = document.getElementById('supplierList');
            let next = {{ count($rows) }};

            const count = () => document.getElementById('supplierCount').textContent = list.querySelectorAll('input:checked').length;
            list.addEventListener('change', count);
            count();

            const filter = document.getElementById('supplierFilter');
            filter.addEventListener('input', () => {
                const term = filter.value.trim().toLowerCase();
                list.querySelectorAll('.supplier-item').forEach(item =>
                    item.classList.toggle('d-none', !item.textContent.toLowerCase().includes(term)));
            });

            // Supplier created with the "+" button: listed first, already ticked
            document.getElementById('supplierTools').addEventListener('quick-created', e => {
                const item = document.getElementById('supplierTemplate').content.cloneNode(true);
                const input = item.querySelector('input');
                const label = item.querySelector('label');
                input.value = e.detail.id;
                input.id = label.htmlFor = 'supplier' + e.detail.id;
                label.textContent = e.detail.label;
                document.getElementById('noSuppliers')?.remove();
                list.prepend(item);
                list.scrollTop = 0;
                filter.value = '';
                filter.dispatchEvent(new Event('input'));
                count();
            });

            document.getElementById('addLine').addEventListener('click', () =>
                body.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__i__', next++)));
            body.addEventListener('click', e => {
                if (e.target.closest('.remove-line') && body.rows.length > 1) e.target.closest('tr').remove();
            });
            body.addEventListener('change', e => {
                if (e.target.tagName !== 'SELECT' || !e.target.value) return;
                const description = e.target.closest('tr').querySelector('.description');
                if (!description.value) description.value = e.target.selectedOptions[0].text.trim();
            });

            document.getElementById('purchase_request_id')?.addEventListener('change', e => {
                if (e.target.value) window.location = @json(route('purchases.purchasesquotations.create')) + '?purchase_request_id=' + e.target.value;
            });
        })();
    </script>
@endpush
