@extends('layouts.app')

@section('content')
    <style>
        .cold-store-page { max-width: 1440px; }
        .cold-store-hero { overflow: hidden; position: relative; background: linear-gradient(120deg, #082f49 0%, #0c4a6e 52%, #0369a1 100%); border-radius: 1.25rem; color: #fff; }
        .cold-store-hero::after { content: ''; position: absolute; width: 18rem; height: 18rem; right: -6rem; top: -11rem; border: 2.5rem solid rgba(186, 230, 253, .12); border-radius: 50%; }
        .cold-store-hero .hero-content { position: relative; z-index: 1; }
        .cold-store-kicker { color: #bae6fd; font-size: .72rem; font-weight: 700; letter-spacing: .09em; text-transform: uppercase; }
        .cold-store-refresh { color: #e0f2fe; border: 1px solid rgba(224, 242, 254, .4); border-radius: .45rem; padding: .15rem .35rem; line-height: 1; }
        .cold-store-refresh:hover, .cold-store-refresh:focus { color: #fff; background: rgba(255, 255, 255, .14); border-color: rgba(255, 255, 255, .7); }
        .cold-store-stat { min-width: 112px; background: rgba(255, 255, 255, .11); border: 1px solid rgba(255, 255, 255, .16); border-radius: .85rem; backdrop-filter: blur(8px); }
        .cold-store-card { border: 1px solid #e7eef5; border-radius: 1rem; box-shadow: 0 .35rem 1.2rem rgba(15, 23, 42, .055); transition: transform .2s ease, box-shadow .2s ease; }
        .cold-store-card:hover { transform: translateY(-3px); box-shadow: 0 .85rem 1.75rem rgba(15, 23, 42, .11); }
        .cold-store-icon { width: 2.8rem; height: 2.8rem; display: inline-flex; align-items: center; justify-content: center; border-radius: .8rem; background: #e0f2fe; color: #0284c7; font-size: 1.35rem; }
        .cold-store-value { color: #0f172a; font-size: clamp(2.25rem, 5vw, 3.1rem); font-weight: 700; letter-spacing: -.065em; line-height: 1; }
        .cold-store-unit { color: #64748b; font-size: 1rem; font-weight: 600; letter-spacing: 0; }
        .cold-store-updated { color: #64748b; font-size: .78rem; }
        .cold-status-red { background-color: #f6dfe1; color: #873944; }
        @media (max-width: 575.98px) { .cold-store-hero { border-radius: 1rem; } .cold-store-stat { min-width: 0; flex: 1; } }
    </style>

    <div class="container-fluid cold-store-page px-2 px-sm-3 py-2">
        <section class="cold-store-hero p-3 p-md-4 mb-4">
            <div class="hero-content d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-4">
                <div>
                    <div class="cold-store-kicker mb-2 d-flex align-items-center gap-2">
                        <span><i class="bi bi-snow2 me-1" aria-hidden="true"></i>Temperature monitoring</span>
                        <a href="{{ route('cold-stores.index', ['date' => $selectedDate]) }}" class="cold-store-refresh" aria-label="Refresh cold store temperatures" title="Refresh">
                            <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
                        </a>
                    </div>
                    <h1 class="h3 fw-semibold mb-1">Cold Stores</h1>
                    <p class="mb-0 text-white-50">Latest temperatures and equipment status, refreshed every minute.</p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <div class="cold-store-stat px-3 py-2">
                        <div class="small text-white-50">PLC status</div>
                        <div class="fs-5 fw-semibold {{ $plcOnline ? 'text-success-emphasis' : 'text-danger-emphasis' }}">
                            <span class="badge {{ $plcOnline ? 'bg-success' : 'cold-status-red' }}">
                                <i class="bi {{ $plcOnline ? 'bi-check-circle-fill' : 'bi-dash-circle' }}" aria-hidden="true"></i>
                                {{ $plcOnline ? 'Online' : 'Offline' }}
                            </span>
                        </div>
                        @if($plcLastReceivedAt)
                            <div class="small text-white-50">Last received {{ $plcLastReceivedAt->format('d M Y, H:i') }}</div>
                        @endif
                    </div>
                </div>
            </div>
        </section>

        <div class="row g-3">
            @foreach($stores as $key => $name)
                @php
                    $reading = $latestTemperatures->get($key);
                    $groups = collect($equipmentGroups)->filter(fn ($group) => $group['store'] === $key);
                @endphp
                <div class="col-12 col-sm-6 col-xl-4">
                    <article class="card cold-store-card h-100 border-0">
                        <div class="card-body p-3 p-md-4 d-flex flex-column">
                            <div class="d-flex justify-content-between align-items-start gap-3">
                                <div class="min-w-0">
                                    <h2 class="h5 mb-1 text-truncate">{{ $name }}</h2>
                                </div>
                                <span class="cold-store-icon flex-shrink-0">
                                    <i class="bi bi-thermometer-snow" aria-hidden="true"></i>
                                </span>
                            </div>

                            @if($reading)
                                <div class="mt-4 mb-4">
                                    <span class="cold-store-value">{{ number_format($reading->temperature, 1) }}</span>
                                    <span class="cold-store-unit ms-1">&deg;C</span>
                                </div>
                                <div class="cold-store-updated">
                                    <i class="bi bi-clock-history me-1" aria-hidden="true"></i>
                                    {{ $reading->recorded_at->format('d M Y, h:i A') }}
                                </div>
                            @else
                                <div class="mt-4 mb-4 text-secondary">
                                    <div class="fs-5 fw-semibold">No reading yet</div>
                                    <div class="small mt-1">Waiting for this sensor to report.</div>
                                </div>
                            @endif
                            @foreach($groups as $groupKey => $group)
                                @php
                                    $equipment = $equipmentStatuses->get($groupKey);
                                    $equipmentTime = $equipment ? \Carbon\Carbon::parse($equipment->recorded_at) : null;
                                    $equipmentCurrent = $plcOnline && $equipmentTime && $equipmentTime->betweenIncluded(now()->subMinutes(3), now());
                                @endphp
                                <div class="border-top mt-3 pt-3">
                                    <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                                        <span class="fw-semibold small">{{ $group['label'] ? 'Equipment '.$group['label'] : 'Equipment' }}</span>
                                        @if(!$equipment)
                                            <span class="small text-muted">No status received</span>
                                        @endif
                                    </div>
                                    <div class="d-flex flex-wrap gap-1">
                                        @foreach(['compressor' => 'Compressor', 'condenser' => 'Condenser', 'evaporator' => 'Evaporator', 'defrost' => 'Defrost', 'alarm' => 'Alarm'] as $signal => $label)
                                            @php
                                                $value = $equipmentCurrent ? $equipment?->$signal : null;
                                                $badge = $value === null
                                                    ? 'bg-secondary'
                                                    : ((bool) $value ? 'bg-success' : 'cold-status-red');
                                                $state = $value === null ? 'Unknown' : ((bool) $value ? 'ON' : 'OFF');
                                                $icon = $value === null ? 'bi-question-circle' : ((bool) $value ? ($signal === 'alarm' ? 'bi-exclamation-triangle-fill' : 'bi-check-circle-fill') : 'bi-dash-circle');
                                            @endphp
                                            <span class="badge {{ $badge }}" aria-label="{{ $label }}: {{ $state }}" title="{{ $label }}: {{ $state }}">
                                                {{ $label }} <i class="bi {{ $icon }}" aria-hidden="true"></i>
                                            </span>
                                        @endforeach
                                    </div>
                                    @if($equipmentTime)
                                        <div class="cold-store-updated mt-2">Status updated {{ $equipmentTime->format('d M Y, h:i A') }}</div>
                                    @endif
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
                    <h2 id="history-heading" class="h4 mb-1">Temperature history</h2>
                    <p class="text-secondary mb-0">Select a date to view readings for each cold store.</p>
                </div>
                <form method="GET" action="{{ route('cold-stores.index') }}" class="d-flex align-items-end gap-2">
                    <div>
                        <label for="history-date" class="form-label">Date</label>
                        <input id="history-date" class="form-control" type="date" name="date" value="{{ $selectedDate }}" required>
                    </div>
                    <button class="btn btn-primary" type="submit">Show</button>
                </form>
            </div>
            <article class="card cold-store-card">
                <div class="card-body">
                    @if($hourly->isEmpty())
                        <p class="text-secondary mb-0 py-4">No readings for this date.</p>
                    @else
                        <div style="height: 380px">
                            <canvas id="cold-store-chart" role="img" aria-label="Hourly average temperatures for {{ $selectedDate }}"
                                data-chart="{{ json_encode(['stores' => $stores, 'hourly' => $hourly]) }}"></canvas>
                        </div>
                        <p class="small text-secondary mb-0 mt-2">Hourly averages. Gaps indicate hours without readings. Select a legend item to hide or show a store.</p>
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


