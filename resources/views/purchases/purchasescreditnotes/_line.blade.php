<tr>
    <td>
        <div class="input-group input-group-sm">
            <select name="items[{{ $i }}][product_id]" data-f="product_id" data-picker="product" class="form-select form-select-sm">
                <option value="">— Free text —</option>
                @foreach($products as $product)
                    <option value="{{ $product->id }}" data-details="{{ json_encode($product->pickerDetails()) }}" @selected(($row['product_id'] ?? null) == $product->id)>{{ $product->name }}</option>
                @endforeach
            </select>
            @include('partials.quick-add', ['route' => 'masterdata.products.create', 'title' => 'New product'])
        </div>
    </td>
    <td><input type="text" name="items[{{ $i }}][description]" data-f="description" maxlength="255" required
            class="form-control form-control-sm" value="{{ $row['description'] ?? '' }}"></td>
    <td><input type="text" name="items[{{ $i }}][unit]" maxlength="30" class="form-control form-control-sm"
            value="{{ $row['unit'] ?? '' }}"></td>
    <td><input type="number" step="0.001" min="0.001" name="items[{{ $i }}][quantity]" data-f="quantity" required
            class="form-control form-control-sm" value="{{ $row['quantity'] ?? 1 }}"></td>
    <td><input type="number" step="0.01" min="0" name="items[{{ $i }}][unit_price]" data-f="unit_price" required
            class="form-control form-control-sm" value="{{ $row['unit_price'] ?? '' }}"></td>
    <td><input type="number" step="0.01" min="0" max="100" name="items[{{ $i }}][discount_percent]"
            data-f="discount_percent" class="form-control form-control-sm" value="{{ $row['discount_percent'] ?? 0 }}"></td>
    <td><input type="number" step="0.01" min="0" max="100" name="items[{{ $i }}][tax_rate]" data-f="tax_rate"
            class="form-control form-control-sm" value="{{ $row['tax_rate'] ?? \App\Support\Settings::defaultTaxRate() }}"></td>
    <td class="text-end line-total">0.00</td>
    <td class="text-center">
        <button type="button" class="btn btn-sm btn-outline-danger remove-line" title="Remove line"><i class="bi bi-trash"></i></button>
    </td>
</tr>
