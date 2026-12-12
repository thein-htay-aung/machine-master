@extends('layouts.app')

@section('content')
    @php
        $items = session()->hasOldInput() ? old('parts', []) : $selectedParts;
        $otherItems = session()->hasOldInput() ? old('other_parts', []) : $selectedOtherParts;
        $selectedPlant = old('plant_id', $record->plant_id ?? ($plants->count() === 1 ? $plants->first()->id : ''));
    @endphp
    <div class="container px-2 px-md-3">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white py-2 d-flex justify-content-between align-items-center gap-2">
                <div>
                    <h5 class="my-2">{{ $record ? 'Edit Repair' : 'Add Repair' }}</h5>
                    @if($record)
                        <div class="small mb-2">{{ $record->repair_no }}</div>
                    @endif
                </div>
                <a href="{{ $record ? route('repairs.show', $record->id) : route('repairs.index') }}" class="btn btn-sm btn-light text-nowrap">&larr; Back</a>
            </div>
            <div class="card-body p-3 p-md-4">
                @if($errors->any())
                    <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif
                <form method="POST" action="{{ $record ? route('repairs.update', $record->id) : route('repairs.store') }}">
                    @csrf
                    @if($record) @method('PUT') @endif
                    <section class="border rounded p-3 p-md-4 mb-3">
                        <h6 class="mb-3">Repair details</h6>
                        <div class="row g-3">
                            <div class="col-md-2">
                                <label for="plant_id" class="form-label">Plant</label>
                                <select id="plant_id" name="plant_id" class="form-select" required {{ $record ? 'disabled' : '' }}>
                                    <option value="">Select plant</option>
                                    @foreach($plants as $plant)
                                        <option value="{{ $plant->id }}" @selected($selectedPlant == $plant->id)>{{ $plant->name }}</option>
                                    @endforeach
                                </select>
                                @if($record)<input type="hidden" name="plant_id" value="{{ $record->plant_id }}">@endif
                            </div>
                            <div class="col-md-4">
                                <label for="machine_id" class="form-label">Machine</label>
                                <select id="machine_id" name="machine_id" class="form-select" required {{ $record ? 'disabled' : '' }}>
                                    <option value="">Select machine</option>
                                    @foreach($machines as $machine)
                                        <option value="{{ $machine->id }}" data-plant="{{ $machine->plant_id }}" @selected(old('machine_id', $record->machine_id ?? '') == $machine->id)>{{ $machine->name }} ({{ $machine->control_no }})</option>
                                    @endforeach
                                </select>
                                @if($record)<input type="hidden" name="machine_id" value="{{ $record->machine_id }}">@endif
                            </div>
                            <div class="col-sm-6 col-md-2">
                                <label for="problem_found_date" class="form-label">Problem found date</label>
                                <input id="problem_found_date" type="date" name="problem_found_date" value="{{ old('problem_found_date', $record->problem_found_date ?? '') }}" class="form-control">
                            </div>
                            <div class="col-sm-6 col-md-2">
                                <label for="repair_date" class="form-label">Repair date</label>
                                <input id="repair_date" type="date" name="repair_date" value="{{ old('repair_date', $record->repair_date ?? now()->toDateString()) }}" class="form-control" required>
                            </div>
                            <div class="col-sm-6 col-md-2">
                                <label for="status" class="form-label">Status</label>
                                <select id="status" name="status" class="form-select">
                                    @foreach(['open' => 'Open', 'in_progress' => 'In progress', 'completed' => 'Completed'] as $value => $label)
                                        <option value="{{ $value }}" @selected(old('status', $record->status ?? 'open') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </section>
                    <section class="border rounded p-3 p-md-4 mb-3">
                        <h6 class="mb-3">Problem and work</h6>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="problem" class="form-label">Problem</label>
                                <textarea id="problem" name="problem" class="form-control" rows="3" required>{{ old('problem', $record->problem ?? '') }}</textarea>
                            </div>
                            <div class="col-md-6">
                                <label for="cause" class="form-label">Cause</label>
                                <textarea id="cause" name="cause" class="form-control" rows="3">{{ old('cause', $record->cause ?? '') }}</textarea>
                            </div>
                            <div class="col-md-6">
                                <label for="work_performed" class="form-label">Work performed</label>
                                <textarea id="work_performed" name="work_performed" class="form-control" rows="3">{{ old('work_performed', $record->work_performed ?? '') }}</textarea>
                            </div>
                            <div class="col-md-6">
                                <label for="repair_result" class="form-label">Repair result</label>
                                <textarea id="repair_result" name="repair_result" class="form-control" rows="3">{{ old('repair_result', $record->repair_result ?? '') }}</textarea>
                            </div>
                        </div>
                    </section>
                    <section class="border rounded p-3 p-md-4 mb-3">
                        <h6 class="mb-3">Condition and repair team</h6>
                        <div class="row g-3">
                            <div class="col-sm-6 col-md-3">
                                <label for="machine_condition" class="form-label">Machine condition</label>
                                <select id="machine_condition" name="machine_condition" class="form-select">
                                    <option value="">Select condition</option>
                                    @foreach(['stopped' => 'Stopped', 'abnormal' => 'Running abnormally', 'normal' => 'Operating normally'] as $value => $label)
                                        <option value="{{ $value }}" @selected(old('machine_condition', $record->machine_condition ?? '') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-sm-6 col-md-3">
                                <label for="repair_type" class="form-label">Repaired by</label>
                                <select id="repair_type" name="repair_type" class="form-select">
                                    <option value="internal" @selected(old('repair_type', $record->repair_type ?? 'internal') === 'internal')>Internal team</option>
                                    <option value="supplier" @selected(old('repair_type', $record->repair_type ?? '') === 'supplier')>Supplier</option>
                                </select>
                            </div>
                            <div class="col-sm-6 col-md-3">
                                <label for="repaired_by" class="form-label">Person or team</label>
                                <input id="repaired_by" name="repaired_by" class="form-control" value="{{ old('repaired_by', $record->repaired_by ?? '') }}">
                            </div>
                            <div class="col-sm-6 col-md-3">
                                <label for="completed_date" class="form-label">Completion date</label>
                                <input id="completed_date" type="date" name="completed_date" class="form-control" value="{{ old('completed_date', $record->completed_date ?? '') }}">
                            </div>
                            <div class="col-md-3 supplier-field">
                                <label for="supplier_name" class="form-label">Supplier name</label>
                                <input id="supplier_name" name="supplier_name" class="form-control" value="{{ old('supplier_name', $record->supplier_name ?? '') }}">
                            </div>
                            <div class="col-sm-6 col-md-3 supplier-field">
                                <label for="supplier_cost" class="form-label">Supplier cost</label>
                                <input id="supplier_cost" type="number" min="0" step="0.01" name="supplier_cost" class="form-control" value="{{ old('supplier_cost', $record->supplier_cost ?? '') }}">
                            </div>
                            <div class="col-sm-6 col-md-3 supplier-field">
                                <label for="invoice_reference" class="form-label">Invoice / reference</label>
                                <input id="invoice_reference" name="invoice_reference" class="form-control" value="{{ old('invoice_reference', $record->invoice_reference ?? '') }}">
                            </div>
                            <div class="col-12">
                                <label for="remarks" class="form-label">Remarks</label>
                                <textarea id="remarks" name="remarks" class="form-control" rows="2">{{ old('remarks', $record->remarks ?? '') }}</textarea>
                            </div>
                        </div>
                    </section>
                    <section class="border rounded p-3 p-md-4 mb-3">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <h6 class="mb-0">Parts used</h6>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="add-part">+ Add Part</button>
                        </div>
                        <p class="small text-muted">Stock is updated when you save. Changes are recorded on the date saved.</p>
                        <div id="parts-list" data-next-index="{{ empty($items) ? 0 : max(array_map('intval', array_keys($items))) + 1 }}">
                            @foreach($items as $index => $item)
                                @include('repairs.part-row', ['index' => $index, 'item' => $item])
                            @endforeach
                        </div>
                    </section>
                    <section class="border rounded p-3 p-md-4 mb-3">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <h6 class="mb-0">Other parts used</h6>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="add-other-part">+ Add Other Part</button>
                        </div>
                        <p class="small text-muted">These parts are not deducted from stock. Leave the price blank if unknown.</p>
                        <div id="other-parts-list" data-next-index="{{ empty($otherItems) ? 0 : max(array_map('intval', array_keys($otherItems))) + 1 }}">
                            @foreach($otherItems as $index => $item)
                                @include('repairs.other-part-row', ['index' => $index, 'item' => $item])
                            @endforeach
                        </div>
                    </section>
                    <div class="d-flex flex-wrap gap-2 mt-3">
                        <button class="btn btn-primary">Save Repair</button>
                        <a href="{{ $record ? route('repairs.show', $record->id) : route('repairs.index') }}" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <template id="part-template">@include('repairs.part-row', ['index' => '__INDEX__', 'item' => []])</template>
    <template id="other-part-template">
        @include('repairs.other-part-row', ['index' => '__INDEX__', 'item' => []])
    </template>
@endsection

@push('scripts')
    @vite('resources/js/repair-form.js')
@endpush
