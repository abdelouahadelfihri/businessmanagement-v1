@php
    $val = function ($field) use ($transfer) {
        $v = old($field, $transfer->$field);
        return $v instanceof \Carbon\CarbonInterface ? $v->format('Y-m-d') : $v;
    };
    $rows = array_values(old('lines', $lines));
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
            <label class="form-label" for="from_warehouse_id">From warehouse *</label>
            <div class="input-group">
                <select name="from_warehouse_id" id="from_warehouse_id" data-picker="warehouse" class="form-select" required>
                    <option value="">Select a warehouse</option>
                    @foreach($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" data-details="{{ json_encode($warehouse->pickerDetails()) }}" @selected($val('from_warehouse_id') == $warehouse->id)>{{ $warehouse->name }}</option>
                    @endforeach
                </select>
                @include('partials.quick-add', ['route' => 'masterdata.warehouses.create', 'title' => 'New warehouse'])
            </div>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="to_warehouse_id">To warehouse *</label>
            <div class="input-group">
                <select name="to_warehouse_id" id="to_warehouse_id" data-picker="warehouse" class="form-select" required>
                    <option value="">Select a warehouse</option>
                    @foreach($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" data-details="{{ json_encode($warehouse->pickerDetails()) }}" @selected($val('to_warehouse_id') == $warehouse->id)>{{ $warehouse->name }}</option>
                    @endforeach
                </select>
                @include('partials.quick-add', ['route' => 'masterdata.warehouses.create', 'title' => 'New warehouse'])
            </div>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="transfer_date">Transfer date *</label>
            <input type="date" name="transfer_date" id="transfer_date" class="form-control" value="{{ $val('transfer_date') }}" required>
        </div>
        <div class="col-12">
            <label class="form-label" for="remarks">Remarks</label>
            <textarea name="remarks" id="remarks" class="form-control" rows="2" maxlength="2000">{{ $val('remarks') }}</textarea>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold">Products to move</span>
        <button type="button" class="btn btn-sm btn-outline-primary" id="addLine"><i class="bi bi-plus-lg"></i> Add product</button>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-bordered align-middle mb-0" id="linesTable">
                <thead class="table-light">
                    <tr>
                        <th style="min-width:240px;">Product *</th>
                        <th class="text-end" style="width:150px;">In stock</th>
                        <th style="width:160px;">Quantity *</th>
                        <th style="width:60px;"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $i => $row)
                        @include('masterdata.transfers._line', ['i' => $i, 'row' => $row])
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

<template id="lineTemplate">
    @include('masterdata.transfers._line', ['i' => '__i__', 'row' => []])
</template>

<div class="alert alert-info">
    <i class="bi bi-arrow-left-right"></i>
    Completing a transfer moves the stock from one warehouse to the other. A draft does not touch the stock.
</div>

<div class="d-flex gap-2 mb-5">
    <button type="submit" class="btn btn-secondary"><i class="bi bi-save"></i> Save as draft</button>
    @canroute('masterdata.transfers.complete')
    <button type="submit" name="complete_now" value="1" class="btn btn-success"
        onclick="return confirm('Complete this transfer now? The stock will be moved.');">
        <i class="bi bi-check2-circle"></i> Save &amp; complete
    </button>
    @endcanroute
    @canroute('masterdata.transfers.index')
    <a href="{{ route('masterdata.transfers.index') }}" class="btn btn-outline-secondary">Cancel</a>
    @endcanroute
</div>

@push('scripts')
    <script>
        (function () {
            const stock = @json($stock);
            const from = document.getElementById('from_warehouse_id');
            const body = document.querySelector('#linesTable tbody');
            const template = document.getElementById('lineTemplate');
            let next = {{ count($rows) }};

            function refresh() {
                body.querySelectorAll('tr').forEach(row => {
                    const product = row.querySelector('select').value;
                    const cell = row.querySelector('.in-stock');
                    const known = from.value && product;
                    const available = known ? Number((stock[from.value] || {})[product] || 0) : 0;
                    const wanted = parseFloat(row.querySelector('input[type=number]').value) || 0;
                    cell.textContent = known ? available : '—';
                    cell.classList.toggle('text-danger', Boolean(known) && wanted > available);
                });
            }

            document.getElementById('addLine').addEventListener('click', () => {
                body.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__i__', next++));
                refresh();
            });
            body.addEventListener('click', e => {
                if (e.target.closest('.remove-line') && body.rows.length > 1) e.target.closest('tr').remove();
            });
            body.addEventListener('input', refresh);
            from.addEventListener('change', refresh);
            refresh();
        })();
    </script>
@endpush
