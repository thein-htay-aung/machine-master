<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Carbon\Carbon;

class RoomMonitoringController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $selectedDate = $request->input('date') ?: now()->toDateString();
        $start = Carbon::createFromFormat('Y-m-d', $selectedDate)->startOfDay();
        $locations = config('room_monitoring.locations');
        $statuses = DB::table('room_monitoring_statuses')->get()->keyBy('location');
        $history = DB::table('room_monitoring_logs')
            ->whereIn('location', array_keys($locations))
            ->where('recorded_at', '>=', $start)
            ->where('recorded_at', '<', $start->copy()->addDay())
            ->orderBy('recorded_at')->get()->groupBy('location');
        $hourly = $history->map(fn ($readings) => $readings
            ->groupBy(fn ($reading) => Carbon::parse($reading->recorded_at)->hour)
            ->map(fn ($readings) => [
                'temperature' => $readings->avg('temperature'),
                'humidity' => $readings->avg('humidity'),
            ]));

        return view('room-monitoring.index', compact('locations', 'statuses', 'selectedDate', 'hourly'));
    }
}
