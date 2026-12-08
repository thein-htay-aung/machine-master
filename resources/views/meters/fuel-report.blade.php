@extends('layouts.app')

@section('content')
    <div class="container-fluid px-2 px-md-3">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white py-2 d-flex justify-content-between align-items-center gap-2">
                <h5 class="my-2">Monthly machine fuel report</h5>
                <a href="{{ route('meters.index', ['plant_id' => $plant, 'month' => $month]) }}" class="btn btn-sm btn-light text-nowrap">
                    <span aria-hidden="true">&larr;</span> Back to List
                </a>
            </div>
            <div class="card-body">
                <form method="GET" class="row g-2 align-items-end mb-4">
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
                    <div class="col-12 col-md-auto">
                        <button class="btn btn-primary w-100">Show report</button>
                    </div>
                </form>

                @if($machines->isEmpty())
                    <div class="alert alert-info">
                        Select a generator or boiler in both Fuel setup and Meter setup to view its report.
                    </div>
                @else
                    @php
                        $chartData = [
                            'labels' => array_keys($rows),
                            'machines' => $machines->map(fn ($machine) => [
                                'name' => $machine->name.' ('.$machine->control_no.')',
                                'rates' => collect($rows)->map(fn ($entries) => $entries[$machine->id]['rate'])->values()->all(),
                            ])->values()->all(),
                        ];
                        $hasDailyRates = collect($rows)->contains(fn ($entries) => collect($entries)->contains(fn ($entry) => $entry['rate'] !== null));
                    @endphp

                    <div class="row g-3 mb-4">
                        @foreach($machines as $machine)
                            @php($summary = $summaries[$machine->id])
                            <div class="col-12 col-sm-6 col-xl-3">
                                <div class="card border h-100">
                                    <div class="card-body p-3">
                                        <div class="small text-muted">{{ $machine->name }} ({{ $machine->control_no }})</div>
                                        <div class="fs-5 fw-semibold mt-1">
                                            {{ $summary['rate'] !== null ? number_format($summary['rate'], 2).' L/h' : '—' }}
                                        </div>
                                        <div class="small text-muted">Monthly fuel rate</div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="card border mb-4">
                        <div class="card-body">
                            <h6 class="mb-1">Daily fuel rate</h6>
                            <p class="small text-muted mb-3">Fuel used per running hour (L/h). Gaps indicate missing or unavailable daily rates.</p>
                            @unless($hasDailyRates)
                                <p class="text-muted small mb-3">No daily rates are available for this month.</p>
                            @endunless
                            <div style="position: relative; height: 320px;">
                                <canvas id="fuel-rate-chart" data-chart="{{ json_encode($chartData) }}" role="img" aria-label="Daily fuel rate by machine. Values are also available in the table below."></canvas>
                            </div>
                        </div>
                    </div>
                    <p class="small text-muted">
                        Totals add the hours and fuel shown for the selected month; the total rate is fuel divided by hours.
                        Missing records make totals incomplete, and a meter difference can include time from an earlier month.
                        Daily rates require readings on consecutive days and positive running hours.
                    </p>

                    <div class="table-responsive">
                        <table class="table table-sm table-bordered table-hover align-middle text-end mb-0">
                            <thead class="table-success" style="font-size: 0.875rem;">
                                <tr>
                                    <th scope="col" rowspan="2" class="fw-normal text-start align-middle">Date</th>
                                    @foreach($machines as $machine)
                                        <th scope="colgroup" colspan="3" class="fw-normal text-center">
                                            {{ $machine->name }}<br>
                                            <small>{{ $machine->control_no }}</small>
                                        </th>
                                    @endforeach
                                </tr>
                                <tr>
                                    @foreach($machines as $machine)
                                        <th scope="col" class="fw-normal text-nowrap">Hours</th>
                                        <th scope="col" class="fw-normal text-nowrap">Fuel (L)</th>
                                        <th scope="col" class="fw-normal text-nowrap">Rate (L/h)</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($rows as $date => $entries)
                                    <tr>
                                        <td class="text-start text-nowrap">{{ $date }}</td>
                                        @foreach($machines as $machine)
                                            @php($entry = $entries[$machine->id])
                                            <td>
                                                {{ $entry['hours'] !== null ? number_format($entry['hours'], 2) : '—' }}
                                            </td>
                                            <td>{{ $entry['fuel'] !== null ? number_format((float) $entry['fuel'], 2) : '—' }}</td>
                                            <td>{{ $entry['rate'] !== null ? number_format($entry['rate'], 2) : '—' }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="table-warning">
                                <tr>
                                    <th scope="row" class="text-start">Monthly total</th>
                                    @foreach($machines as $machine)
                                        @php($summary = $summaries[$machine->id])
                                        <td>{{ $summary['hours'] !== null ? number_format($summary['hours'] / 100, 2) : '—' }}</td>
                                        <td>{{ number_format($summary['fuel'] / 100, 2) }}</td>
                                        <td>{{ $summary['rate'] !== null ? number_format($summary['rate'], 2) : '—' }}</td>
                                    @endforeach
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
    @if($machines->isNotEmpty())
        @vite('resources/js/fuel-rate-chart.js')
    @endif
@endpush
