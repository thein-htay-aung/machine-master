<?php

namespace App\Http\Controllers;

use App\Models\ColdStoreTemperature;
use Illuminate\Http\Request;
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
        $latestTemperatures = ColdStoreTemperature::query()
            ->whereIn('id', function ($query) {
                $query->selectRaw('MAX(id)')
                    ->from('cold_store_temperatures')
                    ->groupBy('cold_store');
            })
            ->get()
            ->keyBy('cold_store');

        return view('cold-stores.index', compact('stores', 'latestTemperatures', 'hourly', 'selectedDate'));
    }
}
