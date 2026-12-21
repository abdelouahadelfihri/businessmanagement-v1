@php
    use App\Models\MasterData\Customer;
    use App\Support\Settings;

    $model = $customer;
    $field = 'masterdata.partners._field';
    $currencies = array_combine(Settings::currencies(), Settings::currencies());
@endphp

@include('masterdata.partners._errors')

<div class="card shadow-sm mb-3">
    <div class="card-header fw-semibold"><i class="bi bi-person-vcard"></i> General information</div>
    <div class="card-body row g-3">
        @include($field, ['name' => 'name', 'label' => 'Name / company name', 'col' => 'col-md-6', 'required' => true, 'placeholder' => 'e.g. Atlas Distribution SARL', 'attributes' => 'maxlength="255"' . ($customer->exists ? '' : ' autofocus')])
        @include($field, ['name' => 'type', 'label' => 'Type', 'type' => 'select', 'col' => 'col-md-3', 'required' => true, 'options' => Customer::TYPES, 'default' => 'company'])
        @include($field, ['name' => 'code', 'label' => 'Code', 'col' => 'col-md-3', 'placeholder' => 'Automatic', 'attributes' => 'maxlength="20"'])
        @include('masterdata.partners._active_switch', ['label' => 'Active customer'])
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
            <div class="card-header fw-semibold"><i class="bi bi-bank"></i> Legal identifiers</div>
            <div class="card-body row g-3 align-content-start">@include('masterdata.partners._legal_fields')</div>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-header fw-semibold"><i class="bi bi-geo-alt"></i> Addresses</div>
    <div class="card-body row g-3">
        @include($field, ['name' => 'address', 'label' => 'Billing address', 'type' => 'textarea', 'col' => 'col-md-6', 'placeholder' => 'Street, number, district'])
        @include($field, ['name' => 'shipping_address', 'label' => 'Shipping address', 'type' => 'textarea', 'col' => 'col-md-6', 'placeholder' => 'Leave empty if it is the billing address'])
        @include('masterdata.partners._city_fields')
    </div>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-header fw-semibold"><i class="bi bi-briefcase"></i> Commercial terms</div>
    <div class="card-body row g-3">
        @include($field, ['name' => 'payment_terms_days', 'label' => 'Payment terms', 'type' => 'number', 'col' => 'col-sm-6 col-lg-3', 'required' => true, 'suffix' => 'days', 'default' => Settings::get('sales.invoice_due_days'), 'attributes' => 'min="0" max="365" step="1"'])
        @include($field, ['name' => 'currency', 'label' => 'Currency', 'type' => 'select', 'col' => 'col-sm-6 col-lg-3', 'required' => true, 'options' => $currencies, 'default' => Settings::defaultCurrency()])
        @include($field, ['name' => 'credit_limit', 'label' => 'Credit limit', 'type' => 'number', 'col' => 'col-sm-6 col-lg-3', 'default' => 0, 'help' => '0 = no limit', 'attributes' => 'min="0" step="0.01"'])
        @include($field, ['name' => 'discount_percent', 'label' => 'Default discount', 'type' => 'number', 'col' => 'col-sm-6 col-lg-3', 'suffix' => '%', 'default' => 0, 'attributes' => 'min="0" max="100" step="0.01"'])
    </div>
</div>

{{-- Contacts (add / edit / remove, saved with the form) --}}
@include('crm.contacts._editor', ['owner' => $customer])

<div class="card shadow-sm mb-3">
    <div class="card-body row">
        @include($field, ['name' => 'notes', 'label' => 'Internal notes', 'type' => 'textarea', 'rows' => 3, 'col' => 'col-12'])
    </div>
</div>

@include('masterdata.partners._save_bar', [
    'cancel' => $customer->exists ? route('masterdata.customers.show', $customer) : route('masterdata.customers.index'),
    'label' => $customer->exists ? 'Update customer' : 'Save customer',
])
