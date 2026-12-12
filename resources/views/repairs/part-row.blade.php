<div class="part-row border rounded p-3 mb-2">
    <div class="row g-2 align-items-start">
        <div class="col-md-5">
            <label class="form-label" for="part-{{ $index }}">Part</label>
            <select id="part-{{ $index }}" name="parts[{{ $index }}][part_id]" class="form-select part-select" required>
                <option value="">Select part</option>
                @foreach($parts as $part)
                    <option value="{{ $part->id }}" data-plant="{{ $part->plant_id }}" data-stock="{{ $part->stock ?? 0 }}" data-unit="{{ $part->unit ?? '' }}" @selected(($item['part_id'] ?? '') == $part->id)>
                        {{ $part->name }}{{ $part->model ? ' - '.$part->model : '' }}{{ $part->is_active ? '' : ' (inactive)' }}
                    </option>
                @endforeach
            </select>
            <small class="text-muted part-stock"></small>
        </div>
        <div class="col-5 col-md-2">
            <label class="form-label" for="qty-{{ $index }}">Quantity</label>
            <input id="qty-{{ $index }}" type="number" name="parts[{{ $index }}][qty]" class="form-control" min="1" step="1" value="{{ $item['qty'] ?? '' }}" required>
        </div>
        <div class="col-7 col-md-4">
            <label class="form-label" for="remark-{{ $index }}">Remark</label>
            <input id="remark-{{ $index }}" name="parts[{{ $index }}][remark]" class="form-control" value="{{ $item['remark'] ?? '' }}">
        </div>
        <div class="col-md-1">
            <span class="form-label d-none d-md-block invisible" aria-hidden="true">Action</span>
            <button type="button" class="btn btn-outline-danger remove-part" aria-label="Remove part">Remove</button>
        </div>
    </div>
</div>
