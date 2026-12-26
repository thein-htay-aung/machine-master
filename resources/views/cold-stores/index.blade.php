@extends('layouts.app')

@section('content')
    <style>
        .cold-dashboard {
            max-width: 1440px;
        }

        .cold-header {
            background: linear-gradient(120deg, #10354a, #155b70);
            border-radius: 1rem;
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
            min-width: 210px;
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.18);
            border-radius: 0.8rem;
        }

        .cold-plc-indicator {
            width: 0.6rem;
            height: 0.6rem;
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
            border: 1px solid #e1e8ed;
            border-radius: 0.9rem;
            box-shadow: 0 0.25rem 0.8rem rgba(23, 49, 65, 0.05);
        }

        .cold-card-heading {
            color: #1a3544;
            font-size: 1rem;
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
            color: #123746;
            font-size: clamp(2.1rem, 4vw, 2.8rem);
            font-weight: 700;
            letter-spacing: -0.04em;
            line-height: 1.1;
        }

        .cold-temperature-unit {
            color: #667c87;
            font-size: 1rem;
            font-weight: 600;
        }

        .cold-equipment {
            border-top: 1px solid #e8eef1;
        }

        .cold-equipment-name {
            color: #516874;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .cold-signal {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            border-radius: 0.4rem;
            padding: 0.35rem 0.5rem;
            font-size: 0.75rem;
            font-weight: 600;
            line-height: 1.2;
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
                        <a href="{{ route('cold-stores.index', ['date' => $selectedDate]) }}" class="btn btn-sm btn-outline-light py-0 px-1" aria-label="Refresh cold store dashboard" title="Refresh">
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

                            <div class="my-3">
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
                                @endphp
                                <div class="cold-equipment pt-3 mt-3">
                                    <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                                        <span class="cold-equipment-name">{{ $group['label'] ? 'Equipment '.$group['label'] : 'Equipment' }}</span>
                                        @if(!$equipment)
                                            <span class="small text-muted">No status received</span>
                                        @endif
                                    </div>
                                    <div class="d-flex flex-wrap gap-1">
                                        @foreach(['compressor' => 'Compressor', 'condenser' => 'Condenser', 'evaporator' => 'Evaporator', 'defrost' => 'Defrost', 'alarm' => 'Alarm'] as $signal => $label)
                                            @php
                                                $value = $equipmentCurrent ? $equipment?->$signal : null;
                                                $state = $value === null ? 'Unknown' : ((bool) $value ? 'ON' : 'OFF');
                                                $color = $value === null ? 'cold-signal-unknown' : ((bool) $value ? 'cold-signal-on' : 'cold-signal-off');
                                                $icon = $value === null ? 'bi-question-circle' : ((bool) $value ? ($signal === 'alarm' ? 'bi-exclamation-triangle-fill' : 'bi-check-circle-fill') : 'bi-dash-circle');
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
                    <p class="small text-muted mb-0">Select a date to view readings for each cold store.</p>
                </div>
                <form method="GET" action="{{ route('cold-stores.index') }}" class="cold-history-form d-flex align-items-end gap-2">
                    <div>
                        <label for="history-date" class="form-label small">Date</label>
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
                        <p class="small text-muted mb-0 mt-2">Hourly averages. Gaps indicate hours without readings. Select a legend item to hide or show a store.</p>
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
