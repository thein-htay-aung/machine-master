@extends('layouts.app')

@section('content')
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
                    <div class="table-responsive record-table-scroll" tabindex="0" role="region" aria-label="Monthly meter readings">
                        <table class="table table-sm table-bordered table-hover align-middle text-end">
                            <thead class="table-success" style="font-size: 0.875rem;">
                                <tr>
                                    <th rowspan="2" class="text-start fw-normal">Date</th>
                                    @foreach($meters as $meter)
                                        <th colspan="2" class="text-center fw-normal">
                                            {{ $meter->name }} ({{ $meter->control_no }})
                                        </th>
                                    @endforeach
                                    @if(auth()->user()->canEditRecords())
                                        <th rowspan="2" class="fw-normal text-center">Action</th>
                                    @endif
                                </tr>
                                <tr>
                                    @foreach($meters as $meter)
                                        <th class="fw-normal">Reading</th>
                                        <th class="fw-normal">{{ $meter->type === 'oltc' ? 'Operations' : 'Hours' }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @for($date = $start->copy(); $date->lte($end); $date->addDay())
                                    @php($key = $date->toDateString())
                                    <tr>
                                        <td class="text-start text-nowrap">{{ $key }}</td>
                                        @foreach($meters as $meter)
                                            @php($entry = $rows[$key][$meter->id] ?? null)
                                            <td>{{ $entry ? number_format((float) $entry['reading'], $meter->type === 'oltc' ? 0 : 2) : '—' }}</td>
                                            <td>
                                                {{ $entry && $entry['difference'] !== null ? number_format($entry['difference'], $meter->type === 'oltc' ? 0 : 2) : '—' }}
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
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
