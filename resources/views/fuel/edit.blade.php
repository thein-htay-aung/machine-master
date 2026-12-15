@extends('layouts.app')
@section('content')
    @php
        $fuelInput = function ($value) {
            if ($value === null || $value === '' || !preg_match('/^\d+(?:\.\d{1,2})?$/', (string) $value)) {
                return $value;
            }
            $precision = preg_match('/\.\d[1-9]$/', (string) $value) ? 2 : 1;
            return number_format((float) $value, $precision, '.', '');
        };
        $fuelStep = fn ($value) => preg_match('/\.\d[1-9]$/', (string) $value) ? '0.01' : '0.1';
    @endphp
    <div class="container px-2 px-md-3">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white py-2 d-flex justify-content-between align-items-center gap-2">
                <h5 class="my-2">Daily fuel record - {{ \App\Models\Plant::find($plant)?->name }} - {{ $date }}</h5>
                <a href="{{ route('fuel.index', ['plant_id' => $plant, 'month' => substr($date, 0, 7)]) }}" class="btn btn-sm btn-light text-nowrap">
                    <span aria-hidden="true">&larr;</span> Back to List
                </a>
            </div>
            <div class="card-body p-3 p-md-4">
                @if($day?->updated_at)
                    <p class="small text-muted">Last saved: {{ \Carbon\Carbon::parse($day->updated_at)->format('d M Y, H:i') }} by {{ $day->updated_by_name ?? 'User unavailable' }}</p>
                @endif
                @if($errors->any())
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <form method="POST" action="{{ route('fuel.save') }}">
                    @csrf
                    <input type="hidden" name="plant_id" value="{{ $plant }}">
                    <input type="hidden" name="date" value="{{ $date }}">
                    <div class="mb-4">
                        <h6 class="mb-1">Fuel in</h6>
                        <p class="small text-muted mb-2">Enter fuel received or a positive adjustment.</p>
                        <div class="row g-3">
                            <div class="col-12 col-sm-4 col-lg-3">
                                <label class="form-label" for="fuel-received">Quantity (L)</label>
                                @php
                                    $receivedValue = $fuelInput(old('received', $day?->received));
                                @endphp
                                <input id="fuel-received" class="form-control" type="number" inputmode="decimal" name="received" min="0" step="{{ $fuelStep($receivedValue) }}" value="{{ $receivedValue }}">
                            </div>
                            <div class="col-12 col-sm-8 col-lg-6">
                                <label class="form-label" for="received-remark">Remark</label>
                                <input id="received-remark" class="form-control" name="received_remark" maxlength="2000" value="{{ old('received_remark', $day?->received_remark) }}" placeholder="e.g. Fuel delivery or stock adjustment">
                            </div>
                        </div>
                    </div>

                    <div class="mb-4">
                        <h6 class="mb-1">Machine usage</h6>
                        <p class="small text-muted">Enter the fuel used by each machine in litres. Leave unknown values blank; enter 0 for confirmed zero usage.</p>
                        @if($machines->isNotEmpty())
                            @foreach(\App\Support\MachineChartGroups::LABELS + ['other' => 'Other machines'] as $groupKey => $groupLabel)
                                @php
                                    $groupMachines = $machines->filter(fn ($machine) => \App\Support\MachineChartGroups::forMachine($machine) === $groupKey);
                                @endphp
                                @if($groupMachines->isNotEmpty())
                                    <h6 class="mt-3">{{ $groupLabel }}</h6>
                                    <div class="row g-3">
                                        @foreach($groupMachines as $machine)
                                            <div class="col-12 col-sm-6 col-lg-4">
                                                <div class="border rounded p-3 h-100">
                                                    <label class="form-label fw-semibold mb-0" for="usage-{{ $machine->id }}">{{ $machine->name }}</label>
                                                    <div class="small text-muted mb-2">{{ $machine->control_no }}</div>
                                                    <div class="input-group">
                                                        @php
                                                            $usageValue = $fuelInput(old('usage.'.$machine->id, $values[$machine->id] ?? ''));
                                                        @endphp
                                                        <input id="usage-{{ $machine->id }}" class="form-control" type="number" inputmode="decimal" name="usage[{{ $machine->id }}]" min="0" step="{{ $fuelStep($usageValue) }}" value="{{ $usageValue }}">
                                                        <span class="input-group-text">L</span>
                                                    </div>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            @endforeach
                        @else
                            <div class="alert alert-info">No fuel machines have been selected for this plant.</div>
                        @endif
                    </div>

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <div>
                            <h6 class="mb-1">Other usage</h6>
                            <p class="small text-muted mb-0">Add a separate entry for each use, such as a car or cleaning.</p>
                        </div>
                        <button type="button" class="btn btn-outline-primary btn-sm" id="add-other">+ Add other usage</button>
                    </div>
                    <div id="other-rows">
                        @foreach(old('others', $others) as $i => $other)
                            <div class="other-row border rounded p-3 mt-3">
                                <div class="row g-3 align-items-end">
                                    <div class="col-12 col-sm-6 col-lg-3">
                                        <label class="form-label" for="other-purpose-{{ $i }}">Purpose</label>
                                        <input id="other-purpose-{{ $i }}" class="form-control" name="others[{{ $i }}][purpose]" placeholder="e.g. Car" required value="{{ $other['purpose'] ?? '' }}">
                                    </div>
                                    <div class="col-12 col-sm-6 col-lg-2">
                                        <label class="form-label" for="other-car-{{ $i }}">Car number</label>
                                        <input id="other-car-{{ $i }}" class="form-control" name="others[{{ $i }}][car_number]" value="{{ $other['car_number'] ?? '' }}">
                                    </div>
                                    <div class="col-12 col-sm-6 col-lg-2">
                                        <label class="form-label" for="other-quantity-{{ $i }}">Quantity (L)</label>
                                        @php
                                            $otherValue = $fuelInput($other['quantity'] ?? '');
                                        @endphp
                                        <input id="other-quantity-{{ $i }}" class="form-control" type="number" inputmode="decimal" step="{{ $fuelStep($otherValue) }}" min="{{ $fuelStep($otherValue) }}" name="others[{{ $i }}][quantity]" required value="{{ $otherValue }}">
                                    </div>
                                    <div class="col-12 col-sm-6 col-lg-3">
                                        <label class="form-label" for="other-note-{{ $i }}">Note</label>
                                        <input id="other-note-{{ $i }}" class="form-control" name="others[{{ $i }}][note]" value="{{ $other['note'] ?? '' }}">
                                    </div>
                                    <div class="col-12 col-lg-2">
                                        <button type="button" class="btn btn-outline-danger remove-other w-100">Remove</button>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-4 pt-3 border-top d-grid gap-2 d-sm-flex">
                        <button class="btn btn-primary">Save daily record</button>
                        <a class="btn btn-secondary" href="{{ route('fuel.index', ['plant_id' => $plant, 'month' => substr($date, 0, 7)]) }}">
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
            const container = document.getElementById('other-rows');
            let next = {{ count(old('others', $others)) ? max(array_keys(old('others', $others))) + 1 : 0 }};

            document.getElementById('add-other').addEventListener('click', function () {
                const row = document.createElement('div');
                row.className = 'other-row border rounded p-3 mt-3';
                row.innerHTML = `
                    <div class="row g-3 align-items-end">
                        <div class="col-12 col-sm-6 col-lg-3">
                            <label class="form-label" for="other-purpose-${next}">Purpose</label>
                            <input id="other-purpose-${next}" class="form-control" name="others[${next}][purpose]" placeholder="e.g. Car" required>
                        </div>
                        <div class="col-12 col-sm-6 col-lg-2">
                            <label class="form-label" for="other-car-${next}">Car number</label>
                            <input id="other-car-${next}" class="form-control" name="others[${next}][car_number]">
                        </div>
                        <div class="col-12 col-sm-6 col-lg-2">
                            <label class="form-label" for="other-quantity-${next}">Quantity (L)</label>
                            <input id="other-quantity-${next}" class="form-control" type="number" inputmode="decimal" step="0.1" min="0.1" name="others[${next}][quantity]" required>
                        </div>
                        <div class="col-12 col-sm-6 col-lg-3">
                            <label class="form-label" for="other-note-${next}">Note</label>
                            <input id="other-note-${next}" class="form-control" name="others[${next}][note]">
                        </div>
                        <div class="col-12 col-lg-2">
                            <button type="button" class="btn btn-outline-danger remove-other w-100">Remove</button>
                        </div>
                    </div>`;
                next++;
                container.appendChild(row);
            });

            container.addEventListener('click', function (event) {
                if (event.target.classList.contains('remove-other')) {
                    event.target.closest('.other-row').remove();
                }
            });
        });
    </script>
@endpush
