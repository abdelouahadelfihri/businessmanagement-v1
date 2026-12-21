@php
    use App\Models\MasterData\Supplier;
    use App\Support\Settings;

    $model = $supplier;
    $field = 'masterdata.partners._field';
    $currencies = array_combine(Settings::currencies(), Settings::currencies());
    $ratings = ['' => 'Not rated'];
    for ($i = 5; $i >= 1; $i--) {
        $ratings[$i] = str_repeat('★', $i) . str_repeat('☆', 5 - $i);
    }
@endphp

@include('masterdata.partners._errors')

<div class="card shadow-sm mb-3">
    <div class="card-header fw-semibold"><i class="bi bi-truck"></i> General information</div>
    <div class="card-body row g-3">
        @include($field, ['name' => 'name', 'label' => 'Name / company name', 'col' => 'col-lg-5', 'required' => true, 'placeholder' => 'e.g. Maghreb Steel SA', 'attributes' => 'maxlength="255"' . ($supplier->exists ? '' : ' autofocus')])
        @include($field, ['name' => 'type', 'label' => 'Type', 'type' => 'select', 'col' => 'col-sm-4 col-lg-3', 'required' => true, 'options' => Supplier::TYPES, 'default' => 'company'])
        @include($field, ['name' => 'rating', 'label' => 'Rating', 'type' => 'select', 'col' => 'col-sm-4 col-lg-2', 'options' => $ratings])
        @include($field, ['name' => 'code', 'label' => 'Code', 'col' => 'col-sm-4 col-lg-2', 'placeholder' => 'Automatic', 'attributes' => 'maxlength="20"'])
        @include('masterdata.partners._active_switch', ['label' => 'Active supplier'])
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header fw-semibold"><i class="bi bi-telephone"></i> Contact details</div>
            <div class="card-body row g-3 align-content-start">@include('masterdata.partners._contact_fields')</div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header fw-semibold"><i class="bi bi-geo-alt"></i> Address</div>
            <div class="card-body row g-3 align-content-start">
                @include($field, ['name' => 'address', 'label' => 'Address', 'type' => 'textarea', 'col' => 'col-12', 'placeholder' => 'Street, number, industrial zone'])
                @include('masterdata.partners._city_fields')
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header fw-semibold"><i class="bi bi-building-check"></i> Legal identifiers</div>
            <div class="card-body row g-3 align-content-start">@include('masterdata.partners._legal_fields')</div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header fw-semibold"><i class="bi bi-bank"></i> Bank details</div>
            <div class="card-body row g-3 align-content-start">
                @include($field, ['name' => 'rib', 'label' => 'RIB', 'col' => 'col-12', 'digits' => 24, 'placeholder' => '24 digits', 'help' => 'Spaces are removed automatically.'])
                @include($field, ['name' => 'bank_name', 'label' => 'Bank', 'col' => 'col-sm-6', 'placeholder' => 'e.g. Attijariwafa bank', 'attributes' => 'maxlength="100"'])
                @include($field, ['name' => 'swift', 'label' => 'SWIFT / BIC', 'col' => 'col-sm-6', 'placeholder' => '8 or 11 characters', 'attributes' => 'maxlength="20" style="text-transform: uppercase;"'])
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-header fw-semibold"><i class="bi bi-briefcase"></i> Purchasing terms</div>
    <div class="card-body row g-3">
        @include($field, ['name' => 'payment_terms_days', 'label' => 'Payment terms', 'type' => 'number', 'col' => 'col-sm-6 col-lg-4', 'required' => true, 'suffix' => 'days', 'default' => Settings::get('purchases.payment_days'), 'attributes' => 'min="0" max="365" step="1"'])
        @include($field, ['name' => 'payment_method', 'label' => 'Payment method', 'type' => 'select', 'col' => 'col-sm-6 col-lg-4', 'required' => true, 'options' => Supplier::PAYMENT_METHODS, 'default' => 'bank_transfer'])
        @include($field, ['name' => 'currency', 'label' => 'Currency', 'type' => 'select', 'col' => 'col-sm-6 col-lg-4', 'required' => true, 'options' => $currencies, 'default' => Settings::defaultCurrency()])
        @include($field, ['name' => 'lead_time_days', 'label' => 'Delivery lead time', 'type' => 'number', 'col' => 'col-sm-6 col-lg-4', 'suffix' => 'days', 'attributes' => 'min="0" max="365" step="1"'])
        @include($field, ['name' => 'minimum_order', 'label' => 'Minimum order amount', 'type' => 'number', 'col' => 'col-sm-6 col-lg-4', 'default' => 0, 'attributes' => 'min="0" step="0.01"'])
        @include($field, ['name' => 'discount_percent', 'label' => 'Discount granted', 'type' => 'number', 'col' => 'col-sm-6 col-lg-4', 'suffix' => '%', 'default' => 0, 'attributes' => 'min="0" max="100" step="0.01"'])
    </div>
</div>

{{-- Contacts (add / edit / remove, saved with the form) --}}
@include('crm.contacts._editor', ['owner' => $supplier])

<div class="card shadow-sm mb-3">
    <div class="card-body row">
        @include($field, ['name' => 'notes', 'label' => 'Internal notes', 'type' => 'textarea', 'rows' => 3, 'col' => 'col-12'])
    </div>
</div>

@include('masterdata.partners._save_bar', [
    'cancel' => $supplier->exists ? route('masterdata.suppliers.show', $supplier) : route('masterdata.suppliers.index'),
    'label' => $supplier->exists ? 'Update supplier' : 'Save supplier',
])
