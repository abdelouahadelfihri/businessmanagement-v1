@php
    $fields = [
        'Contact' => [
            'name' => ['Company name', 'col-12', 150],
            'city' => ['City', 'col-md-6', 100],
            'phone' => ['Phone', 'col-md-6', 30],
            'email' => ['Email', 'col-md-6', 255],
            'website' => ['Website', 'col-md-6', 255],
        ],
        'Legal and bank details' => [
            'ice' => ['ICE (15 digits)', 'col-md-4', 30],
            'tax_id' => ['IF', 'col-md-4', 30],
            'trade_register' => ['RC', 'col-md-4', 50],
            'bank_name' => ['Bank', 'col-md-4', 100],
            'rib' => ['RIB (24 digits)', 'col-md-8', 40],
        ],
    ];
    $logoUrl = \App\Support\Settings::logoUrl();
@endphp

<p class="text-muted">Shown at the top of your printed documents.</p>

@foreach($fields as $title => $group)
    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white fw-semibold">{{ $title }}</div>
        <div class="card-body row g-3">
            @foreach($group as $field => [$label, $width, $max])
                <div class="{{ $width }}">
                    <label for="{{ $field }}" class="form-label">{{ $label }} @if($field === 'name')<span class="text-danger">*</span>@endif</label>
                    <input type="{{ $field === 'email' ? 'email' : 'text' }}" name="{{ $field }}" id="{{ $field }}" maxlength="{{ $max }}"
                        value="{{ old($field, $settings["company.$field"]) }}" @required($field === 'name')
                        class="form-control @error($field) is-invalid @enderror">
                    @error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                @if($field === 'name')
                    <div class="col-12">
                        <label for="address" class="form-label">Address</label>
                        <textarea name="address" id="address" rows="2" maxlength="500"
                            class="form-control @error('address') is-invalid @enderror">{{ old('address', $settings['company.address']) }}</textarea>
                        @error('address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                @endif
            @endforeach
        </div>
    </div>
@endforeach

<div class="card shadow-sm mb-3">
    <div class="card-header bg-white fw-semibold">Logo</div>
    <div class="card-body">
        @if($logoUrl)
            <img src="{{ $logoUrl }}" alt="Current logo" class="d-block border rounded p-2 mb-2" style="max-height: 90px; max-width: 100%;">
            <div class="form-check mb-3">
                <input type="checkbox" name="remove_logo" id="remove_logo" value="1" class="form-check-input">
                <label for="remove_logo" class="form-check-label">Remove the logo</label>
            </div>
        @endif
        <label for="logo" class="form-label">{{ $logoUrl ? 'Replace the logo' : 'Upload a logo' }}</label>
        <input type="file" name="logo" id="logo" accept=".png,.jpg,.jpeg,.webp" class="form-control @error('logo') is-invalid @enderror">
        @error('logo')<div class="invalid-feedback">{{ $message }}</div>@enderror
        <div class="form-text">PNG, JPG or WebP, 2 MB at most.</div>
    </div>
</div>
