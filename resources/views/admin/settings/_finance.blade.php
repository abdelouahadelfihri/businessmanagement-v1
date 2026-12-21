@php
    $lists = [
        'currencies' => [
            'title' => 'Currencies', 'add' => 'Add currency', 'label' => 'Currency code', 'default' => 'default_currency',
            'current' => $settings['finance.default_currency'],
            'attributes' => 'type="text" maxlength="3" pattern="[A-Za-z]{3}" placeholder="MAD" style="text-transform: uppercase;"',
            'help' => 'The default is selected on new customers, suppliers and documents. A currency already in use cannot be removed.',
        ],
        'tax_rates' => [
            'title' => 'VAT rates (%)', 'add' => 'Add rate', 'label' => 'VAT rate', 'default' => 'default_tax_rate',
            'current' => $settings['finance.default_tax_rate'],
            'attributes' => 'type="number" min="0" max="100" step="0.01"',
            'help' => 'The default is used for new products and new document lines. A rate used by a product or category cannot be removed.',
        ],
    ];
@endphp

<div class="row g-3 mb-3">
    @foreach($lists as $name => $list)
        @php
            $rows = (array) old($name, $settings["finance.$name"]);
            $chosen = old($list['default'], array_search($list['current'], $settings["finance.$name"]));
        @endphp
        <div class="col-md-6">
            <div class="card shadow-sm h-100" data-list>
                <div class="card-header bg-white fw-semibold">{{ $list['title'] }}</div>
                <div class="card-body">
                    <div data-rows>
                        @foreach($rows as $i => $value)
                            @include('admin.settings._finance_row')
                        @endforeach
                    </div>
                    <template>
                        @include('admin.settings._finance_row', ['i' => '__i__', 'value' => '', 'chosen' => null])
                    </template>
                    <button type="button" class="btn btn-sm btn-outline-primary" data-add><i class="bi bi-plus-lg"></i> {{ $list['add'] }}</button>
                    <div class="form-text">{{ $list['help'] }}</div>
                </div>
            </div>
        </div>
    @endforeach
</div>

@push('scripts')
    <script>
        document.querySelectorAll('[data-list]').forEach(function (list) {
            const rows = list.querySelector('[data-rows]');
            let next = 1 + Math.max(-1, ...[...rows.querySelectorAll('[type=radio]')].map(radio => Number(radio.value)));

            list.querySelector('[data-add]').addEventListener('click', function () {
                rows.insertAdjacentHTML('beforeend', list.querySelector('template').innerHTML.replaceAll('__i__', next++));
                rows.lastElementChild.querySelector('.form-control').focus();
            });
            rows.addEventListener('click', function (e) {
                const button = e.target.closest('[data-remove]');
                if (button) button.closest('.input-group').remove();
            });
        });
    </script>
@endpush
