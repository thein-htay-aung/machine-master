@extends('layouts.app')
@section('content')
    <div class="container px-2 px-md-3" style="max-width: 760px;">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white py-2 d-flex justify-content-between align-items-center gap-2">
                <h5 class="mt-2">Fuel setup - {{ \App\Models\Plant::find($plant)?->name }}</h5>
                <a href="{{ route('fuel.index', ['plant_id' => $plant]) }}" class="btn btn-sm btn-light text-nowrap">
                    <span aria-hidden="true">&larr;</span> Back to List
                </a>
            </div>
            <div class="card-body p-3 p-md-4">
                @if($errors->any())
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            @foreach($errors->all() as $error)
                                <li>
                                    {{ $error }}
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <form method="POST" action="{{ route('fuel.setup.save') }}">
                    @csrf
                    <input type="hidden" name="plant_id" value="{{ $plant }}">
                    <div class="mb-4">
                        <label class="form-label fw-semibold" for="opening">Opening balance on 1 January 2026 (L)</label>
                        <input class="form-control" style="max-width: 300px" id="opening" type="number" step="0.01" min="0"
                            name="opening_balance" required value="{{ old('opening_balance', $setting?->opening_balance) }}">
                        <div class="form-text">Enter the plant's fuel balance at the start of 1 January 2026.</div>
                    </div>

                    <h6 class="mb-1">Fuel-consuming machines</h6>
                    <p class="small text-muted">Select the machines to include in fuel records and choose their categories. Categories are shared with Meter setup.</p>
                    @if($machines->isNotEmpty())
                        <div class="mb-3">
                            <label class="form-label" for="fuel-machine-search">Find a machine</label>
                            <input class="form-control" id="fuel-machine-search" type="search"
                                placeholder="Search by name or control number" autocomplete="off">
                        </div>
                        <div class="border rounded overflow-hidden" id="fuel-machine-list">
                            @php
                                $selectedMachines = session()->hasOldInput() ? old('machines', []) : $selected;
                            @endphp
                            @foreach($machines as $machine)
                                @php
                                    $isSelected = in_array($machine->id, $selectedMachines);
                                    $suggestedGroup = \App\Support\MachineChartGroups::forMachine($machine);
                                    $category = old('categories.'.$machine->id, $machine->usage_group ?: ($suggestedGroup === 'other' ? '' : $suggestedGroup));
                                @endphp
                                <div class="fuel-machine p-3 border-bottom" data-search="{{ mb_strtolower($machine->name.' '.$machine->control_no) }}">
                                    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
                                        <div class="form-check">
                                            <input class="form-check-input fuel-machine-check" type="checkbox" name="machines[]" value="{{ $machine->id }}"
                                                id="machine{{ $machine->id }}" @checked($isSelected)>
                                            <label class="form-check-label" for="machine{{ $machine->id }}">
                                                <span class="fw-semibold">{{ $machine->name }}</span>
                                                <span class="small text-muted d-block">{{ $machine->control_no }}</span>
                                            </label>
                                        </div>
                                        <div style="width: 100%; max-width: 220px;">
                                            <select class="form-select fuel-machine-category" name="categories[{{ $machine->id }}]"
                                                aria-label="Category for {{ $machine->name }} ({{ $machine->control_no }})"
                                                @disabled(!$isSelected)>
                                                <option value="">Select category</option>
                                                @foreach(\App\Support\MachineChartGroups::LABELS as $key => $label)
                                                    <option value="{{ $key }}" @selected($category === $key)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <p class="text-muted small mt-3 d-none" id="fuel-no-matches" role="status">No machines match your search.</p>
                    @else
                        <div class="alert alert-info">No machines are registered for this plant.</div>
                    @endif

                    <div class="d-grid d-sm-flex gap-2 mt-4">
                        <button class="btn btn-primary">
                            Save setup
                        </button>
                        <a class="btn btn-secondary" href="{{ route('fuel.index', ['plant_id' => $plant]) }}">
                            Cancel
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const search = document.getElementById('fuel-machine-search');
            const noMatches = document.getElementById('fuel-no-matches');
            const machines = Array.from(document.querySelectorAll('.fuel-machine'));

            if (!search) {
                return;
            }

            machines.forEach(function (machine) {
                const checkbox = machine.querySelector('.fuel-machine-check');
                const category = machine.querySelector('.fuel-machine-category');
                checkbox.addEventListener('change', function () {
                    category.disabled = !checkbox.checked;
                });
            });

            search.addEventListener('input', function () {
                const query = search.value.trim().toLocaleLowerCase();
                let visible = 0;

                machines.forEach(function (machine) {
                    const matches = machine.dataset.search.toLocaleLowerCase().includes(query);
                    machine.hidden = !matches;
                    visible += matches ? 1 : 0;
                });

                noMatches.classList.toggle('d-none', visible !== 0);
            });
        });
    </script>
@endpush
