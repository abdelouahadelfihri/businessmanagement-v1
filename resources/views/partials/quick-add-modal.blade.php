{{-- Popup used by partials.quick-add, plus the script for pages opened inside it (?quick=1). --}}
<div class="modal fade" id="quickAddModal" tabindex="-1" aria-labelledby="quickAddTitle" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-fullscreen-lg-down">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h2 class="modal-title fs-5" id="quickAddTitle"></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <iframe title="Create form" class="d-block w-100 h-100 border-0" style="min-height: 75vh;"></iframe>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        const modalEl = document.getElementById('quickAddModal');
        const frame = modalEl.querySelector('iframe');
        let select = null;
        let source = null;
        let typedName = ''; // name already typed in a searchable field (partials.picker)

        // null for lists that are not a <select>, e.g. checkboxes: those listen to "quick-created" on the button
        const selectOf = button => button.closest('.input-group')?.querySelector('select') ?? null;
        const path = button => new URL(button.dataset.quickAdd).pathname;

        // Buttons of every select offering the same kind of record, including the ones in <template> rows
        function sameButtons() {
            const roots = [document, ...[...document.querySelectorAll('template')].map(t => t.content)];
            return roots.flatMap(root => [...root.querySelectorAll('[data-quick-add]')])
                .filter(button => selectOf(button) && path(button) === path(source));
        }

        const valueFor = (button, id) => (button.dataset.quickPrefix || '') + id;

        function addOption(button, record) {
            const option = new Option(record.label, valueFor(button, record.id));
            Object.assign(option.dataset, record.data);

            let parent = selectOf(button);
            const label = button.dataset.quickGroup;
            if (label) {
                let group = [...parent.querySelectorAll('optgroup')].find(g => g.label === label);
                if (!group) {
                    group = document.createElement('optgroup');
                    group.label = label;
                    parent.append(group);
                }
                parent = group;
            }
            parent.append(option);
        }

        document.addEventListener('click', function (e) {
            const button = e.target.closest('[data-quick-add]');
            if (!button) return;
            source = button;
            select = selectOf(button);
            document.getElementById('quickAddTitle').textContent = button.dataset.quickTitle;
            typedName = button.dataset.quickName || '';
            delete button.dataset.quickName;
            // replace() keeps the popup out of the browser's Back history
            frame.contentWindow.location.replace(button.dataset.quickAdd);
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        });

        frame.addEventListener('load', function () {
            const input = typedName && frame.contentDocument.querySelector('.content form [name=name]');
            if (!input) return;
            if (!input.value) {
                input.value = typedName;
                input.dispatchEvent(new Event('input', { bubbles: true }));
            }
            typedName = '';
        });

        modalEl.addEventListener('hidden.bs.modal', function () {
            frame.contentWindow.location.replace('about:blank');
            if (select) (select.picker?.input ?? select).focus();
            select = null;
        });

        window.addEventListener('message', function (e) {
            if (e.origin !== location.origin || e.source !== frame.contentWindow || !e.data) return;

            if (e.data.type === 'quick-created' && source) {
                sameButtons().forEach(button => addOption(button, e.data));
                if (!select) source.dispatchEvent(new CustomEvent('quick-created', { bubbles: true, detail: e.data }));
            }
            if (e.data.type === 'quick-created' && select) {
                select.value = valueFor(source, e.data.id);
                select.classList.remove('is-invalid');
                // for forms that build their rows from a list in JavaScript
                select.dispatchEvent(new CustomEvent('quick-created', { bubbles: true, detail: e.data }));
                select.dispatchEvent(new Event('input', { bubbles: true }));
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
            if (['quick-created', 'quick-cancelled'].includes(e.data.type)) {
                bootstrap.Modal.getOrCreateInstance(modalEl).hide();
            }
        });

        @if(request()->boolean('quick'))
            // This page is itself inside a popup: tell the server when saving, and close on cancel
            if (window.parent !== window) {
                document.querySelectorAll('.content form').forEach(function (form) {
                    form.insertAdjacentHTML('beforeend', '<input type="hidden" name="quick" value="1">');
                });
                document.querySelectorAll('[data-quick-cancel]').forEach(function (link) {
                    link.addEventListener('click', function (e) {
                        e.preventDefault();
                        window.parent.postMessage({ type: 'quick-cancelled' }, location.origin);
                    });
                });
            }
        @endif
    })();
</script>
