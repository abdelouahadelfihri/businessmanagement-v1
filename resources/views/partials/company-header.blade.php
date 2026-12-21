{{-- Letterhead at the top of printed documents; nothing until the company profile is filled in --}}
@php
    $company = fn($key) => \App\Support\Settings::get("company.$key");
    $logoUrl = \App\Support\Settings::logoUrl();
@endphp
@if($company('name'))
    <div class="d-flex justify-content-between align-items-start gap-4 border-bottom pb-3 mb-4">
        <div>
            @if($logoUrl)<img src="{{ $logoUrl }}" alt="" class="mb-2 d-block" style="max-height: 70px; max-width: 220px;">@endif
            <div class="fw-bold fs-5">{{ $company('name') }}</div>
            @if($company('address'))<div>{!! nl2br(e($company('address'))) !!}</div>@endif
            @if($company('city'))<div>{{ $company('city') }}</div>@endif
        </div>
        <div class="text-end small">
            @foreach(['phone' => 'Tel', 'email' => 'Email', 'website' => 'Web', 'ice' => 'ICE', 'tax_id' => 'IF', 'trade_register' => 'RC', 'bank_name' => 'Bank', 'rib' => 'RIB'] as $key => $label)
                @if($company($key))<div><span class="text-muted">{{ $label }}:</span> {{ $company($key) }}</div>@endif
            @endforeach
        </div>
    </div>
@endif
