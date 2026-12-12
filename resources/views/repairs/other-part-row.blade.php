<div class="other-part-row border rounded p-3 mb-2">
    <div class="row g-2 align-items-end">
        <div class="col-sm-6 col-lg-6">
            <label class="form-label" for="other-name-{{ $index }}">Part name</label>
            <input id="other-name-{{ $index }}" name="other_parts[{{ $index }}][name]" value="{{ $item['name'] ?? '' }}" class="form-control" maxlength="255" required>
        </div>
        @if(!empty($item['model']))
            <input type="hidden" name="other_parts[{{ $index }}][model]" value="{{ $item['model'] }}">
        @endif
        <div class="col-6 col-sm-4 col-lg-2">
            <label class="form-label" for="other-qty-{{ $index }}">Quantity</label>
            <input id="other-qty-{{ $index }}" name="other_parts[{{ $index }}][qty]" type="number" min="0.01" max="9999999999.99" step="0.01" value="{{ $item['qty'] ?? '' }}" class="form-control" required>
        </div>
        <div class="col-6 col-sm-4 col-lg-2">
            <label class="form-label" for="other-unit-{{ $index }}">Unit</label>
            <select id="other-unit-{{ $index }}" name="other_parts[{{ $index }}][unit_id]" class="form-select">
                <option value="">Select unit</option>
                @foreach($units as $unit)
                    <option value="{{ $unit->id }}" @selected(($item['unit_id'] ?? '') == $unit->id)>{{ $unit->name }}</option>
                @endforeach
            </select>
            @if(empty($item['unit_id']) && !empty($item['unit']))
                <input type="hidden" name="other_parts[{{ $index }}][unit]" value="{{ $item['unit'] }}">
                <small class="text-muted">Previous unit: {{ $item['unit'] }}</small>
            @endif
        </div>
        <div class="col-sm-4 col-lg-2">
            <label class="form-label" for="other-price-{{ $index }}">Unit price</label>
            <input id="other-price-{{ $index }}" name="other_parts[{{ $index }}][price]" type="number" min="0" max="9999999999999" step="0.01" value="{{ $item['price'] ?? '' }}" class="form-control other-part-price">
        </div>
        <div class="col-sm-8 col-lg-5">
            <label class="form-label" for="other-remark-{{ $index }}">Remark</label>
            <input id="other-remark-{{ $index }}" name="other_parts[{{ $index }}][remark]" value="{{ $item['remark'] ?? '' }}" class="form-control" maxlength="255">
        </div>
        @if(!empty($item['included_in_supplier_cost']))
            <input type="hidden" name="other_parts[{{ $index }}][included_in_supplier_cost]" value="1">
        @endif
        <div class="col-sm-4 col-lg-1">
            <button type="button" class="btn btn-outline-danger remove-other-part">Remove</button>
        </div>
    </div>
</div>
