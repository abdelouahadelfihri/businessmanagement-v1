{{-- Always visible while scrolling the form. Expects $cancel and $label. --}}
<div class="partner-save-bar d-flex justify-content-end align-items-center gap-2 bg-white border rounded shadow-sm p-3 mb-3">
    <span class="text-muted small me-auto" id="unsavedNote" hidden><i class="bi bi-circle-fill text-warning"></i> Unsaved changes</span>
    <a href="{{ $cancel }}" class="btn btn-outline-secondary" data-quick-cancel>Cancel</a>
    <button type="submit" class="btn btn-primary"><i class="bi bi-save"></i> {{ $label }}</button>
</div>

@push('styles')
    <style>.partner-save-bar { position: sticky; bottom: -20px; z-index: 5; }</style>
@endpush

@push('scripts')
    <script>
        (function () {
            // ICE / RIB: keep only the digits and show how many are typed
            document.querySelectorAll('[data-digits]').forEach(function (input) {
                const wanted = Number(input.dataset.digits);
                const counter = input.parentElement.querySelector('[data-counter]');
                const update = function () {
                    const digits = input.value.replace(/\D/g, '');
                    if (digits !== input.value) input.value = digits;
                    counter.textContent = digits.length + '/' + wanted;
                    counter.classList.toggle('text-success', digits.length === wanted);
                    counter.classList.toggle('text-danger', digits.length > wanted);
                    input.setCustomValidity(digits && digits.length !== wanted ? 'Enter exactly ' + wanted + ' digits, or leave it empty.' : '');
                };
                input.addEventListener('input', update);
                update();
            });

            const form = document.querySelector('.partner-save-bar').closest('form');
            form.addEventListener('input', () => document.getElementById('unsavedNote').hidden = false);
            form.querySelector('.is-invalid')?.scrollIntoView({ block: 'center' });
        })();
    </script>
@endpush
