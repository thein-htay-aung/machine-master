<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesPlantOptions;
use App\Support\MachineChartGroups;
use App\Support\MeterUnits;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MeterController extends Controller
{
    use ResolvesPlantOptions;

    private function plant(Request $request): int
    {
        $plants = $this->selectablePlants();
        $id = $request->input('plant_id', $plants->first()?->id);
        abort_unless($plants->contains('id', $id), 403);
        return (int) $id;
    }

    private function meters(int $plant)
    {
        return DB::table('machine_meters')->join('machines', 'machines.id', '=', 'machine_meters.machine_id')
            ->where('machines.plant_id', $plant)->orderBy('machines.name')->orderBy('machines.control_no')
            ->select('machines.id', 'machines.name', 'machines.control_no', 'machines.usage_group', 'machine_meters.type', 'machine_meters.active')->get();
    }

    private function month(Request $request): Carbon
    {
        $request->validate(['month' => 'nullable|date_format:Y-m|after_or_equal:2026-01']);
        return Carbon::createFromFormat('!Y-m', $request->input('month', now()->format('Y-m')));
    }

    public function index(Request $request)
    {
        $plant = $this->plant($request);
        $start = $this->month($request);
        $month = $start->format('Y-m');
        $end = $start->copy()->endOfMonth();
        $plants = $this->selectablePlants();
        $meters = $this->meters($plant)->where('active', true)
            ->sortBy(function ($meter) {
                $category = MachineChartGroups::forMachine($meter);

                return ($category === 'other' ? 'zzzz' : $category).'|'
                    .mb_strtolower($meter->name).'|'.mb_strtolower($meter->control_no);
            })->values();
        $readings = DB::table('machine_meter_readings')->whereIn('machine_id', $meters->pluck('id'))
            ->where('date', '<=', $end->toDateString())->orderBy('date')->get()->groupBy('machine_id');
        $rows = [];
        foreach ($meters as $meter) {
            $previous = null;
            foreach ($readings->get($meter->id, collect()) as $reading) {
                if ($reading->date >= $start->toDateString()) {
                    $rows[$reading->date][$meter->id] = [
                        'reading' => $reading->reading,
                        'difference' => $previous ? round((float) $reading->reading - (float) $previous->reading, 2) : null,
                        'previous_date' => $previous?->date,
                    ];
                }
                $previous = $reading;
            }
        }
        $totals = [];
        foreach ($rows as $dayRows) {
            foreach ($dayRows as $machineId => $entry) {
                if ($entry['difference'] !== null) {
                    $totals[$machineId] = ($totals[$machineId] ?? 0) + (int) round($entry['difference'] * 100);
                }
            }
        }
        return view('meters.index', compact('plant', 'plants', 'month', 'start', 'end', 'meters', 'rows', 'totals'));
    }

    public function setup(Request $request)
    {
        $plant = $this->plant($request);
        $machines = DB::table('machines')->where('plant_id', $plant)->orderBy('name')->orderBy('control_no')->get();
        $configured = $this->meters($plant)->keyBy('id');
        return view('meters.setup', compact('plant', 'machines', 'configured'));
    }

    public function saveSetup(Request $request)
    {
        $plant = $this->plant($request);
        $data = $request->validate([
            'types' => 'required|array',
            'types.*' => ['nullable', Rule::in(array_keys(MeterUnits::LABELS))],
            'categories' => 'array',
            'categories.*' => ['nullable', Rule::in(array_keys(MachineChartGroups::LABELS))],
        ]);
        $machineIds = DB::table('machines')->where('plant_id', $plant)->pluck('id')->all();
        foreach (array_keys($data['types']) as $id) abort_unless(in_array((int) $id, $machineIds, true), 422);
        foreach (array_keys($data['categories'] ?? []) as $id) {
            abort_unless(in_array((int) $id, $machineIds, true) && !empty($data['types'][$id]), 422);
        }
        foreach ($data['types'] as $id => $type) {
            if ($type && empty($data['categories'][$id])) {
                throw ValidationException::withMessages(["categories.$id" => 'Select a category for every active meter.']);
            }
        }
        DB::transaction(function () use ($data, $plant) {
            foreach ($data['types'] as $id => $type) {
                $existing = DB::table('machine_meters')->where('machine_id', $id)->first();
                if ($type && $existing && $existing->type !== $type && DB::table('machine_meter_readings')->where('machine_id', $id)->exists()) {
                    throw ValidationException::withMessages(['types' => 'A meter unit cannot be changed after readings have been recorded.']);
                }
                if ($type) {
                    DB::table('machine_meters')->updateOrInsert(['machine_id' => $id], ['type' => $type, 'active' => true]);
                    DB::table('machines')->where('id', $id)->where('plant_id', $plant)->update(['usage_group' => $data['categories'][$id]]);
                } elseif ($existing) {
                    DB::table('machine_meters')->where('machine_id', $id)->update(['active' => false]);
                }
            }
        });
        return redirect()->route('meters.index', ['plant_id' => $plant])->with('success', 'Meter setup saved.');
    }

    public function edit(Request $request)
    {
        $plant = $this->plant($request);
        $data = $request->validate(['date' => 'required|date_format:Y-m-d|after_or_equal:2025-12-31']);
        $date = $data['date'];
        $savedReadings = DB::table('machine_meter_readings')
            ->leftJoin('users', 'users.id', '=', 'machine_meter_readings.updated_by')
            ->whereIn('machine_meter_readings.machine_id', $this->meters($plant)->pluck('id'))
            ->where('machine_meter_readings.date', $date)
            ->select('machine_meter_readings.*', 'users.name as updated_by_name')
            ->get()->keyBy('machine_id');
        $values = $savedReadings->map(fn ($reading) => $reading->reading)->all();
        $meters = $this->meters($plant)->filter(fn ($meter) => $meter->active || array_key_exists($meter->id, $values));
        return view('meters.edit', compact('plant', 'date', 'meters', 'values', 'savedReadings'));
    }

    public function save(Request $request)
    {
        $plant = $this->plant($request);
        $data = $request->validate([
            'date' => 'required|date_format:Y-m-d|after_or_equal:2025-12-31',
            'readings' => 'required|array',
            'readings.*' => 'nullable|numeric|min:0|max:9999999999999|decimal:0,2',
        ]);
        $meters = $this->meters($plant)->keyBy('id');
        foreach ($data['readings'] as $id => $value) {
            abort_unless($meters->has((int) $id), 422);
            if ($value === null || $value === '') continue;
            if ($meters[$id]->type === 'oltc' && floor((float) $value) != (float) $value) {
                throw ValidationException::withMessages(["readings.$id" => 'Count readings must be whole numbers.']);
            }
            $before = DB::table('machine_meter_readings')->where('machine_id', $id)->where('date', '<', $data['date'])->orderByDesc('date')->value('reading');
            $after = DB::table('machine_meter_readings')->where('machine_id', $id)->where('date', '>', $data['date'])->orderBy('date')->value('reading');
            if (($before !== null && (float) $value < (float) $before) || ($after !== null && (float) $value > (float) $after)) {
                throw ValidationException::withMessages(["readings.$id" => $meters[$id]->name.' reading must be between the previous and next readings. Check for a reset or an entry error.']);
            }
        }
        DB::transaction(function () use ($data, $request) {
            foreach ($data['readings'] as $id => $value) {
                $existing = DB::table('machine_meter_readings')
                    ->where('machine_id', $id)->where('date', $data['date'])->lockForUpdate()->first();
                if ($value === null || $value === '') {
                    if ($existing) DB::table('machine_meter_readings')->where('id', $existing->id)->delete();
                } elseif (!$existing) {
                    DB::table('machine_meter_readings')->insert([
                        'machine_id' => $id,
                        'date' => $data['date'],
                        'reading' => $value,
                        'updated_by' => $request->user()->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } elseif ((float) $existing->reading !== (float) $value) {
                    DB::table('machine_meter_readings')->where('id', $existing->id)->update([
                        'reading' => $value,
                        'updated_by' => $request->user()->id,
                        'updated_at' => now(),
                    ]);
                }
            }
        });
        $month = max('2026-01', substr($data['date'], 0, 7));
        return redirect()->route('meters.index', ['plant_id' => $plant, 'month' => $month])->with('success', 'Meter readings saved.');
    }

    public function fuelReport(Request $request)
    {
        $plant = $this->plant($request);
        $start = $this->month($request);
        $month = $start->format('Y-m');
        $end = $start->copy()->endOfMonth();
        $plants = $this->selectablePlants();
        $fuelIds = DB::table('fuel_machines')->pluck('machine_id');
        $machines = $this->meters($plant)->where('type', 'hour')->whereIn('id', $fuelIds);
        $machineIds = $machines->pluck('id');
        $allReadings = DB::table('machine_meter_readings')->whereIn('machine_id', $machineIds)
            ->where('date', '<=', $end->toDateString())
            ->orderBy('date')->get()->groupBy('machine_id');
        $allFuel = DB::table('fuel_machine_usages')->join('fuel_days', 'fuel_days.id', '=', 'fuel_machine_usages.fuel_day_id')
            ->where('fuel_days.plant_id', $plant)->whereIn('fuel_machine_usages.machine_id', $machineIds)
            ->whereBetween('fuel_days.date', [$start->toDateString(), $end->toDateString()])
            ->select('fuel_days.date', 'fuel_machine_usages.machine_id', 'fuel_machine_usages.quantity')
            ->get()->groupBy('machine_id');

        $rows = [];
        $summaries = [];
        foreach ($machines as $machine) {
            $readings = $allReadings->get($machine->id, collect())->keyBy('date');
            $fuel = $allFuel->get($machine->id, collect())->keyBy('date');
            $baseline = $readings->get($start->copy()->subDay()->toDateString());
            $last = $readings->get($end->toDateString());
            $previous = $readings->filter(fn ($reading) => $reading->date < $start->toDateString())->last();
            $fuelComplete = true;
            $totalFuel = 0;
            $totalHours = null;
            $hasFuel = false;

            for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
                $key = $date->toDateString();
                $reading = $readings->get($key);
                $usage = $fuel->get($key);
                $difference = $reading && $previous ? round((float) $reading->reading - (float) $previous->reading, 2) : null;
                $isDailyReading = $previous && $previous->date === $date->copy()->subDay()->toDateString();
                $dailyRate = $isDailyReading && $difference !== null && $difference > 0 && $usage?->quantity !== null
                    ? (float) $usage->quantity / $difference
                    : null;
                $rows[$key][$machine->id] = ['hours' => $difference, 'previous_date' => $previous?->date, 'fuel' => $usage?->quantity, 'rate' => $dailyRate];
                if ($difference !== null) {
                    $totalHours = ($totalHours ?? 0) + (int) round($difference * 100);
                }
                if ($reading) $previous = $reading;
                if (!$usage || $usage->quantity === null) $fuelComplete = false;
                else {
                    $hasFuel = true;
                    $totalFuel += (int) round((float) $usage->quantity * 100);
                }
            }

            $complete = (bool) ($baseline && $last && $fuelComplete);
            $summaries[$machine->id] = [
                'fuel' => $totalFuel,
                'hours' => $totalHours,
                'rate' => $hasFuel && $totalHours > 0 ? $totalFuel / $totalHours : null,
                'complete' => $complete,
            ];
        }
        return view('meters.fuel-report', compact('plant', 'plants', 'month', 'machines', 'rows', 'summaries'));
    }
}
