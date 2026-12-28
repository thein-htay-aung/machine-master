<?php

namespace App\Http\Controllers;

use App\Models\ColdStoreTemperature;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Carbon\Carbon;

class ColdStoreController extends Controller
{
    public function index(Request $request)
    {
        $equipmentGroups = config('cold_stores.equipment_groups');
        $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'equipment_group' => ['nullable', Rule::in(array_keys($equipmentGroups))],
        ]);
        $selectedDate = $request->input('date') ?: now()->toDateString();
        $selectedEquipmentGroup = $request->input('equipment_group') ?: array_key_first($equipmentGroups);
        $start = Carbon::createFromFormat('Y-m-d', $selectedDate)->startOfDay();
        $stores = config('cold_stores.stores');
        $history = ColdStoreTemperature::query()
            ->whereIn('cold_store', array_keys($stores))
            ->where('recorded_at', '>=', $start)
            ->where('recorded_at', '<', $start->copy()->addDay())
            ->orderBy('recorded_at')->orderBy('id')->get()->groupBy('cold_store');
        $hourly = $history->map(fn ($readings) => $readings->groupBy(fn ($reading) => $reading->recorded_at->hour)
            ->map(fn ($readings) => $readings->avg('temperature')));
        $latestTemperatures = DB::table('cold_store_temperature_statuses')
            ->whereIn('cold_store', array_keys($stores))->whereNotNull('recorded_at')->get()
            ->map(function ($reading) {
                $reading->recorded_at = Carbon::parse($reading->recorded_at);
                return $reading;
            })->keyBy('cold_store');
        $equipmentStatuses = DB::table('cold_store_equipment_statuses')
            ->whereIn('equipment_group', array_keys($equipmentGroups))->whereNotNull('recorded_at')->get()
            ->keyBy('equipment_group');
        $lastReceived = $latestTemperatures->max('updated_at');
        $plcLastReceivedAt = $lastReceived ? Carbon::parse($lastReceived) : null;
        $plcOnline = $plcLastReceivedAt && $plcLastReceivedAt->betweenIncluded(now()->subMinutes(3), now());
        $equipmentHistory = DB::table('cold_store_equipment_logs')
            ->where('equipment_group', $selectedEquipmentGroup)
            ->where('recorded_at', '>=', $start)
            ->where('recorded_at', '<', $start->copy()->addDay())
            ->orderBy('recorded_at')->orderBy('id')
            ->get(['recorded_at', 'power', 'compressor', 'condenser', 'evaporator', 'defrost']);
        $maxGapMinutes = max(1, (int) config('cold_stores.history_interval_minutes', 5)) + 1;
        $maxGapSeconds = $maxGapMinutes * 60;
        $end = $start->copy()->addDay();
        $intervalReadings = DB::table('cold_store_equipment_logs')
            ->where('equipment_group', $selectedEquipmentGroup)
            ->where('recorded_at', '>=', $start->copy()->subSeconds($maxGapSeconds))
            ->where('recorded_at', '<=', $end->copy()->addSeconds($maxGapSeconds))
            ->orderBy('recorded_at')->orderBy('id')
            ->get(['recorded_at', 'power', 'compressor', 'condenser', 'evaporator', 'defrost']);
        $equipmentTotals = [];
        foreach (['power', 'compressor', 'condenser', 'evaporator', 'defrost'] as $signal) {
            $equipmentTotals[$signal] = ['on_seconds' => 0, 'covered_seconds' => 0];
        }
        for ($i = 0; $i + 1 < $intervalReadings->count(); $i++) {
            $current = $intervalReadings[$i];
            $next = $intervalReadings[$i + 1];
            $from = Carbon::parse($current->recorded_at)->getTimestamp();
            $to = Carbon::parse($next->recorded_at)->getTimestamp();
            if ($to <= $from || $to - $from > $maxGapSeconds) continue;

            $seconds = max(0, min($to, $end->getTimestamp()) - max($from, $start->getTimestamp()));
            if (!$seconds) continue;
            foreach ($equipmentTotals as $signal => &$total) {
                if ($current->$signal === null) continue;
                $total['covered_seconds'] += $seconds;
                if ((bool) $current->$signal) $total['on_seconds'] += $seconds;
            }
            unset($total);
        }
        $equipmentChart = $equipmentHistory->map(function ($reading) {
            $time = Carbon::parse($reading->recorded_at);
            return [
                'minute' => $time->hour * 60 + $time->minute + $time->second / 60,
                'time' => $time->format('H:i:s'),
                'power' => $reading->power === null ? null : (bool) $reading->power,
                'compressor' => $reading->compressor === null ? null : (bool) $reading->compressor,
                'condenser' => $reading->condenser === null ? null : (bool) $reading->condenser,
                'evaporator' => $reading->evaporator === null ? null : (bool) $reading->evaporator,
                'defrost' => $reading->defrost === null ? null : (bool) $reading->defrost,
            ];
        })->all();

        return view('cold-stores.index', compact('stores', 'latestTemperatures', 'equipmentGroups', 'equipmentStatuses', 'hourly', 'selectedDate', 'selectedEquipmentGroup', 'equipmentHistory', 'equipmentChart', 'equipmentTotals', 'maxGapMinutes', 'plcLastReceivedAt', 'plcOnline'));
    }
}
