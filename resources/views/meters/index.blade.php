@extends('layouts.app')

@section('content')
    @php
        $formatMeter = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ','), '0'), '.');
    @endphp
    <div class="container px-2 px-md-3">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white">
                <h5 class="my-2">Monthly meter readings</h5>
            </div>
            <div class="card-body">
                @if(session('success'))
                    <div class="alert alert-success">{{ session('success') }}</div>
                @endif
                <form method="GET" class="row g-2 align-items-end mb-3">
                    <div class="col-6 col-md-auto">
                        <label for="plant" class="form-label">Plant</label>
                        <select id="plant" name="plant_id" class="form-select" style="width: 160px; max-width: 100%;">
                            @foreach($plants as $option)
                                <option value="{{ $option->id }}" @selected($plant == $option->id)>{{ $option->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-auto">
                        <label for="month" class="form-label">Month</label>
                        <input id="month" name="month" type="month" min="2026-01" class="form-control" value="{{ $month }}" required>
                    </div>
                    <div class="col-auto">
                        <button class="btn btn-primary">Show</button>
                    </div>
                    @if(auth()->user()->canEditRecords())
                        <div class="col-auto">
                            <a class="btn btn-outline-primary" href="{{ route('meters.setup', ['plant_id' => $plant]) }}">Meter setup</a>
                        </div>
                        <div class="col-auto">
                            <a class="btn btn-outline-secondary" href="{{ route('meters.edit', ['plant_id' => $plant, 'date' => '2025-12-31']) }}">Starting readings</a>
                        </div>
                    @endif
                    <div class="col-auto">
                        <a class="btn btn-outline-primary" href="{{ route('meters.fuel-report', ['plant_id' => $plant, 'month' => $month]) }}">Machine fuel report</a>
                    </div>
                </form>
                {{-- <p class="text-muted small">
                    The difference is calculated from the previous recorded reading. If days are missing, it covers the entire gap.
                    Starting readings are recorded on 31 December 2025.
                    On a small screen, scroll sideways to see all machines.
                </p> --}}
                @if($meters->isEmpty())
                    <div class="alert alert-info">No meters are configured for this plant.</div>
                @else
                    @php
                        $chartDates = collect(range(1, $start->daysInMonth))
                            ->map(fn ($day) => $start->copy()->day($day)->toDateString())->all();
                        $chartGroups = \App\Support\MachineChartGroups::LABELS + ['other' => 'Other machines'];
                    @endphp
                    @foreach($chartGroups as $groupKey => $groupLabel)
                      @foreach(['hour' => 'Hours', 'oltc' => 'Counts', 'kwh' => 'kWh', 'mwh' => 'MWh'] as $type => $unit)
                        @php
                            $chartMeters = $meters->filter(fn ($meter) => \App\Support\MachineChartGroups::forMachine($meter) === $groupKey && $meter->type === $type);
                        @endphp
                        @if($chartMeters->isNotEmpty())
                            @php
                                $meterChart = [
                                    'labels' => $chartDates,
                                    'unit' => $unit,
                                    'machines' => $chartMeters->map(function ($meter) use ($chartDates, $rows) {
                                        return [
                                            'name' => $meter->name.' ('.$meter->control_no.')',
                                            'values' => collect($chartDates)->map(function ($date) use ($meter, $rows) {
                                                $entry = $rows[$date][$meter->id] ?? null;
                                                $previousDay = \Carbon\Carbon::parse($date)->subDay()->toDateString();
                                                return $entry && $entry['previous_date'] === $previousDay ? $entry['difference'] : null;
                                            })->all(),
                                        ];
                                    })->values()->all(),
                                ];
                                $hasMeterValues = collect($meterChart['machines'])->contains(
                                    fn ($machine) => collect($machine['values'])->contains(fn ($value) => $value !== null)
                                );
                            @endphp
                            @include('components.machine-usage-chart', [
                                'title' => $groupLabel.' '.match ($type) { 'hour' => 'running hours', 'oltc' => 'counts', default => 'energy ('.$unit.')' },
                                'chartData' => $meterChart,
                                'hasValues' => $hasMeterValues,
                            ])
                        @endif
                      @endforeach
                    @endforeach
                    <p class="small text-muted mb-2">O: Operating hours &nbsp; C: Counts &nbsp; E: Energy &nbsp; R: Reading</p>
                    <div class="d-md-none fuel-mobile-records">
                        <div class="card mb-2">
                            <div class="card-header py-2"><strong>Total</strong></div>
                            <div class="card-body py-2">
                                @foreach($meters as $meter)
                                    <div class="d-flex justify-content-between gap-2 py-1 {{ !$loop->last ? 'border-bottom' : '' }}">
                                        <span>{{ $meter->name }}@if(in_array($meter->type, ['kwh', 'mwh'])) ({{ \App\Support\MeterUnits::symbol($meter->type) }})@endif</span>
                                        <span>{{ isset($totals[$meter->id]) ? $formatMeter($totals[$meter->id] / 100) : '-' }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        @foreach($chartDates as $key)
                            <div class="card mb-2">
                                <div class="card-header d-flex justify-content-between align-items-center py-2">
                                    <div>
                                        <strong>{{ $key }}</strong>
                                        @unless(isset($rows[$key]))
                                            <small class="text-muted d-block">No readings recorded</small>
                                        @endunless
                                    </div>
                                    @if(auth()->user()->canEditRecords())
                                        <a class="btn btn-sm p-0 border-0 bg-transparent {{ isset($rows[$key]) ? 'text-warning' : 'text-primary' }}"
                                            href="{{ route('meters.edit', ['plant_id' => $plant, 'date' => $key]) }}"
                                            title="{{ isset($rows[$key]) ? 'Edit' : 'Add' }}"
                                            aria-label="{{ isset($rows[$key]) ? 'Edit' : 'Add' }} meter readings for {{ $key }}">
                                            <i class="bi {{ isset($rows[$key]) ? 'bi-pencil-square' : 'bi-plus-square' }} fs-5" aria-hidden="true"></i>
                                        </a>
                                    @endif
                                </div>
                                @if(isset($rows[$key]))
                                    <div class="card-body py-2">
                                        @foreach($meters as $meter)
                                            @php($entry = $rows[$key][$meter->id] ?? null)
                                            <div class="d-flex justify-content-between gap-2 py-1 {{ !$loop->last ? 'border-bottom' : '' }}">
                                                <div>
                                                    <span>{{ $meter->name }}@if(in_array($meter->type, ['kwh', 'mwh'])) ({{ \App\Support\MeterUnits::symbol($meter->type) }})@endif</span>
                                                    <small class="text-muted d-block">{{ $meter->control_no }}</small>
                                                </div>
                                                <div class="text-end text-nowrap">
                                                    <div>{{ $meter->type === 'hour' ? 'O' : ($meter->type === 'oltc' ? 'C' : 'E') }}: {{ $entry && $entry['difference'] !== null ? $formatMeter($entry['difference']) : '-' }}</div>
                                                    <small class="text-muted d-block">R: {{ $entry ? $formatMeter($entry['reading']) : '-' }}</small>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    <div class="table-responsive record-table-scroll meter-table-frame d-none d-md-block" tabindex="0" role="region" aria-label="Monthly meter readings">
                        <table class="table table-sm table-bordered table-hover align-middle text-end">
                            <thead class="table-success">
                                <tr>
                                    <th class="text-start fw-normal">Date</th>
                                    @foreach($meters as $meter)
                                        <th class="text-center fw-normal machine-divider {{ $loop->last ? 'machine-divider-end' : '' }}">
                                            {{ $meter->name }}@if(in_array($meter->type, ['kwh', 'mwh'])) ({{ \App\Support\MeterUnits::symbol($meter->type) }})@endif
                                        </th>
                                    @endforeach
                                    @if(auth()->user()->canEditRecords())
                                        <th class="fw-normal text-center">Action</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @for($date = $start->copy(); $date->lte($end); $date->addDay())
                                    @php($key = $date->toDateString())
                                    <tr>
                                        <td class="text-start text-nowrap">{{ $key }}</td>
                                        @foreach($meters as $meter)
                                            @php($entry = $rows[$key][$meter->id] ?? null)
                                            <td class="machine-divider {{ $loop->last ? 'machine-divider-end' : '' }} text-nowrap">
                                                <div>{{ $meter->type === 'hour' ? 'O' : ($meter->type === 'oltc' ? 'C' : 'E') }}: {{ $entry && $entry['difference'] !== null ? $formatMeter($entry['difference']) : '-' }}</div>
                                                <small class="text-muted d-block">R: {{ $entry ? $formatMeter($entry['reading']) : '-' }}</small>
                                            </td>
                                        @endforeach
                                        @if(auth()->user()->canEditRecords())
                                            <td class="text-center">
                                                <a class="btn btn-sm p-0 border-0 bg-transparent {{ isset($rows[$key]) ? 'text-warning' : 'text-primary' }}" href="{{ route('meters.edit', ['plant_id' => $plant, 'date' => $key]) }}" title="{{ isset($rows[$key]) ? 'Edit' : 'Add' }}" aria-label="{{ isset($rows[$key]) ? 'Edit' : 'Add' }} meter readings for {{ $key }}">
                                                    <i class="bi {{ isset($rows[$key]) ? 'bi-pencil-square' : 'bi-plus-square' }} fs-5" aria-hidden="true"></i>
                                                </a>
                                            </td>
                                        @endif
                                    </tr>
                                @endfor
                            </tbody>
                            <tfoot class="table-success">
                                <tr>
                                    <th class="text-start">Total</th>
                                    @foreach($meters as $meter)
                                        <td class="machine-divider {{ $loop->last ? 'machine-divider-end' : '' }} text-nowrap fw-bold">{{ isset($totals[$meter->id]) ? $formatMeter($totals[$meter->id] / 100) : '-' }}</td>
                                    @endforeach
                                    @if(auth()->user()->canEditRecords())
                                        <td></td>
                                    @endif
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    @if($meters->isNotEmpty())
        @vite('resources/js/machine-usage-chart.js')
    @endif
@endpush
