@php
    $groups = [
        'Sales' => [
            'invoice_due_days' => ['Invoice due after (days)', 'sales.invoice_due_days', 'Also the payment terms of new customers.'],
            'quotation_validity_days' => ['Quotation valid for (days)', 'sales.quotation_validity_days', null],
            'delivery_days' => ['Order delivered after (days)', 'sales.delivery_days', null],
            'sales_notes' => ['Default notes', 'sales.notes', 'Added to new quotations, orders and invoices.'],
            'sales_terms' => ['Default terms & conditions', 'sales.terms', 'Added to new quotations and orders.'],
        ],
        'Purchases' => [
            'payment_days' => ['Supplier payment terms (days)', 'purchases.payment_days', 'Used for new suppliers.'],
            'purchase_notes' => ['Default notes', 'purchases.notes', 'Added to new purchase orders.'],
            'purchase_terms' => ['Default terms & conditions', 'purchases.terms', 'Added to new purchase orders.'],
        ],
    ];
@endphp

<p class="text-muted">These values fill in new documents, where you can still change them. Existing documents stay as they are.</p>

@foreach($groups as $title => $fields)
    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white fw-semibold">{{ $title }}</div>
        <div class="card-body row g-3">
            @foreach($fields as $field => [$label, $key, $help])
                @php $isDays = str_ends_with($field, '_days'); @endphp
                <div class="{{ $isDays ? 'col-md-4' : 'col-12' }}">
                    <label for="{{ $field }}" class="form-label">{{ $label }}</label>
                    @if($isDays)
                        <input type="number" min="0" max="365" step="1" required name="{{ $field }}" id="{{ $field }}"
                            value="{{ old($field, $settings[$key]) }}" class="form-control @error($field) is-invalid @enderror">
                    @else
                        <textarea name="{{ $field }}" id="{{ $field }}" rows="3" maxlength="{{ str_ends_with($field, 'terms') ? 5000 : 2000 }}"
                            class="form-control @error($field) is-invalid @enderror">{{ old($field, $settings[$key]) }}</textarea>
                    @endif
                    @error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror
                    @if($help)<div class="form-text">{{ $help }}</div>@endif
                </div>
            @endforeach
        </div>
    </div>
@endforeach
