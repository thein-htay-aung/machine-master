<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ColdStoreTemperatureController extends Controller
{
    private const SIGNALS = ['compressor', 'condenser', 'evaporator', 'defrost'];

    public function store(Request $request)
    {
        $apiKey = (string) config('cold_stores.api_key');
        $providedKey = (string) $request->header('X-API-Key');

        if ($apiKey === '' || ! hash_equals($apiKey, $providedKey)) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        $storeNames = array_keys(config('cold_stores.stores'));
        $groupNames = array_keys(config('cold_stores.equipment_groups'));
        $rules = [
            'readings' => ['required', 'array', 'size:'.count($storeNames)],
            'readings.*.cold_store' => ['required', 'string', 'distinct', Rule::in($storeNames)],
            'readings.*.temperature' => ['required', 'numeric'],
            'recorded_at' => ['nullable', 'date'],
        ];
        if ($request->exists('machine_status')) {
            $rules['machine_status'] = ['required', 'array:'.implode(',', $groupNames)];
            foreach ($groupNames as $group) {
                $rules['machine_status.'.$group] = ['required', 'array:'.implode(',', [...self::SIGNALS, 'power', 'alarm'])];
                foreach (self::SIGNALS as $signal) {
                    $rules['machine_status.'.$group.'.'.$signal] = ['present', 'nullable', 'boolean'];
                }
                $rules['machine_status.'.$group.'.power'] = ['sometimes', 'nullable', 'boolean'];
                $rules['machine_status.'.$group.'.alarm'] = ['sometimes', 'nullable', 'boolean'];
            }
        }
        $validated = $request->validate($rules);

        foreach ($validated['machine_status'] ?? [] as $group => $signals) {
            if (!array_key_exists('power', $signals) && !array_key_exists('alarm', $signals)) {
                throw ValidationException::withMessages(['machine_status.'.$group.'.power' => 'The power field must be present.']);
            }
        }

        $receivedNames = collect($validated['readings'])->pluck('cold_store')->sort()->values()->all();
        $expectedNames = collect($storeNames)->sort()->values()->all();
        if ($receivedNames !== $expectedNames) {
            return response()->json(['message' => 'A reading for each configured cold store is required.'], 422);
        }

        $recordedAt = isset($validated['recorded_at'])
            ? Carbon::parse($validated['recorded_at'])->setTimezone(config('app.timezone'))
            : now();
        $now = now();
        $interval = (int) config('cold_stores.history_interval_minutes', 5);
        $history = DB::transaction(function () use ($validated, $storeNames, $groupNames, $recordedAt, $now, $interval) {
            foreach ($storeNames as $store) {
                DB::table('cold_store_temperature_statuses')->insertOrIgnore(['cold_store' => $store, 'created_at' => $now, 'updated_at' => $now]);
            }
            $currentTemperatures = DB::table('cold_store_temperature_statuses')->whereIn('cold_store', $storeNames)
                ->orderBy('cold_store')->lockForUpdate()->get()->keyBy('cold_store');

            $currentEquipment = collect();
            if (isset($validated['machine_status'])) {
                foreach ($groupNames as $group) {
                    DB::table('cold_store_equipment_statuses')->insertOrIgnore(['equipment_group' => $group, 'created_at' => $now, 'updated_at' => $now]);
                }
                $currentEquipment = DB::table('cold_store_equipment_statuses')->whereIn('equipment_group', $groupNames)
                    ->orderBy('equipment_group')->lockForUpdate()->get()->keyBy('equipment_group');
            }

            foreach ($currentTemperatures->concat($currentEquipment) as $status) {
                if ($status->recorded_at && $recordedAt->lt(Carbon::parse($status->recorded_at))) {
                    throw ValidationException::withMessages(['recorded_at' => 'The reading is older than the latest saved reading.']);
                }
            }

            $temperatureLogs = 0;
            foreach ($validated['readings'] as $reading) {
                $current = $currentTemperatures[$reading['cold_store']];
                $saveHistory = ! $current->last_logged_at || Carbon::parse($current->last_logged_at)->addMinutes($interval)->lte($recordedAt);
                DB::table('cold_store_temperature_statuses')->where('cold_store', $reading['cold_store'])->update([
                    'temperature' => $reading['temperature'],
                    'recorded_at' => $recordedAt,
                    'last_logged_at' => $saveHistory ? $recordedAt : $current->last_logged_at,
                    'updated_at' => $now,
                ]);
                if ($saveHistory) {
                    DB::table('cold_store_temperatures')->insert([
                        'cold_store' => $reading['cold_store'],
                        'temperature' => $reading['temperature'],
                        'recorded_at' => $recordedAt,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $temperatureLogs++;
                }
            }

            $equipmentLogs = 0;
            foreach ($validated['machine_status'] ?? [] as $group => $signals) {
                $current = $currentEquipment[$group];
                $saveHistory = ! $current->last_logged_at || Carbon::parse($current->last_logged_at)->addMinutes($interval)->lte($recordedAt);
                $values = [];
                foreach (self::SIGNALS as $signal) {
                    $values[$signal] = $signals[$signal] === null ? null : (bool) $signals[$signal];
                }
                $values['power'] = !array_key_exists('power', $signals) || $signals['power'] === null ? null : (bool) $signals['power'];
                $values['alarm'] = !array_key_exists('alarm', $signals) || $signals['alarm'] === null ? null : (bool) $signals['alarm'];
                DB::table('cold_store_equipment_statuses')->where('equipment_group', $group)->update($values + [
                    'recorded_at' => $recordedAt,
                    'last_logged_at' => $saveHistory ? $recordedAt : $current->last_logged_at,
                    'updated_at' => $now,
                ]);
                if ($saveHistory) {
                    DB::table('cold_store_equipment_logs')->insert($values + [
                        'equipment_group' => $group,
                        'recorded_at' => $recordedAt,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $equipmentLogs++;
                }
            }
            return ['temperature' => $temperatureLogs, 'equipment' => $equipmentLogs];
        }, 3);

        return response()->json([
            'message' => 'Temperatures saved.',
            'recorded_at' => $validated['recorded_at'] ?? $now,
            'count' => count($validated['readings']),
            'temperature_history_count' => $history['temperature'],
            'equipment_history_count' => $history['equipment'],
        ], 201);
    }
}
