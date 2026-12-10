@extends('layouts.app')

@section('content')
    <div class="container px-2 px-md-3">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white py-2 d-flex justify-content-between align-items-center gap-2">
                <h5 class="my-2">Meter readings - {{ \App\Models\Plant::find($plant)?->name }} - {{ $date }}</h5>
                <a href="{{ route('meters.index', ['plant_id' => $plant, 'month' => max('2026-01', substr($date, 0, 7))]) }}" class="btn btn-sm btn-light text-nowrap">
                    <span aria-hidden="true">&larr;</span> Back to List
                </a>
            </div>
            <div class="card-body p-3 p-md-4">
                @if($errors->any())
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <p class="small text-muted mb-4">Enter the reading shown on each display. Leave a field blank when no reading is available. Clearing a saved reading removes it.</p>
                <form method="POST" action="{{ route('meters.save') }}">
                    @csrf
                    <input type="hidden" name="plant_id" value="{{ $plant }}">
                    <input type="hidden" name="date" value="{{ $date }}">
                    @foreach(\App\Support\MachineChartGroups::LABELS + ['other' => 'Other machines'] as $groupKey => $heading)
                        @php($group = $meters->filter(fn ($meter) => \App\Support\MachineChartGroups::forMachine($meter) === $groupKey))
                        @if($group->isNotEmpty())
                            <div class="mb-4">
                                <h6 class="mb-1">{{ $heading }}</h6>
                                <p class="small text-muted">Enter the reading shown on the machine's display.</p>
                                <div class="row g-3">
                                    @foreach($group as $meter)
                                        <div class="col-12 col-sm-6 col-lg-4">
                                            <div class="border rounded p-3 h-100">
                                                <label class="form-label fw-semibold mb-0" for="reading-{{ $meter->id }}">{{ $meter->name }}</label>
                                                <div class="small text-muted mb-2">{{ $meter->control_no }}</div>
                                                <div class="input-group">
                                                    <input class="form-control" id="reading-{{ $meter->id }}" type="number"
                                                        inputmode="{{ in_array($meter->type, ['kwh', 'mwh']) ? 'decimal' : 'numeric' }}" min="0" max="9999999999999"
                                                        step="{{ in_array($meter->type, ['kwh', 'mwh']) ? '0.01' : '1' }}"
                                                        name="readings[{{ $meter->id }}]"
                                                        value="{{ preg_replace('/\.0+$/', '', (string) old('readings.'.$meter->id, $values[$meter->id] ?? '')) }}">
                                                    <span class="input-group-text">{{ \App\Support\MeterUnits::symbol($meter->type) }}</span>
                                                </div>
                                                @if($savedReadings->get($meter->id)?->updated_at)
                                                    <div class="small text-muted mt-2">Last saved: {{ \Carbon\Carbon::parse($savedReadings->get($meter->id)->updated_at)->format('d M Y, H:i') }} by {{ $savedReadings->get($meter->id)->updated_by_name ?? 'User unavailable' }}</div>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    @endforeach
                    @if($meters->isEmpty())
                        <div class="alert alert-info">No meters are selected. Use Meter setup first.</div>
                    @endif
                    <div class="d-grid d-sm-flex gap-2 mt-4 pt-3 border-top">
                        @if($meters->isNotEmpty())
                            <button class="btn btn-primary">Save readings</button>
                        @endif
                        <a class="btn btn-secondary" href="{{ route('meters.index', ['plant_id' => $plant, 'month' => max('2026-01', substr($date, 0, 7))]) }}">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
