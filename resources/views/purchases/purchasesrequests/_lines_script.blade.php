{{-- Line items table. Expects $products (id, name, details) and $lines (rows to show first; one empty row when there are none). --}}
@push('scripts')
    <script>
        (function () {
            const products = @json($products ?? []);
            const existingLines = @json($lines);

            let rowIndex = 0;
            const linesBody = document.getElementById('linesBody');
            const grandTotalDisplay = document.getElementById('grandTotalDisplay');

            function buildProductOptions(selectedId) {
                let options = '<option value="">-- Free text --</option>';
                products.forEach(p => {
                    const option = new Option(p.name, p.id);
                    option.dataset.details = p.details;
                    option.toggleAttribute('selected', String(selectedId ?? '') === String(p.id));
                    options += option.outerHTML;
                });
                return options;
            }

            function addRow(line = null) {
                const tr = document.createElement('tr');
                tr.dataset.index = rowIndex;

                tr.innerHTML = `
                        <td>
                            <div class="input-group flex-nowrap">
                                <select name="lines[${rowIndex}][product_id]" class="form-select product-select" data-picker="product">
                                    ${buildProductOptions(line?.product_id)}
                                </select>
                                @include('partials.quick-add', ['route' => 'masterdata.products.create', 'title' => 'New product'])
                            </div>
                        </td>
                        <td>
                            <input type="text" name="lines[${rowIndex}][description]" class="form-control">
                        </td>
                        <td>
                            <input type="text" name="lines[${rowIndex}][unit]" class="form-control" placeholder="pcs">
                        </td>
                        <td>
                            <input type="number" step="0.01" min="0" name="lines[${rowIndex}][quantity]" class="form-control qty-input" required>
                        </td>
                        <td>
                            <input type="number" step="0.01" min="0" name="lines[${rowIndex}][unit_price]" class="form-control price-input" required>
                        </td>
                        <td>
                            <input type="text" class="form-control line-total-display" value="0.00" readonly tabindex="-1">
                        </td>
                        <td class="text-center">
                            <button type="button" class="btn btn-sm btn-outline-danger remove-line-btn">
                                <i class="bi bi-trash"></i>
                            </button>
                        </td>
                    `;

                // set as values, not as HTML, so any text is safe
                const set = (field, value) => tr.querySelector(`[name$="[${field}]"]`).value = value;
                set('description', line?.description ?? '');
                set('unit', line?.unit ?? '');
                set('quantity', line ? line.quantity ?? '' : 1);
                set('unit_price', line ? line.unit_price ?? '' : 0);

                linesBody.appendChild(tr);
                rowIndex++;
                recalcAll();
            }

            function recalcRow(tr) {
                const qty = parseFloat(tr.querySelector('.qty-input').value) || 0;
                const price = parseFloat(tr.querySelector('.price-input').value) || 0;
                const total = qty * price;
                tr.querySelector('.line-total-display').value = total.toFixed(2);
                return total;
            }

            function recalcAll() {
                let grandTotal = 0;
                linesBody.querySelectorAll('tr').forEach(tr => {
                    grandTotal += recalcRow(tr);
                });
                grandTotalDisplay.textContent = grandTotal.toFixed(2);
            }

            // A product created from a line's "+" button is offered on the next lines too
            linesBody.addEventListener('quick-created', e => products.push({
                id: e.detail.id, name: e.detail.label, details: e.detail.data.details,
            }));

            document.getElementById('addLineBtn').addEventListener('click', () => addRow());

            linesBody.addEventListener('input', function (e) {
                if (e.target.classList.contains('qty-input') || e.target.classList.contains('price-input')) {
                    recalcAll();
                }
            });

            linesBody.addEventListener('change', function (e) {
                if (e.target.classList.contains('product-select')) {
                    const selected = e.target.options[e.target.selectedIndex];
                    const price = selected.getAttribute('data-price');
                    if (price) {
                        const tr = e.target.closest('tr');
                        tr.querySelector('.price-input').value = parseFloat(price).toFixed(2);
                        recalcAll();
                    }
                }
            });

            linesBody.addEventListener('click', function (e) {
                const btn = e.target.closest('.remove-line-btn');
                if (btn) {
                    btn.closest('tr').remove();
                    recalcAll();
                }
            });

            // Load existing lines, or start with one empty row if none exist
            if (existingLines.length > 0) {
                existingLines.forEach(line => addRow(line));
            } else {
                addRow();
            }
        })();
    </script>
@endpush
