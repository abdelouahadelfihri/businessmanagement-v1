<div class="input-group mb-2">
    <label class="input-group-text gap-2">
        <input type="radio" name="{{ $list['default'] }}" value="{{ $i }}" class="form-check-input mt-0" required
            @checked($chosen !== null && $chosen !== false && (string) $chosen === (string) $i)> Default
    </label>
    <input {!! $list['attributes'] !!} name="{{ $name }}[{{ $i }}]" value="{{ $value }}" aria-label="{{ $list['label'] }}" required
        class="form-control @error("$name.$i") is-invalid @enderror">
    <button type="button" class="btn btn-outline-danger" data-remove aria-label="Remove"><i class="bi bi-trash"></i></button>
</div>
