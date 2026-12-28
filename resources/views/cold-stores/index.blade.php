@extends('layouts.app')

@section('content')
    <style>
        .cold-dashboard {
            max-width: 1440px;
            color: #213b4a;
        }

        .cold-header {
            background: linear-gradient(115deg, #102f43 0%, #145166 70%, #1b6975 100%);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 1.1rem;
            box-shadow: 0 0.5rem 1.25rem rgba(16, 47, 67, 0.12);
            color: #fff;
        }

        .cold-kicker {
            color: #bde6ef;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .cold-plc {
            min-width: 225px;
            background: rgba(4, 27, 42, 0.24);
            border: 1px solid rgba(255, 255, 255, 0.18);
            border-radius: 0.8rem;
        }

        .cold-plc-indicator {
            width: 0.65rem;
            height: 0.65rem;
            border-radius: 50%;
            display: inline-block;
        }

        .cold-plc-indicator.is-online {
            background: #86efac;
        }

        .cold-plc-indicator.is-offline {
            background: #fda4af;
        }

        .cold-card {
            overflow: hidden;
            border: 1px solid #dce8ec;
            border-radius: 1rem;
            box-shadow: 0 0.3rem 1rem rgba(23, 49, 65, 0.06);
        }

        .cold-card-heading {
            color: #18394a;
            font-size: 1.02rem;
            line-height: 1.4;
        }

        .cold-card-icon {
            width: 2.5rem;
            height: 2.5rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #167185;
            background: #e6f4f5;
            border-radius: 0.7rem;
            flex-shrink: 0;
        }

        .cold-temperature {
            color: #103c50;
            font-size: clamp(2.25rem, 4vw, 3rem);
            font-weight: 700;
            letter-spacing: -0.04em;
            line-height: 1.1;
        }

        .cold-temperature-unit {
            color: #667c87;
            font-size: 1rem;
            font-weight: 600;
        }

        .cold-temperature-panel {
            background: #f2f8f9;
            border: 1px solid #e3eff1;
            border-radius: 0.75rem;
        }

        .cold-equipment {
            border-top: 1px solid #e6edf0;
        }

        .cold-equipment-name {
            color: #516874;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .cold-power {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            color: #516874;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .cold-power-lamp {
            width: 0.75rem;
            height: 0.75rem;
            display: inline-block;
            border: 2px solid #fff;
            border-radius: 50%;
            box-shadow: 0 0 0 1px rgba(48, 74, 87, 0.16);
        }

        .cold-power-lamp.is-on { background: #21865a; }
        .cold-power-lamp.is-off { background: #c9757f; }
        .cold-power-lamp.is-unknown { background: #aab5ba; }

        .cold-signal {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            min-width: 0;
            border-radius: 0.5rem;
            padding: 0.5rem 0.6rem;
            font-size: 0.76rem;
            font-weight: 600;
            line-height: 1.2;
        }

        .cold-signal-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.35rem;
        }

        .cold-signal i {
            flex-shrink: 0;
        }

        .cold-legend {
            color: #657985;
            font-size: 0.75rem;
        }

        .cold-legend i {
            font-size: 0.8rem;
        }

        .cold-legend-on { color: #176b46; }
        .cold-legend-off { color: #a84c58; }
        .cold-legend-unknown { color: #6e7e87; }

        .equipment-history-filter {
            background: #f5f9fa;
            border: 1px solid #e3edef;
            border-radius: 0.75rem;
        }

        .equipment-history-filter .form-label {
            color: #506875;
            font-weight: 600;
        }

        .equipment-total {
            background: #f8fbfb;
            border: 1px solid #e3edef;
            border-radius: 0.6rem;
            color: #365665;
            font-size: 0.8rem;
            padding: 0.65rem 0.75rem;
        }

        .equipment-total strong {
            color: #153f51;
        }

        .equipment-timeline {
            border: 1px solid #e6eef1;
            border-radius: 0.75rem;
            padding: 1rem;
        }

        .equipment-timeline-chart {
            height: 300px;
        }

        .equipment-history-empty {
            background: #f8fbfb;
            border: 1px dashed #dbe8eb;
            border-radius: 0.75rem;
        }

        .cold-signal-on {
            background: #d9f4e4;
            color: #176b46;
        }

        .cold-signal-off {
            background: #f6dfe1;
            color: #873944;
        }

        .cold-signal-unknown {
            background: #edf1f3;
            color: #586c76;
        }

        @media (max-width: 575.98px) {
            .cold-plc {
                min-width: 0;
                width: 100%;
            }

            .cold-history-form {
                width: 100%;
            }

            .cold-history-form > div {
                min-width: 0;
                flex: 1;
            }

            .cold-history-form input {
                min-width: 0;
                width: 100%;
            }

            .cold-signal {
                font-size: 0.72rem;
                padding: 0.45rem 0.5rem;
            }

            .equipment-timeline {
                padding: 0.6rem 0.35rem;
            }

            .equipment-timeline-chart {
                height: 270px;
            }
        }
    </style>

    <div class="container-fluid cold-dashboard px-2 px-sm-3 py-2">
        <section class="cold-header p-3 p-md-4 mb-4">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                <div>
                    <div class="cold-kicker mb-2">
                        <i class="bi bi-snow2 me-1" aria-hidden="true"></i> Temperature monitoring
                    </div>
                    <h1 class="h3 fw-semibold mb-1">Cold Stores</h1>
                    <p class="small text-white-50 mb-0">Temperatures and equipment status update every minute.</p>
                </div>
                <div class="cold-plc px-3 py-2">
                    <div class="d-flex justify-content-between align-items-center gap-3">
                        <span class="small text-white-50">PLC status</span>
                        <a href="{{ route('cold-stores.index', ['date' => $selectedDate, 'equipment_group' => $selectedEquipmentGroup]) }}" class="btn btn-sm btn-outline-light py-0 px-1" aria-label="Refresh cold store dashboard" title="Refresh">
                            <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
                        </a>
                    </div>
                    <div class="fw-semibold mt-1">
                        <span class="cold-plc-indicator {{ $plcOnline ? 'is-online' : 'is-offline' }} me-1" aria-hidden="true"></span>
                        {{ $plcOnline ? 'Online' : 'Offline' }}
                    </div>
                    @if($plcLastReceivedAt)
                        <div class="small text-white-50 mt-1">Last received {{ $plcLastReceivedAt->format('d M Y, H:i') }}</div>
                    @endif
                </div>
            </div>
        </section>

        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
            <div>
                <h2 class="h5 mb-1">Current readings</h2>
                <p class="small text-muted mb-0">Temperature and equipment status by cold store</p>
            </div>
            <div class="cold-legend d-flex flex-wrap gap-3" aria-label="Status legend">
                <span><i class="bi bi-check-circle-fill cold-legend-on" aria-hidden="true"></i> On</span>
                <span><i class="bi bi-dash-circle cold-legend-off" aria-hidden="true"></i> Off</span>
                <span><i class="bi bi-question-circle cold-legend-unknown" aria-hidden="true"></i> Unknown</span>
            </div>
        </div>

        <div class="row g-3">
            @foreach($stores as $key => $name)
                @php
                    $reading = $latestTemperatures->get($key);
                    $groups = collect($equipmentGroups)->filter(fn ($group) => $group['store'] === $key);
                @endphp
                <div class="col-12 col-sm-6 col-xl-4">
                    <article class="card cold-card h-100">
                        <div class="card-body p-3 p-md-4">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <h3 class="cold-card-heading fw-semibold mb-0">{{ $name }}</h3>
                                <span class="cold-card-icon">
                                    <i class="bi bi-thermometer-snow" aria-hidden="true"></i>
                                </span>
                            </div>

                            <div class="cold-temperature-panel p-3 my-3">
                                <div class="small text-muted mb-1">Temperature</div>
                                @if($reading)
                                    <span class="cold-temperature">{{ number_format($reading->temperature, 1) }}</span>
                                    <span class="cold-temperature-unit ms-1">&deg;C</span>
                                @else
                                    <span class="text-muted">No reading yet</span>
                                @endif
                            </div>

                            @foreach($groups as $groupKey => $group)
                                @php
                                    $equipment = $equipmentStatuses->get($groupKey);
                                    $equipmentTime = $equipment ? \Carbon\Carbon::parse($equipment->recorded_at) : null;
                                    $equipmentCurrent = $plcOnline && $equipmentTime && $equipmentTime->betweenIncluded(now()->subMinutes(3), now());
                                    $power = $equipmentCurrent ? $equipment?->power : null;
                                    $powerState = $power === null ? 'Unknown' : ((bool) $power ? 'ON' : 'OFF');
                                    $powerClass = $power === null ? 'is-unknown' : ((bool) $power ? 'is-on' : 'is-off');
                                @endphp
                                <div class="cold-equipment pt-3 mt-3">
                                    <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                                        <span class="cold-equipment-name">{{ $group['label'] ? 'Equipment '.$group['label'] : 'Equipment' }}</span>
                                        <span class="cold-power" role="img" aria-label="Power: {{ $powerState }}" title="Power: {{ $powerState }}">
                                            Power <span class="cold-power-lamp {{ $powerClass }}" aria-hidden="true"></span>
                                        </span>
                                    </div>
                                    @if(!$equipment)
                                        <div class="small text-muted mb-2">No status received</div>
                                    @endif
                                    <div class="cold-signal-grid">
                                        @foreach(['compressor' => 'Compressor', 'condenser' => 'Condenser', 'evaporator' => 'Evaporator', 'defrost' => 'Defrost'] as $signal => $label)
                                            @php
                                                $value = $equipmentCurrent ? $equipment?->$signal : null;
                                                $state = $value === null ? 'Unknown' : ((bool) $value ? 'ON' : 'OFF');
                                                $color = $value === null ? 'cold-signal-unknown' : ((bool) $value ? 'cold-signal-on' : 'cold-signal-off');
                                                $icon = $value === null ? 'bi-question-circle' : ((bool) $value ? 'bi-check-circle-fill' : 'bi-dash-circle');
                                            @endphp
                                            <span class="cold-signal {{ $color }}" aria-label="{{ $label }}: {{ $state }}" title="{{ $label }}: {{ $state }}">
                                                {{ $label }} <i class="bi {{ $icon }}" aria-hidden="true"></i>
                                            </span>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </article>
                </div>
            @endforeach
        </div>

        <section class="mt-4" aria-labelledby="history-heading">
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
                <div>
                    <h2 id="history-heading" class="h5 mb-1">Temperature history</h2>
                </div>
                <form method="GET" action="{{ route('cold-stores.index') }}" class="cold-history-form d-flex align-items-end gap-2">
                    <input type="hidden" name="equipment_group" value="{{ $selectedEquipmentGroup }}">
                    <div>
                        <input id="history-date" class="form-control" type="date" name="date" value="{{ $selectedDate }}" required>
                    </div>
                    <button class="btn btn-primary" type="submit">Show</button>
                </form>
            </div>
            <article class="card cold-card">
                <div class="card-body p-3 p-md-4">
                    @if($hourly->isEmpty())
                        <p class="text-muted mb-0 py-4">No readings for this date.</p>
                    @else
                        <div style="height: 380px;">
                            <canvas id="cold-store-chart" role="img" aria-label="Hourly average temperatures for {{ $selectedDate }}"
                                data-chart="{{ json_encode(['stores' => $stores, 'hourly' => $hourly]) }}"></canvas>
                        </div>
                    @endif
                </div>
            </article>
        </section>

        <section class="mt-4" aria-labelledby="equipment-history-heading">
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
                <h2 id="equipment-history-heading" class="h5 mb-0">Equipment status</h2>
            </div>
            <article class="card cold-card">
                <div class="card-body p-3 p-md-4">
                    <form method="GET" action="{{ route('cold-stores.index') }}" class="equipment-history-filter p-3 mb-3">
                        <div class="row g-2 align-items-end">
                            <div class="col-12 col-md-6 col-lg-5">
                                <label for="equipment-history-group" class="form-label small">Equipment</label>
                                <select id="equipment-history-group" name="equipment_group" class="form-select">
                                    @foreach($equipmentGroups as $groupKey => $group)
                                        <option value="{{ $groupKey }}" @selected($selectedEquipmentGroup === $groupKey)>
                                            {{ $stores[$group['store']] ?? $group['store'] }}{{ $group['label'] ? ' - Equipment '.$group['label'] : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-8 col-md-4 col-lg-3">
                                <label for="equipment-history-date" class="form-label small">Date</label>
                                <input id="equipment-history-date" type="date" name="date" value="{{ $selectedDate }}" class="form-control w-100" style="min-width: 0;" required>
                            </div>
                            <div class="col-4 col-md-auto">
                                <button class="btn btn-primary w-100" type="submit">Show</button>
                            </div>
                        </div>
                    </form>
                    @if($equipmentHistory->isEmpty())
                        <div class="equipment-history-empty text-center text-muted py-4 px-3">
                            <i class="bi bi-bar-chart-line fs-4 d-block mb-2" aria-hidden="true"></i>
                            No equipment status records for this date.
                        </div>
                    @else
                        <div class="small fw-semibold text-muted mb-2">Estimated running hours</div>
                        <div class="row row-cols-2 row-cols-md-5 g-2 mb-3">
                            @foreach(['power' => 'Power', 'compressor' => 'Compressor', 'condenser' => 'Condenser', 'evaporator' => 'Evaporator', 'defrost' => 'Defrost'] as $signal => $label)
                                @php
                                    $total = $equipmentTotals[$signal];
                                @endphp
                                <div class="col">
                                    <div class="equipment-total h-100">
                                        {{ $label }} - <strong>{{ $total['covered_seconds'] ? number_format($total['on_seconds'] / 3600, 2).' h' : '-' }}</strong>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <div class="equipment-timeline">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-2 pt-1">
                                <span class="small fw-semibold">Status timeline</span>
                            </div>
                            <div class="equipment-timeline-chart">
                                <canvas id="cold-store-equipment-chart" role="img" aria-label="Five-minute equipment status snapshots for {{ $selectedDate }}"
                                    data-chart="{{ json_encode($equipmentChart) }}"></canvas>
                            </div>
                        </div>
                    @endif
                </div>
            </article>
        </section>
    </div>
@endsection

@push('scripts')
    @vite('resources/js/cold-store-chart.js')
    <script>
        setTimeout(function () {
            window.location.reload();
        }, 60000);
    </script>
@endpush
