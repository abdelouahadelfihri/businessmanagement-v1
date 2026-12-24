<tr>
    <td>
        <div class="input-group input-group-sm">
            <select name="lines[{{ $i }}][product_id]" data-picker="product" class="form-select form-select-sm" required>
                <option value="">Select a product</option>
                @foreach($products as $product)
                    <option value="{{ $product->id }}" data-details="{{ json_encode($product->pickerDetails()) }}" @selected(($row['product_id'] ?? null) == $product->id)>{{ $product->name }}</option>
                @endforeach
            </select>
            @include('partials.quick-add', ['route' => 'masterdata.products.create', 'title' => 'New product'])
        </div>
    </td>
    <td class="text-end in-stock">—</td>
    <td><input type="number" step="0.001" min="0.001" name="lines[{{ $i }}][quantity]" required
            class="form-control form-control-sm" value="{{ $row['quantity'] ?? '' }}"></td>
    <td class="text-center">
        <button type="button" class="btn btn-sm btn-outline-danger remove-line" title="Remove line"><i class="bi bi-trash"></i></button>
    </td>
</tr>
