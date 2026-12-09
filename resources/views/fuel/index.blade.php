@extends('layouts.app')
@section('content')
    @php
        $fmt = fn ($cents) => number_format($cents / 100, 2);
    @endphp
    <div class="container px-2 px-md-3">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white">
                <h5 class="my-2">Monthly Fuel Usage</h5>
            </div>
            <div class="card-body">
                @if(session('success'))
                    <div class="alert alert-success">
                        {{ session('success') }}
                    </div>
                @endif
                @if($errors->any())
                    <div class="alert alert-danger">
                        {{ $errors->first() }}
                    </div>
                @endif
                <form method="GET" class="row g-2 align-items-end mb-3">
                    <div class="col-6 col-md-auto">
                        <label class="form-label" for="plant">Plant</label>
                        <select id="plant" name="plant_id" class="form-select" style="width: 160px; max-width: 100%;">
                            @foreach($plants as $option)
                                <option value="{{ $option->id }}" @selected($plant == $option->id)>
                                    {{ $option->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-auto">
                        <label class="form-label" for="month">Month</label>
                        <input id="month" class="form-control w-100" type="month" min="2026-01" name="month" value="{{ $month }}" required>
                    </div>
                    <div class="col-6 col-md-auto">
                        <button class="btn btn-primary w-100">Show</button>
                    </div>
                    @if(auth()->user()->canEditRecords())
                        <div class="col-6 col-md-auto">
                            <a class="btn btn-outline-primary w-100" href="{{ route('fuel.setup', ['plant_id' => $plant]) }}">
                                Fuel setup
                            </a>
                        </div>
                    @endif
                    <div class="col-12 col-md-auto">
                        <a class="btn btn-outline-primary w-100" href="{{ route('meters.fuel-report', ['plant_id' => $plant, 'month' => $month]) }}">
                            Machine fuel report
                        </a>
                    </div>
                </form>
                @unless($setting)
                    <div class="alert alert-warning">
                        Set the opening balance and select fuel machines for this plant before relying on balances.
                    </div>
                @endunless
                @if($machines->isEmpty())
                    <div class="alert alert-info">
                        No fuel machines have been selected for this plant yet.
                    </div>
                @endif
                <div class="d-flex flex-wrap gap-4 mb-3">
                    <strong>
                        Opening balance: {{ $opening === null ? 'Not set' : $fmt($opening).' L' }}
                    </strong>
                    <strong>
                        Closing balance: {{ $balance === null ? 'Not set' : $fmt($balance).' L' }}
                    </strong>
                </div>
                @if($machines->isNotEmpty())
                    @php
                        $fuelGroups = [
                            'generator' => 'Generator fuel usage',
                            'compressor' => 'Air compressor fuel usage',
                            'boiler' => 'Boiler fuel usage',
                            'other' => 'Other machine fuel usage',
                        ];
                    @endphp
                    @foreach($fuelGroups as $type => $title)
                        @php
                            $groupMachines = $machines->filter(fn ($machine) => \App\Support\MachineChartGroups::forMachine($machine) === $type);
                        @endphp
                        @if($groupMachines->isNotEmpty())
                            @php
                                $fuelChart = [
                                    'labels' => collect($rows)->pluck('date')->all(),
                                    'unit' => 'L',
                                    'machines' => $groupMachines->map(fn ($machine) => [
                                        'name' => $machine->name.' ('.$machine->control_no.')',
                                        'values' => collect($rows)->map(fn ($row) => array_key_exists($machine->id, $row['machines'])
                                            ? $row['machines'][$machine->id] / 100 : null)->all(),
                                    ])->values()->all(),
                                ];
                                $hasFuelValues = collect($fuelChart['machines'])->contains(
                                    fn ($machine) => collect($machine['values'])->contains(fn ($value) => $value !== null)
                                );
                            @endphp
                            @include('components.machine-usage-chart', [
                                'title' => $title,
                                'description' => 'Litres used by each machine. Gaps indicate missing quantities. Select a machine in the legend to hide or show it.',
                                'chartData' => $fuelChart,
                                'hasValues' => $hasFuelValues,
                            ])
                        @endif
                    @endforeach
                @endif
                <div class="d-md-none fuel-mobile-records">
                    @foreach($rows as $row)
                        <div class="card mb-2">
                            <div class="card-header d-flex justify-content-between align-items-center py-2">
                                <div>
                                    <strong>{{ $row['date'] }}</strong>
                                    @unless($row['day'])
                                        <small class="text-muted d-block">No record · Balance: {{ $row['balance'] === null ? '—' : $fmt($row['balance']) }} L</small>
                                    @endunless
                                </div>
                                @if(auth()->user()->canEditRecords())
                                    <a class="btn btn-sm p-0 border-0 bg-transparent {{ $row['day'] ? 'text-warning' : 'text-primary' }}" href="{{ route('fuel.edit', ['plant_id' => $plant, 'date' => $row['date']]) }}" title="{{ $row['day'] ? 'Edit' : 'Add' }}" aria-label="{{ $row['day'] ? 'Edit' : 'Add' }} fuel record for {{ $row['date'] }}">
                                        <i class="bi {{ $row['day'] ? 'bi-pencil-square' : 'bi-plus-square' }} fs-5" aria-hidden="true"></i>
                                    </a>
                                @endif
                            </div>
                            @if($row['day'])
                            <div class="card-body py-2">
                                <div class="d-flex justify-content-between gap-2"><span>In</span><span>{{ $row['day'] && $row['day']->received !== null ? number_format((float) $row['day']->received, 2) : '—' }}</span></div>
                                @foreach($machines as $machine)
                                    <div class="d-flex justify-content-between gap-2">
                                        <span>{{ $machine->name }} <small class="text-muted">({{ $machine->control_no }})</small></span>
                                        <span class="text-end text-nowrap">{{ array_key_exists($machine->id, $row['machines']) ? $fmt($row['machines'][$machine->id]).' L' : '—' }}</span>
                                    </div>
                                @endforeach
                                <div class="d-flex justify-content-between gap-2">
                                    <span>Others</span>
                                    @if($row['others']->isNotEmpty())
                                        <button class="btn btn-link btn-sm p-0" type="button" data-bs-toggle="modal" data-bs-target="#others{{ $loop->index }}">{{ number_format($row['others']->sum('quantity'), 2) }}</button>
                                    @else
                                        <span>—</span>
                                    @endif
                                </div>
                                <div class="d-flex justify-content-between gap-2"><span>Total out</span><span>{{ $row['day'] ? $fmt($row['out']) : '—' }}</span></div>
                                <div class="d-flex justify-content-between gap-2 fw-bold border-top mt-1 pt-1"><span>Balance</span><span>{{ $row['balance'] === null ? '—' : $fmt($row['balance']) }}</span></div>
                            </div>
                            @endif
                        </div>
                    @endforeach
                    <div class="card border-warning mb-3">
                        <div class="card-header bg-warning-subtle fw-bold">Monthly totals</div>
                        <div class="card-body py-2">
                            <div class="d-flex justify-content-between gap-2"><span>In</span><span>{{ $fmt($totals['received']) }}</span></div>
                            @foreach($machines as $machine)
                                <div class="d-flex justify-content-between gap-2"><span>{{ $machine->name }} <small class="text-muted">({{ $machine->control_no }})</small></span><span class="text-end text-nowrap">{{ $fmt($totals['machines'][$machine->id] ?? 0) }} L</span></div>
                            @endforeach
                            <div class="d-flex justify-content-between gap-2"><span>Others</span><span>{{ $fmt($totals['others']) }}</span></div>
                            <div class="d-flex justify-content-between gap-2"><span>Total out</span><span>{{ $fmt($totals['out']) }}</span></div>
                            <div class="d-flex justify-content-between gap-2 fw-bold border-top mt-1 pt-1"><span>Closing balance</span><span>{{ $balance === null ? '—' : $fmt($balance) }}</span></div>
                        </div>
                    </div>
                </div>
                <div class="table-responsive record-table-scroll d-none d-md-block" tabindex="0" role="region" aria-label="Monthly fuel records">
                    <table class="table table-sm table-bordered table-hover align-middle text-end">
                        <thead class="table-success">
                            <tr>
                                <th rowspan="2" class="text-start fw-normal">Date</th>
                                <th rowspan="2" class="fw-normal">In</th>
                                <th colspan="{{ $machines->count() + 2 }}" class="text-center fw-normal">Out</th>
                                <th rowspan="2" class="fw-normal">Balance</th>
                                @if(auth()->user()->canEditRecords())
                                    <th rowspan="2" class="fw-normal text-center">Action</th>
                                @endif
                            </tr>
                            <tr>
                                @foreach($machines as $machine)
                                    <th class="fw-normal">{{ $machine->name }}
                                        <br>
                                        <small>{{ $machine->control_no }}</small>
                                    </th>
                                @endforeach
                                <th class="fw-normal">Others</th>
                                <th class="fw-normal">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rows as $row)
                                <tr>
                                    <td class="text-start text-nowrap">{{ $row['date'] }}</td>
                                    <td>{{ $row['day'] && $row['day']->received !== null ? number_format((float) $row['day']->received, 2) : '' }}</td>
                                    @foreach($machines as $machine)
                                        <td>
                                            {{ array_key_exists($machine->id, $row['machines']) ? $fmt($row['machines'][$machine->id]).' L' : '—' }}
                                        </td>
                                    @endforeach
                                    <td>
                                        @if($row['others']->isNotEmpty())
                                            <button class="btn btn-link btn-sm p-0" type="button" data-bs-toggle="modal" data-bs-target="#others{{ $loop->index }}">
                                                {{ number_format($row['others']->sum('quantity'), 2) }}
                                            </button>
                                        @endif
                                    </td>
                                    <td>{{ $row['day'] ? $fmt($row['out']) : '' }}</td>
                                    <td>{{ $row['balance'] === null ? '—' : $fmt($row['balance']) }}</td>
                                    @if(auth()->user()->canEditRecords())
                                        <td class="text-center">
                                            <a class="btn btn-sm p-0 border-0 bg-transparent {{ $row['day'] ? 'text-warning' : 'text-primary' }}" href="{{ route('fuel.edit', ['plant_id' => $plant, 'date' => $row['date']]) }}" title="{{ $row['day'] ? 'Edit' : 'Add' }}" aria-label="{{ $row['day'] ? 'Edit' : 'Add' }} fuel record for {{ $row['date'] }}">
                                                <i class="bi {{ $row['day'] ? 'bi-pencil-square' : 'bi-plus-square' }} fs-5" aria-hidden="true"></i>
                                            </a>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="table-warning fw-bold">
                            <tr>
                                <td class="text-start">Total</td>
                                <td>{{ $fmt($totals['received']) }}</td>
                                @foreach($machines as $machine)
                                    <td>{{ $fmt($totals['machines'][$machine->id] ?? 0) }} L</td>
                                @endforeach
                                <td>{{ $fmt($totals['others']) }}</td>
                                <td>{{ $fmt($totals['out']) }}</td>
                                <td>{{ $balance === null ? '—' : $fmt($balance) }}</td>
                                @if(auth()->user()->canEditRecords())
                                    <td></td>
                                @endif
                            </tr>
                        </tfoot>
                    </table>
                </div>
                @foreach($rows as $row)
                    @if($row['others']->isNotEmpty())
                        <div class="modal fade" id="others{{ $loop->index }}" tabindex="-1" aria-hidden="true">
                            <div class="modal-dialog modal-lg">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Other usage — {{ $row['date'] }}</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close">
                                        </button>
                                    </div>
                                    <div class="modal-body">
                                        <div class="d-md-none">
                                            @foreach($row['others'] as $other)
                                                <div class="border rounded p-2 mb-2">
                                                    <div class="d-flex justify-content-between gap-2"><strong>{{ $other->purpose }}</strong><strong>{{ number_format((float) $other->quantity, 2) }} L</strong></div>
                                                    <div>Car number: {{ $other->car_number ?: '—' }}</div>
                                                    <div class="text-break">Note: {{ $other->note ?: '—' }}</div>
                                                </div>
                                            @endforeach
                                        </div>
                                        <div class="table-responsive d-none d-md-block">
                                            <table class="table table-bordered">
                                                <thead>
                                                    <tr>
                                                        <th>Purpose</th>
                                                        <th>Car number</th>
                                                        <th>Litres</th>
                                                        <th>Note</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($row['others'] as $other)
                                                        <tr>
                                                            <td>{{ $other->purpose }}</td>
                                                            <td>{{ $other->car_number ?: '—' }}</td>
                                                            <td>{{ number_format((float) $other->quantity, 2) }}</td>
                                                            <td>{{ $other->note ?: '—' }}</td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endif
                @endforeach
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    @if($machines->isNotEmpty())
        @vite('resources/js/machine-usage-chart.js')
    @endif
@endpush
