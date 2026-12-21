<div class="col-12">
    <div class="form-check form-switch">
        <input type="hidden" name="is_active" value="0">
        <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1"
            @checked(old('is_active', $model->is_active ?? true))>
        <label class="form-check-label" for="is_active">{{ $label }}</label>
    </div>
</div>
