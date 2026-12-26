<?php

namespace App\Http\Controllers;

use App\Models\ColdStoreTemperature;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ColdStoreController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $selectedDate = $request->input('date') ?: now()->toDateString();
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
        $equipmentGroups = config('cold_stores.equipment_groups');
        $equipmentStatuses = DB::table('cold_store_equipment_statuses')
            ->whereIn('equipment_group', array_keys($equipmentGroups))->whereNotNull('recorded_at')->get()
            ->keyBy('equipment_group');
        $lastReceived = $latestTemperatures->max('updated_at');
        $plcLastReceivedAt = $lastReceived ? Carbon::parse($lastReceived) : null;
        $plcOnline = $plcLastReceivedAt && $plcLastReceivedAt->betweenIncluded(now()->subMinutes(3), now());

        return view('cold-stores.index', compact('stores', 'latestTemperatures', 'equipmentGroups', 'equipmentStatuses', 'hourly', 'selectedDate', 'plcLastReceivedAt', 'plcOnline'));
    }
}
