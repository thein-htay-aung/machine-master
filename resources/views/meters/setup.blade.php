@extends('layouts.app')

@section('content')
    @php
        $orderedMachines = $machines->sortBy(function ($machine) use ($configured) {
            $current = $configured->get($machine->id);
            $type = old('types.'.$machine->id, $current?->active ? $current->type : '');

            return ($type ? '0' : '1').mb_strtolower($machine->name).' '.$machine->control_no;
        });
        $selectedCount = $orderedMachines->filter(function ($machine) use ($configured) {
            $current = $configured->get($machine->id);
            return old('types.'.$machine->id, $current?->active ? $current->type : '') !== ''
                && old('types.'.$machine->id, $current?->active ? $current->type : '') !== null;
        })->count();
    @endphp

    <div class="container px-2 px-md-3" style="max-width: 760px;">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white py-2 d-flex justify-content-between align-items-center gap-2">
                <h5 class="mb-0">Meter setup — {{ \App\Models\Plant::find($plant)?->name }}</h5>
                <a href="{{ route('meters.index', ['plant_id' => $plant]) }}" class="btn btn-sm btn-light text-nowrap">
                    <span aria-hidden="true">&larr;</span> Back to List
                </a>
            </div>

            <div class="card-body p-3 p-md-4">
                @if($errors->any())
                    <div class="alert alert-danger" role="alert">
                        <ul class="mb-0">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <p class="mb-2">Choose the type of meter for each machine you want to track.</p>
                <p class="small text-muted mb-4">
                    Use <strong>Hour meter</strong> for generators, boilers, and air compressors.
                    Use <strong>OLTC counter</strong> for transformer operation counters.
                </p>

                <form method="POST" action="{{ route('meters.setup.save') }}">
                    @csrf
                    <input type="hidden" name="plant_id" value="{{ $plant }}">

                    @if($machines->isNotEmpty())
                        <div class="row g-2 align-items-end mb-3">
                            <div class="col-12 col-md-7 col-lg-6">
                                <label class="form-label" for="machine-search">Find a machine</label>
                                <input class="form-control" id="machine-search" type="search"
                                    placeholder="Search by name or control number" autocomplete="off">
                            </div>
                            <div class="col-12 col-md-auto">
                                <div class="form-check mb-md-2">
                                    <input class="form-check-input" id="selected-only" type="checkbox">
                                    <label class="form-check-label" for="selected-only">Show selected only</label>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap justify-content-between gap-2 mb-2 small text-muted">
                            <span><strong id="selected-count">{{ $selectedCount }}</strong> selected</span>
                            <span id="visible-count" aria-live="polite">{{ $machines->count() }} machines shown</span>
                        </div>

                        <div class="border rounded overflow-hidden bg-white" id="machine-list">
                            @foreach($orderedMachines as $machine)
                                @php
                                    $current = $configured->get($machine->id);
                                    $type = old('types.'.$machine->id, $current?->active ? $current->type : '');
                                @endphp
                                <div class="meter-machine p-3 border-bottom" data-search="{{ mb_strtolower($machine->name.' '.$machine->control_no) }}">
                                    <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-sm-between gap-2 gap-sm-3">
                                        <div class="text-break">
                                            <label class="form-label fw-semibold mb-0" for="meter-{{ $machine->id }}">{{ $machine->name }}</label>
                                            <div class="small text-muted">{{ $machine->control_no }}</div>
                                        </div>
                                        <div style="width: 100%; max-width: 220px;">
                                            <select class="form-select meter-type" id="meter-{{ $machine->id }}"
                                                name="types[{{ $machine->id }}]" aria-label="Meter type for {{ $machine->name }} ({{ $machine->control_no }})">
                                                <option value="" @selected(!$type)>Not used</option>
                                                <option value="hour" @selected($type === 'hour')>Hour meter</option>
                                                <option value="oltc" @selected($type === 'oltc')>OLTC counter</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <p class="text-muted mt-3 mb-0 d-none" id="no-matches" role="status">
                            No machines match the current filters.
                        </p>
                        <p class="small text-muted mt-3">
                            Search and filters only change which machines are shown; all selections are saved together.
                        </p>
                    @else
                        <div class="alert alert-info">No machines are registered for this plant.</div>
                    @endif

                    <div class="d-grid d-sm-flex gap-2 mt-4">
                        @if($machines->isNotEmpty())
                            <button class="btn btn-primary" type="submit">Save setup</button>
                        @endif
                        <a class="btn btn-outline-secondary" href="{{ route('meters.index', ['plant_id' => $plant]) }}">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const search = document.getElementById('machine-search');
            const selectedOnly = document.getElementById('selected-only');
            const rows = Array.from(document.querySelectorAll('.meter-machine'));
            const selectedCount = document.getElementById('selected-count');
            const visibleCount = document.getElementById('visible-count');
            const noMatches = document.getElementById('no-matches');

            if (!search || !selectedOnly) {
                return;
            }

            function updateList() {
                const query = search.value.trim().toLocaleLowerCase();
                let selected = 0;
                let visible = 0;

                rows.forEach(function (row) {
                    const isSelected = row.querySelector('.meter-type').value !== '';
                    const matches = row.dataset.search.toLocaleLowerCase().includes(query)
                        && (!selectedOnly.checked || isSelected);

                    selected += isSelected ? 1 : 0;
                    visible += matches ? 1 : 0;
                    row.hidden = !matches;
                });

                selectedCount.textContent = selected;
                visibleCount.textContent = visible + (visible === 1 ? ' machine shown' : ' machines shown');
                noMatches.classList.toggle('d-none', visible !== 0);
            }

            search.addEventListener('input', updateList);
            selectedOnly.addEventListener('change', updateList);
            rows.forEach(function (row) {
                row.querySelector('.meter-type').addEventListener('change', updateList);
            });
            updateList();
        });
    </script>
@endpush
