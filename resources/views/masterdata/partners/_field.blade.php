{{--
    One labelled field with its error message. Expects $model, $name, $label, $col.
    Optional: $type (text, select, textarea...), $options, $default, $required, $placeholder, $help, $suffix,
    $digits (live digit counter), $attributes (trusted HTML written in the view, never user input).
--}}
@php
    $type ??= 'text';
    $required ??= false;
    $current = old($name, $model->$name ?? $default ?? null);
    $class = ($type === 'select' ? 'form-select' : 'form-control') . ($errors->has($name) ? ' is-invalid' : '');
@endphp
<div class="{{ $col }}">
    <label class="form-label" for="{{ $name }}">{{ $label }}@if($required) <span class="text-danger">*</span>@endif</label>
    @if($type === 'select')
        <select name="{{ $name }}" id="{{ $name }}" class="{{ $class }}" @required($required)>
            @foreach($options as $key => $text)
                <option value="{{ $key }}" @selected((string) $current === (string) $key)>{{ $text }}</option>
            @endforeach
        </select>
    @elseif($type === 'textarea')
        <textarea name="{{ $name }}" id="{{ $name }}" rows="{{ $rows ?? 2 }}" class="{{ $class }}" placeholder="{{ $placeholder ?? '' }}">{{ $current }}</textarea>
    @else
        <div class="input-group has-validation">
            <input type="{{ $type }}" name="{{ $name }}" id="{{ $name }}" class="{{ $class }}" value="{{ $current }}"
                placeholder="{{ $placeholder ?? '' }}" @required($required) {!! $attributes ?? '' !!}
                @isset($digits) inputmode="numeric" data-digits="{{ $digits }}" @endisset>
            @isset($digits)<span class="input-group-text small text-muted" data-counter aria-hidden="true"></span>@endisset
            @isset($suffix)<span class="input-group-text">{{ $suffix }}</span>@endisset
            @error($name)<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    @endif
    @if(in_array($type, ['select', 'textarea']))
        @error($name)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
    @endif
    @isset($help)<div class="form-text">{{ $help }}</div>@endisset
</div>
