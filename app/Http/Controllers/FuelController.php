<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesPlantOptions;
use App\Support\MachineChartGroups;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FuelController extends Controller
{
    use ResolvesPlantOptions;

    private function plant(Request $request): int
    {
        $plants = $this->selectablePlants();
        $id = $request->input('plant_id', $plants->first()?->id);
        abort_unless($plants->contains('id', $id), 403);
        return (int) $id;
    }

    private function machines(int $plant, bool $activeOnly = false)
    {
        return DB::table('machines')->join('fuel_machines', 'machines.id', '=', 'fuel_machines.machine_id')
            ->where('machines.plant_id', $plant)->when($activeOnly, fn ($q) => $q->where('fuel_machines.active', true))
            ->orderBy('machines.name')->orderBy('machines.control_no')->select('machines.*', 'fuel_machines.active')->get();
    }

    public function index(Request $request)
    {
        $plant = $this->plant($request);
        $request->validate(['month' => 'nullable|date_format:Y-m|after_or_equal:2026-01']);
        $month = $request->input('month', now()->format('Y-m'));
        $start = Carbon::createFromFormat('!Y-m', $month);
        $end = $start->copy()->endOfMonth();
        $plants = $this->selectablePlants();
        $machines = $this->machines($plant);
        $setting = DB::table('fuel_settings')->where('plant_id', $plant)->first();
        $days = DB::table('fuel_days')->where('plant_id', $plant)->where('date', '<=', $end->toDateString())->orderBy('date')->get();
        $ids = $days->pluck('id');
        $usages = DB::table('fuel_machine_usages')->whereIn('fuel_day_id', $ids)->get()->groupBy('fuel_day_id');
        $others = DB::table('fuel_other_usages')->whereIn('fuel_day_id', $ids)->get()->groupBy('fuel_day_id');
        // All arithmetic uses hundredths of a litre, avoiding floating-point accumulation.
        $cents = fn ($value) => (int) round((float) ($value ?? 0) * 100);
        $balance = $setting ? $cents($setting->opening_balance) : null;
        $rows = []; $opening = $balance; $totals = ['received' => 0, 'out' => 0, 'others' => 0, 'machines' => [], 'hours' => []];
        $byDate = $days->keyBy('date');
        foreach ($days->where('date', '<', $start->toDateString()) as $day) {
            if ($balance !== null) $balance += $cents($day->received) - ($usages->get($day->id, collect())->sum(fn ($u) => $cents($u->quantity)) + $others->get($day->id, collect())->sum(fn ($u) => $cents($u->quantity)));
        }
        $opening = $balance;
        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            $day = $byDate->get($date->toDateString());
            $machineValues = []; $machineHours = []; $otherRows = collect(); $out = 0;
            if ($day) {
                foreach ($usages->get($day->id, collect()) as $usage) {
                    if ($usage->quantity !== null) {
                        $value = $cents($usage->quantity); $machineValues[$usage->machine_id] = $value; $out += $value;
                        $totals['machines'][$usage->machine_id] = ($totals['machines'][$usage->machine_id] ?? 0) + $value;
                    }
                    if ($usage->running_hours !== null) {
                        $hours = $cents($usage->running_hours); $machineHours[$usage->machine_id] = $hours;
                        $totals['hours'][$usage->machine_id] = ($totals['hours'][$usage->machine_id] ?? 0) + $hours;
                    }
                }
                $otherRows = $others->get($day->id, collect());
                $otherTotal = $otherRows->sum(fn ($u) => $cents($u->quantity));
                $out += $otherTotal; $totals['others'] += $otherTotal; $totals['out'] += $out; $totals['received'] += $cents($day->received);
                if ($balance !== null) $balance += $cents($day->received) - $out;
            }
            $rows[] = ['date' => $date->toDateString(), 'day' => $day, 'machines' => $machineValues, 'hours' => $machineHours, 'others' => $otherRows, 'out' => $out, 'balance' => $balance];
        }
        return view('fuel.index', compact('plant', 'plants', 'machines', 'setting', 'month', 'opening', 'balance', 'rows', 'totals'));
    }

    public function setup(Request $request)
    {
        $plant = $this->plant($request);
        $setting = DB::table('fuel_settings')->where('plant_id', $plant)->first();
        $machines = DB::table('machines')->where('plant_id', $plant)->orderBy('name')->orderBy('control_no')->get();
        $selected = $this->machines($plant, true)->pluck('id')->all();
        return view('fuel.setup', compact('plant', 'setting', 'machines', 'selected'));
    }

    public function saveSetup(Request $request)
    {
        $plant = $this->plant($request);
        $data = $request->validate([
            'opening_balance' => 'required|numeric|min:0|max:9999999999999|decimal:0,2',
            'machines' => 'array',
            'machines.*' => ['integer', 'distinct', Rule::exists('machines', 'id')->where('plant_id', $plant)],
            'categories' => 'array',
            'categories.*' => ['nullable', Rule::in(array_keys(MachineChartGroups::LABELS))],
        ]);
        $selected = array_map('intval', $data['machines'] ?? []);
        foreach (array_keys($data['categories'] ?? []) as $id) {
            abort_unless(in_array((int) $id, $selected, true), 422);
        }
        foreach ($selected as $id) {
            if (empty($data['categories'][$id])) {
                throw ValidationException::withMessages(["categories.$id" => 'Select a category for every fuel machine.']);
            }
        }
        DB::transaction(function () use ($plant, $data) {
            DB::table('fuel_settings')->updateOrInsert(['plant_id' => $plant], ['opening_balance' => $data['opening_balance'], 'updated_at' => now()]);
            $ids = DB::table('machines')->where('plant_id', $plant)->pluck('id');
            DB::table('fuel_machines')->whereIn('machine_id', $ids)->update(['active' => false]);
            foreach ($data['machines'] ?? [] as $id) {
                DB::table('fuel_machines')->updateOrInsert(['machine_id' => $id], ['active' => true]);
                DB::table('machines')->where('id', $id)->where('plant_id', $plant)->update(['usage_group' => $data['categories'][$id]]);
            }
        });
        return redirect()->route('fuel.index', ['plant_id' => $plant])->with('success', 'Fuel setup saved.');
    }

    public function edit(Request $request)
    {
        $plant = $this->plant($request);
        $data = $request->validate(['date' => 'required|date_format:Y-m-d|after_or_equal:2026-01-01']);
        $date = $data['date'];
        $day = DB::table('fuel_days')->leftJoin('users', 'users.id', '=', 'fuel_days.updated_by')
            ->where('fuel_days.plant_id', $plant)->where('fuel_days.date', $date)
            ->select('fuel_days.*', 'users.name as updated_by_name')->first();
        $machineUsages = $day ? DB::table('fuel_machine_usages')->where('fuel_day_id', $day->id)->get()->keyBy('machine_id') : collect();
        $values = $machineUsages->map(fn ($usage) => $usage->quantity)->all();
        $hours = $machineUsages->map(fn ($usage) => $usage->running_hours)->all();
        $others = $day ? DB::table('fuel_other_usages')->where('fuel_day_id', $day->id)->get()->map(fn ($row) => (array) $row)->all() : [];
        $machines = $this->machines($plant)->filter(fn ($machine) => $machine->active || array_key_exists($machine->id, $values));
        return view('fuel.edit', compact('plant', 'date', 'day', 'values', 'hours', 'others', 'machines'));
    }

    public function saveDay(Request $request)
    {
        $plant = $this->plant($request);
        $allowed = $this->machines($plant)->pluck('id')->all();
        $data = $request->validate([
            'date' => 'required|date_format:Y-m-d|after_or_equal:2026-01-01',
            'received' => 'nullable|numeric|min:0|max:9999999999999|decimal:0,2',
            'received_remark' => 'nullable|string|max:2000',
            'usage' => 'array', 'usage.*' => 'nullable|numeric|min:0|max:9999999999999|decimal:0,2',
            'others' => 'array', 'others.*.purpose' => 'required|string|max:255', 'others.*.car_number' => 'nullable|string|max:255',
            'others.*.quantity' => 'required|numeric|gt:0|max:9999999999999|decimal:0,2', 'others.*.note' => 'nullable|string|max:2000',
        ]);
        foreach (array_keys($data['usage'] ?? []) as $id) abort_unless(in_array((int) $id, $allowed, true), 422);
        DB::transaction(function () use ($request, $plant, $data) {
            DB::table('fuel_days')->updateOrInsert(['plant_id' => $plant, 'date' => $data['date']], [
                'received' => $data['received'] ?? null,
                'received_remark' => $data['received_remark'] ?? null,
                'updated_by' => $request->user()->id,
                'updated_at' => now(),
            ]);
            $id = DB::table('fuel_days')->where('plant_id', $plant)->where('date', $data['date'])->value('id');
            foreach ($data['usage'] ?? [] as $machine => $quantity) {
                $existing = DB::table('fuel_machine_usages')->where('fuel_day_id', $id)->where('machine_id', $machine)->first();
                if ($quantity !== null && $quantity !== '') {
                    DB::table('fuel_machine_usages')->updateOrInsert(['fuel_day_id' => $id, 'machine_id' => $machine], ['quantity' => $quantity]);
                } elseif ($existing && $existing->running_hours !== null) {
                    DB::table('fuel_machine_usages')->where('id', $existing->id)->update(['quantity' => null]);
                } elseif ($existing) {
                    DB::table('fuel_machine_usages')->where('id', $existing->id)->delete();
                }
            }
            DB::table('fuel_other_usages')->where('fuel_day_id', $id)->delete();
            foreach ($data['others'] ?? [] as $other) DB::table('fuel_other_usages')->insert(['fuel_day_id' => $id, 'purpose' => $other['purpose'], 'car_number' => $other['car_number'] ?? null, 'quantity' => $other['quantity'], 'note' => $other['note'] ?? null]);
        });
        return redirect()->route('fuel.index', ['plant_id' => $plant, 'month' => substr($data['date'], 0, 7)])->with('success', 'Daily fuel record saved.');
    }
}
