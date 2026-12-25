{{--
    Searchable field for choosing a related record. Add data-picker="supplier" (what is being chosen) to a
    <select>: it becomes a text field that filters the list, with "See all" (popup table) below it and, when
    partials.quick-add (or quick-add-menu) follows the select in its .input-group, choices to create a record.
    With <optgroup>s, the list shows the group names and the popup has a "Type" column.

    The <select> stays in the page, hidden: it is what gets submitted, and it still fires "change".
    Optional on each <option>: data-details = JSON object of extra columns, e.g. {"Phone": "...", "City": "..."}.
    They are shown in the popup and searched too.
--}}
<style>
    .picker-menu { position: fixed; z-index: 1080; display: flex; flex-direction: column; background: var(--bs-body-bg);
        border: 1px solid var(--bs-border-color); border-radius: .375rem; box-shadow: 0 .5rem 1rem rgba(0, 0, 0, .15); }
    .picker-menu[hidden] { display: none; }
    .picker-options { overflow-y: auto; }
    .picker-item { padding: .4rem .75rem; cursor: pointer; overflow-wrap: anywhere; }
    .picker-item.active { background: var(--bs-primary); color: #fff; }
    .picker-item[aria-selected=true] { font-weight: 600; }
    .picker-group { padding: .4rem .75rem .1rem; font-size: .8em; font-weight: 600; color: var(--bs-secondary-color); }
    .picker-action { color: var(--bs-primary); }
    #pickerModal tbody tr { cursor: pointer; }
    #pickerModal :is(th, td):first-child { padding-left: 1rem; }
</style>

<div class="modal fade" id="pickerModal" tabindex="-1" aria-labelledby="pickerTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-md-down">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h2 class="modal-title fs-5" id="pickerTitle"></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="p-3 border-bottom d-flex flex-wrap gap-2">
                <input type="search" class="form-control w-auto flex-grow-1" id="pickerSearch" placeholder="Search..." aria-label="Search" autocomplete="off">
                <div class="d-flex flex-wrap gap-2" id="pickerNew"></div>
            </div>
            <div class="modal-body p-0">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light sticky-top"><tr></tr></thead>
                    <tbody></tbody>
                </table>
                <p class="text-muted text-center my-4" id="pickerEmpty">Nothing found.</p>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        const MAX_ITEMS = 100; // in the short list; the popup shows everything
        const modalEl = document.getElementById('pickerModal');
        const search = document.getElementById('pickerSearch');
        const newButtons = document.getElementById('pickerNew');

        // One menu shared by every field. It sits in <body> so that tables and cards cannot cut it off.
        const menu = document.createElement('div');
        menu.className = 'picker-menu';
        menu.hidden = true;
        menu.innerHTML = '<div role="listbox" id="pickerList"><div class="picker-options" role="presentation"></div>'
            + '<div class="border-top" role="presentation"></div></div>';
        document.body.append(menu);
        const [list, actions] = menu.firstElementChild.children; // the actions stay visible while the list scrolls

        let current = null;    // { select, input, addButtons } of the open menu or popup
        let active = -1;       // highlighted item
        let typed = false;     // false until the user types: the whole list is shown

        const plain = text => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
        const details = option => JSON.parse(option.dataset.details || '{}');
        const groupOf = option => option.parentElement.label ?? ''; // <optgroup label>
        const items = () => [...list.children, ...actions.children].filter(item => item.run);
        const name = picker => picker.select.dataset.picker;

        /** Options containing every typed word, in the name or in the details. */
        function matches(select, term) {
            const words = plain(term).split(/\s+/).filter(Boolean);
            return [...select.options].filter(option => {
                if (!option.value || option.hidden || option.disabled) return false;
                const text = plain([option.text, groupOf(option), ...Object.values(details(option))].join(' '));
                return words.every(word => text.includes(word));
            });
        }

        function sync({ select, input }) {
            input.value = select.value ? select.selectedOptions[0].text : '';
            input.disabled = select.disabled;
        }

        function choose(picker, value) {
            const changed = picker.select.value !== value;
            picker.select.value = value;
            sync(picker);
            if (changed) {
                picker.select.dispatchEvent(new Event('input', { bubbles: true }));
                picker.select.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        /* ---------- Short list under the field ---------- */

        function addItem(parent, label, run, classes = '') {
            const item = document.createElement('div');
            item.className = 'picker-item ' + classes;
            item.id = 'pickerItem' + items().length;
            item.setAttribute('role', 'option');
            item.textContent = label;
            item.run = run;
            parent.append(item);
            return item;
        }

        function render() {
            const picker = current;
            const { select, input, addButtons } = picker;
            const term = typed ? input.value.trim() : '';
            const found = matches(select, term);
            list.replaceChildren();
            actions.replaceChildren();

            const none = [...select.options].find(option => !option.value);
            if (!term && none && !input.required) addItem(list, none.text, () => choose(picker, ''), 'text-muted');

            // Every group gets its share of the short list
            const groups = [...new Set(found.map(groupOf))];
            const limit = Math.ceil(MAX_ITEMS / (groups.length || 1));
            const shown = groups.flatMap(group => found.filter(option => groupOf(option) === group).slice(0, limit));

            shown.forEach((option, i) => {
                const group = groupOf(option);
                if (group && (i === 0 || group !== groupOf(shown[i - 1]))) {
                    const title = document.createElement('div');
                    title.className = 'picker-group';
                    title.textContent = group;
                    list.append(title);
                }
                const item = addItem(list, option.text, () => choose(picker, option.value));
                item.setAttribute('aria-selected', option.selected);
            });
            if (!found.length) {
                const empty = document.createElement('div');
                empty.className = 'px-3 py-2 text-muted';
                empty.textContent = term ? 'Nothing found.' : 'The list is empty.';
                list.append(empty);
            }

            const seeAll = addItem(actions, found.length > shown.length ? `See all (${found.length})…` : 'See all…', () => openModal(picker, term), 'picker-action');
            const exact = found.some(option => plain(option.text) === plain(term));
            const [create] = addButtons.map(button =>
                addItem(actions, '+ ' + button.dataset.quickTitle + (term && !exact ? ` “${term}”` : ''),
                    () => createNew(button, exact ? '' : term), 'picker-action'));

            place(); // sets the height first, so the highlighted item can be scrolled to

            const all = items();
            const selected = all.findIndex(item => item.getAttribute('aria-selected') === 'true');
            if (term) highlight(found.length ? 0 : all.indexOf(create ?? seeAll));
            else highlight(selected);
        }

        function highlight(index) {
            const all = items();
            active = index;
            all.forEach((item, i) => item.classList.toggle('active', i === index));
            if (all[index]) {
                all[index].scrollIntoView({ block: 'nearest' });
                current.input.setAttribute('aria-activedescendant', all[index].id);
            } else {
                current.input.removeAttribute('aria-activedescendant');
            }
        }

        function place() {
            if (menu.hidden) return;
            const box = current.input.getBoundingClientRect();
            const below = innerHeight - box.bottom - 8;
            const above = box.top - 8;
            const up = below < 260 && above > below;
            const width = Math.min(Math.max(box.width, 260), innerWidth - 16);
            menu.style.width = width + 'px';
            menu.style.left = Math.max(8, Math.min(box.left, innerWidth - width - 8)) + 'px';
            menu.style.top = up ? 'auto' : box.bottom + 2 + 'px';
            menu.style.bottom = up ? innerHeight - box.top + 2 + 'px' : 'auto';
            list.style.maxHeight = Math.max(80, Math.min(260, (up ? above : below) - actions.offsetHeight)) + 'px';
        }

        function open(picker) {
            if (picker.input.disabled) return;
            if (current !== picker || menu.hidden) {
                current = picker;
                typed = false;
                menu.hidden = false;
                picker.input.setAttribute('aria-expanded', 'true');
            }
            render();
        }

        function close() {
            if (menu.hidden) return;
            menu.hidden = true;
            current.input.setAttribute('aria-expanded', 'false');
            current.input.removeAttribute('aria-activedescendant');
        }

        function run(item) {
            close();
            item.run();
        }

        menu.addEventListener('mousedown', e => e.preventDefault()); // the field keeps the focus
        menu.addEventListener('click', e => {
            const item = e.target.closest('.picker-item');
            if (item) run(item);
        });
        menu.addEventListener('mousemove', e => {
            const index = items().indexOf(e.target.closest('.picker-item'));
            if (index >= 0 && index !== active) highlight(index);
        });
        window.addEventListener('resize', place);
        document.addEventListener('scroll', e => { if (!menu.contains(e.target)) place(); }, true);

        /* ---------- "See all" popup ---------- */

        function openModal(picker, term) {
            current = picker;
            document.getElementById('pickerTitle').textContent = 'Choose: ' + name(picker);
            newButtons.replaceChildren(...picker.addButtons.map(addButton => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'btn btn-outline-primary text-nowrap';
                button.textContent = '+ ' + addButton.dataset.quickTitle;
                button.addEventListener('click', () => {
                    createAfterClose = addButton;
                    bootstrap.Modal.getInstance(modalEl).hide();
                });
                return button;
            }));
            search.value = term;
            renderTable();
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }

        function renderTable() {
            const { select } = current;
            const columns = [...new Set([...select.options].flatMap(option => Object.keys(details(option))))];
            const found = matches(select, search.value);
            const grouped = select.querySelector('optgroup') !== null;

            modalEl.querySelector('thead tr').replaceChildren(...['Name', ...(grouped ? ['Type'] : []), ...columns].map(title => {
                const th = document.createElement('th');
                th.scope = 'col';
                th.textContent = title;
                return th;
            }));
            modalEl.querySelector('tbody').replaceChildren(...found.map(option => {
                const row = document.createElement('tr');
                const extra = details(option);
                row.tabIndex = 0;
                row.dataset.value = option.value;
                row.classList.toggle('table-primary', option.selected);
                [option.text, ...(grouped ? [groupOf(option)] : []), ...columns.map(column => extra[column] || '—')].forEach(text => row.insertCell().textContent = text);
                return row;
            }));
            document.getElementById('pickerEmpty').classList.toggle('d-none', found.length > 0);
        }

        function pickRow(row) {
            if (!row) return;
            choose(current, row.dataset.value);
            bootstrap.Modal.getInstance(modalEl).hide();
        }

        search.addEventListener('input', renderTable);
        search.addEventListener('keydown', e => {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            const rows = modalEl.querySelectorAll('tbody tr');
            if (rows.length === 1) pickRow(rows[0]);
        });
        modalEl.querySelector('tbody').addEventListener('click', e => pickRow(e.target.closest('tr')));
        modalEl.querySelector('tbody').addEventListener('keydown', e => {
            if (e.key === 'Enter') pickRow(e.target.closest('tr'));
        });
        modalEl.addEventListener('shown.bs.modal', () => search.focus());

        let createAfterClose = null; // "New" button clicked in this popup: two popups cannot be open together
        modalEl.addEventListener('hidden.bs.modal', () => {
            if (createAfterClose) createNew(createAfterClose, matches(current.select, search.value).length ? '' : search.value.trim());
            else current.input.focus();
            createAfterClose = null;
        });

        /** Opens the create form (partials.quick-add-modal), with the typed name filled in. */
        function createNew(button, typedName) {
            button.dataset.quickName = typedName;
            button.click();
        }

        /* ---------- Turning a <select> into a field ---------- */

        function enhance(select) {
            if (select.picker) return;
            const box = select.closest('.input-group') ?? select;
            const input = document.createElement('input');
            const picker = { select, input, addButtons: box === select ? [] : [...box.querySelectorAll('[data-quick-add]')] };
            select.picker = picker;

            input.type = 'text';
            // Same look and size, arrow included, but not the classes a page's own script looks for
            input.className = [...select.classList].filter(name => /^(form-|is-invalid)/.test(name)).join(' ');
            input.autocomplete = 'off';
            input.placeholder = [...select.options].find(option => !option.value)?.text ?? '';
            input.required = select.required;
            select.required = false; // a hidden field cannot show the browser's "required" message
            Object.entries({ role: 'combobox', 'aria-autocomplete': 'list', 'aria-expanded': 'false', 'aria-controls': 'pickerList' })
                .forEach(([key, value]) => input.setAttribute(key, value));

            const label = select.labels[0] ?? box.parentElement.querySelector(':scope > label');
            if (label) {
                input.id = 'picker_' + (select.id || select.name);
                label.htmlFor = input.id;
            } else {
                input.setAttribute('aria-label', name(picker));
            }

            box.before(input);
            if (box !== select) input.after(...box.querySelectorAll('.invalid-feedback')); // or it would be hidden too
            box.classList.add('d-none');
            sync(picker);

            select.addEventListener('change', () => {
                input.classList.remove('is-invalid');
                sync(picker);
            });

            input.addEventListener('click', () => {
                if (menu.hidden || current !== picker) {
                    open(picker);
                    input.select();
                }
            });
            // The page only needs the events of the <select>, not those of the text being typed
            input.addEventListener('change', e => e.stopPropagation());
            input.addEventListener('input', e => {
                e.stopPropagation();
                open(picker);
                typed = true;
                render();
            });
            input.addEventListener('keydown', e => {
                const isOpen = !menu.hidden && current === picker;
                const all = isOpen ? items() : [];
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    e.preventDefault();
                    if (!isOpen) return open(picker);
                    const step = e.key === 'ArrowDown' ? 1 : -1;
                    highlight(active < 0 && step < 0 ? all.length - 1 : (active + step + all.length) % all.length);
                } else if (e.key === 'Enter') {
                    e.preventDefault(); // like a <select>, never submits the form
                    if (!isOpen) open(picker);
                    else if (all[active]) run(all[active]);
                } else if (e.key === 'Escape' && isOpen) {
                    e.preventDefault();
                    e.stopPropagation();
                    close();
                    sync(picker);
                }
            });
            input.addEventListener('blur', () => {
                const text = plain(input.value);
                const same = matches(select, '').find(option => plain(option.text) === text);
                if (current === picker) close();
                // Emptied: nothing chosen. Exact name: that record. Anything else: back to the last choice.
                if (!text) choose(picker, '');
                else if (same && !(select.value && plain(select.selectedOptions[0].text) === text)) choose(picker, same.value);
                else sync(picker);
            });
        }

        const enhanceAll = root => root.querySelectorAll('select[data-picker]').forEach(enhance);
        enhanceAll(document);
        // Lines added later to a document
        new MutationObserver(changes => changes.forEach(change => change.addedNodes.forEach(node => {
            if (node.nodeType === Node.ELEMENT_NODE) enhanceAll(node);
        }))).observe(document.querySelector('.content') ?? document.body, { childList: true, subtree: true });
    })();
</script>
