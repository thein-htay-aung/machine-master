<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesPlantOptions;
use App\Imports\MachineImport;
use App\Exports\MachinesExport;
use App\Models\Machine;
use App\Models\Plant;
use App\Models\Status;
use App\Models\Part;
use App\Models\CurrentStock;
use App\Models\Issue;
use App\Models\Purchase;
use App\Models\StockAdjustment;
use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class MachineController extends Controller
{
    use ResolvesPlantOptions;

    private const IMPORT_CURRENCIES = ['MMK', 'USD', 'SGD', 'JPY', 'CNY', 'THB'];
    private const MACHINE_CATEGORIES = ['Production', 'Facility', 'Measurement', 'General', 'Hand Tool'];
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $control_no = $request->input('control_no');
        $name = $request->input('name');
        $status_id = $request->input('status_id');
        $plant_id = $request->input('plant_id');
        $category = $request->input('category');

        $query = Machine::with(['plant', 'status']);

        if ($control_no) {
            $query->where('control_no', 'like', '%' . $control_no . '%');
        }

        if ($name) {
            $query->where('name', 'like', '%' . $name . '%');
        }

        if ($status_id) {
            $query->where('status_id', $status_id);
        }

        if ($category) {
            $query->where('category', $category);
        }

        $plants = $this->selectablePlants();
        $defaultPlantId = $this->defaultPlantId();

        $selectablePlantIds = $plants->pluck('id')->all();

        if ($plant_id && in_array((int) $plant_id, $selectablePlantIds, true)) {
            $query->where('plant_id', $plant_id);
        } elseif ($defaultPlantId) {
            $query->where('plant_id', $defaultPlantId);
        }

        $machines = $query
                        ->orderBy('category')
                        ->orderBy('control_no')
                        ->paginate(10)
                        ->withQueryString();

        $statuses = Status::orderBy('name')->get();
        $categories = self::MACHINE_CATEGORIES;

        return view('machines.index', compact('machines', 'plants', 'statuses', 'categories', 'defaultPlantId'));
    }

    public function export(Request $request)
    {
        $filters = $request->query();
        $plants = $this->selectablePlants();
        $selectablePlantIds = $plants->pluck('id')->all();
        $defaultPlantId = $this->defaultPlantId();
        $requestedPlantId = $request->input('plant_id');

        if ($requestedPlantId && in_array((int) $requestedPlantId, $selectablePlantIds, true)) {
            $filters['plant_id'] = (int) $requestedPlantId;
        } elseif ($defaultPlantId) {
            $filters['plant_id'] = $defaultPlantId;
        } else {
            unset($filters['plant_id']);
        }

        return Excel::download(new MachinesExport($filters, $selectablePlantIds), 'machines.xlsx');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $plants = $this->selectablePlants();
        $statuses = Status::orderBy('name')->get();
        $categories = self::MACHINE_CATEGORIES;
        $defaultPlantId = $this->defaultPlantId();

        return view('machines.create', compact('plants', 'statuses', 'categories', 'defaultPlantId'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'control_no' => 'required|string|max:255|unique:machines,control_no',
            'name' => 'required|string|max:255',
            'brand' => 'nullable|string|max:255',
            'model' => 'nullable|string|max:255',
            'serial_no' => 'nullable|string|max:255',
            'supplier' => 'nullable|string|max:255',
            'arrived_date' => 'nullable|date',
            'location' => 'nullable|string|max:255',
            'dimension' => 'nullable|string|max:255',
            'weight' => 'nullable|string|max:255',
            'electrical' => 'nullable|string|max:255',
            'currency' => 'nullable|string|in:MMK,USD,SGD,JPY,CNY',
            'unit_price' => 'nullable|numeric|min:0',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,gif,webp|max:2048',
            'is_fixed_asset' => 'sometimes|boolean',
            'remark' => 'nullable|string',
            'plant_id' => ['required', $this->plantValidationRule()],
            'status_id' => 'required|exists:statuses,id',
            'category' => ['required', 'string', Rule::in(self::MACHINE_CATEGORIES)],
        ]);

        if ($request->hasFile('image')) {
            $validated['image'] = $request->file('image')->store('machines', 'public');
        } else {
            unset($validated['image']);
        }

        $validated['is_fixed_asset'] = $request->boolean('is_fixed_asset');
        $validated['created_by'] = $request->user()->id;
        $validated['updated_by'] = $request->user()->id;

        Machine::create($validated);

        return redirect()->route('machines.index')->with('info', 'Machine created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Machine $machine)
    {
        $machine->load(['plant', 'status', 'parts.unit', 'parts.category']);

        return view('machines.show', compact('machine'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Machine $machine)
    {
        $plants = $this->selectablePlants();
        $statuses = Status::orderBy('name')->get();
        $categories = self::MACHINE_CATEGORIES;
        $defaultPlantId = $this->defaultPlantId($machine->plant_id);

        return view('machines.edit', compact('machine', 'plants', 'statuses', 'categories', 'defaultPlantId'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Machine $machine)
    {
        $validated = $request->validate([
            'control_no' => 'required|string|max:255|unique:machines,control_no,' . $machine->id,
            'name' => 'required|string|max:255',
            'brand' => 'nullable|string|max:255',
            'model' => 'nullable|string|max:255',
            'serial_no' => 'nullable|string|max:255',
            'supplier' => 'nullable|string|max:255',
            'arrived_date' => 'nullable|date',
            'location' => 'nullable|string|max:255',
            'dimension' => 'nullable|string|max:255',
            'weight' => 'nullable|string|max:255',
            'electrical' => 'nullable|string|max:255',
            'currency' => 'nullable|string|in:MMK,USD,SGD,JPY,CNY',
            'unit_price' => 'nullable|numeric|min:0',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,gif,webp|max:2048',
            'remove_image' => 'sometimes|boolean',
            'is_fixed_asset' => 'sometimes|boolean',
            'remark' => 'nullable|string',
            'plant_id' => ['required', $this->plantValidationRule()],
            'status_id' => 'required|exists:statuses,id',
            'category' => ['required', 'string', Rule::in(self::MACHINE_CATEGORIES)],
        ]);

        if ($request->hasFile('image')) {
            if ($machine->image && Storage::disk('public')->exists($machine->image)) {
                Storage::disk('public')->delete($machine->image);
            }
            $validated['image'] = $request->file('image')->store('machines', 'public');
        } elseif ($request->boolean('remove_image')) {
            if ($machine->image && Storage::disk('public')->exists($machine->image)) {
                Storage::disk('public')->delete($machine->image);
            }
            $validated['image'] = null;
        } else {
            unset($validated['image']);
        }
        unset($validated['remove_image']);

        $validated['is_fixed_asset'] = $request->boolean('is_fixed_asset');
        $validated['updated_by'] = $request->user()->id;

        $machine->update($validated);

        return redirect()->route('machines.index', $request->query())->with('info', 'Machine updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Machine $machine)
    {
        try {
            $deleted = DB::transaction(function () use ($machine) {
                $machine = Machine::whereKey($machine->id)->lockForUpdate()->firstOrFail();
                $hasMeterReadings = DB::table('machine_meter_readings')->where('machine_id', $machine->id)->exists();
                $hasFuelUsage = DB::table('fuel_machine_usages')->where('machine_id', $machine->id)->exists();

                if ($hasMeterReadings || $hasFuelUsage) {
                    return false;
                }

                DB::table('machine_meters')->where('machine_id', $machine->id)->delete();
                DB::table('fuel_machines')->where('machine_id', $machine->id)->delete();
                $machine->delete();

                return true;
            });
        } catch (QueryException $exception) {
            if (!in_array($exception->getCode(), ['23000', '23503'], true)) {
                throw $exception;
            }

            return redirect()->route('machines.index', $request->query())
                ->with('error', 'This machine cannot be deleted because it is linked to other records.');
        }

        if (!$deleted) {
            return redirect()->route('machines.index', $request->query())
                ->with('error', 'This machine cannot be deleted because it has fuel usage or meter readings. Its history is preserved.');
        }

        return redirect()->route('machines.index', $request->query())->with('info', 'Machine deleted successfully.');
    }

    public function dashboard(Request $request)
    {
        $plants = $this->selectablePlants();
        $defaultPlantId = $this->defaultPlantId();
        $selectablePlantIds = $plants->pluck('id')->all();
        $requestedPlantId = $request->input('plant_id');
        $selectedPlantId = null;

        if ($requestedPlantId && in_array((int) $requestedPlantId, $selectablePlantIds, true)) {
            $selectedPlantId = (int) $requestedPlantId;
        } elseif ($defaultPlantId) {
            $selectedPlantId = $defaultPlantId;
        }

        $plantIds = $selectedPlantId ? [$selectedPlantId] : $selectablePlantIds;

        $totalMachines = Machine::whereIn('plant_id', $plantIds)->count();
        $totalParts = Part::whereIn('plant_id', $plantIds)->count();
        $currentStockQty = CurrentStock::whereHas('item', function ($query) use ($plantIds) {
            $query->whereIn('plant_id', $plantIds);
        })->sum('qty');
        $lowStockCount = CurrentStock::join('parts', 'current_stocks.item_id', '=', 'parts.id')
            ->whereIn('parts.plant_id', $plantIds)
            ->whereNotNull('parts.min_qty')
            ->whereColumn('current_stocks.qty', '<=', 'parts.min_qty')
            ->count();

        $today = now()->toDateString();
        $todayPurchaseQty = Purchase::whereIn('plant_id', $plantIds)->whereDate('purchased_date', $today)->sum('qty');
        $todayIssueQty = Issue::whereIn('plant_id', $plantIds)->whereDate('issued_date', $today)->sum('qty');
        $todayAdjustmentInQty = StockAdjustment::whereIn('plant_id', $plantIds)->whereDate('adjusted_date', $today)->where('symbol', '+')->sum('qty');
        $todayAdjustmentOutQty = StockAdjustment::whereIn('plant_id', $plantIds)->whereDate('adjusted_date', $today)->where('symbol', '-')->sum('qty');

        $machinesByStatus = Machine::whereIn('plant_id', $plantIds)->with('status')->get()->groupBy('status.name')->map(function ($group) {
            return $group->count();
        });
        $machinesByPlant = Machine::whereIn('plant_id', $plantIds)->with('plant')->get()->groupBy('plant.name')->map(function ($group) {
            return $group->count();
        });
        $fixedAssetsCount = Machine::whereIn('plant_id', $plantIds)->where('is_fixed_asset', true)->count();
        $recentMachines = Machine::whereIn('plant_id', $plantIds)->with(['plant', 'status'])->orderBy('created_at', 'desc')->limit(5)->get();
        $lowStocks = CurrentStock::with(['item.category', 'item.unit'])
            ->join('parts', 'current_stocks.item_id', '=', 'parts.id')
            ->whereIn('parts.plant_id', $plantIds)
            ->whereNotNull('parts.min_qty')
            ->whereColumn('current_stocks.qty', '<=', 'parts.min_qty')
            ->orderBy('current_stocks.qty')
            ->select('current_stocks.*')
            ->limit(8)
            ->get();
        $recentPurchases = Purchase::whereIn('plant_id', $plantIds)->with('part')->latest('created_at')->limit(5)->get();
        $recentIssues = Issue::whereIn('plant_id', $plantIds)->with('part')->latest('created_at')->limit(5)->get();
        $recentAdjustments = StockAdjustment::whereIn('plant_id', $plantIds)->with('part')->latest('created_at')->limit(5)->get();

        return view('dashboard', compact(
            'totalMachines',
            'totalParts',
            'currentStockQty',
            'lowStockCount',
            'todayPurchaseQty',
            'todayIssueQty',
            'todayAdjustmentInQty',
            'todayAdjustmentOutQty',
            'machinesByStatus',
            'machinesByPlant',
            'fixedAssetsCount',
            'recentMachines',
            'lowStocks',
            'recentPurchases',
            'recentIssues',
            'recentAdjustments',
            'plants',
            'defaultPlantId',
            'selectedPlantId'
        ));
    }

    public function importForm()
    {
        return view('machines.import');
    }

    public function import(Request $request)
    {
        $request->validate([
            'import_file' => 'required|file|mimes:xlsx,csv',
        ]);

        $plant = Plant::find(1);
        if (!$plant) {
            return back()->withErrors(['import_file' => 'Plant with ID 1 was not found.']);
        }

        $file = $request->file('import_file');

        try {
            $rows = $this->parseImportFile($file);
        } catch (\Throwable $exception) {
            return back()->withErrors(['import_file' => $exception->getMessage()]);
        }

        $validRows = [];
        $seenControlNos = [];
        $errors = [];

        foreach ($rows as $rowData) {
            $rowNumber = $rowData['row'] ?? null;
            if ($this->isImportRowEmpty($rowData)) {
                continue;
            }

            $controlNo = trim((string) ($rowData['control_no'] ?? ''));
            if ($controlNo === '') {
                $errors[] = "Row {$rowNumber}: Control No. is required.";
                continue;
            }

            if (isset($seenControlNos[$controlNo])) {
                $errors[] = "Row {$rowNumber}: Control No '{$controlNo}' is duplicated in the file.";
                continue;
            }

            $seenControlNos[$controlNo] = true;

            $name = trim((string) ($rowData['name'] ?? ''));
            $currencyRaw = trim((string) ($rowData['currency'] ?? ''));
            $currency = $currencyRaw === '' ? null : strtoupper($currencyRaw);
            $unitPriceRaw = trim((string) ($rowData['unit_price'] ?? ''));
            $arrivalDateRaw = trim((string) ($rowData['arrival_date'] ?? ''));
            $location = trim((string) ($rowData['location'] ?? ''));

            if ($currency !== null && !in_array($currency, self::IMPORT_CURRENCIES, true)) {
                $errors[] = "Row {$rowNumber}: Currency '{$currency}' is invalid. Allowed values: " . implode(', ', self::IMPORT_CURRENCIES) . '.';
                continue;
            }

            $unitPrice = null;
            if ($unitPriceRaw !== '') {
                $unitPriceNormalized = str_replace([',', ' '], '', $unitPriceRaw);
                if (!is_numeric($unitPriceNormalized)) {
                    $errors[] = "Row {$rowNumber}: Unit Price '{$unitPriceRaw}' must be a numeric value.";
                    continue;
                }
                $unitPrice = (float) $unitPriceNormalized;
            }

            $arrivedDate = null;
            if ($arrivalDateRaw !== '') {
                $arrivedDate = $this->parseImportDate($arrivalDateRaw);
                if (!$arrivedDate) {
                    $errors[] = "Row {$rowNumber}: Arrival Date '{$arrivalDateRaw}' is not a valid date.";
                    continue;
                }
            }

            $validRows[] = [
                'row' => $rowNumber,
                'control_no' => $controlNo,
                'name' => $name,
                'brand' => trim((string) ($rowData['brand'] ?? '')),
                'model' => trim((string) ($rowData['model'] ?? '')),
                'serial_no' => trim((string) ($rowData['serial_no'] ?? '')),
                'supplier' => trim((string) ($rowData['supplier'] ?? '')),
                'arrived_date' => $arrivedDate,
                'currency' => $currency,
                'unit_price' => $unitPrice,
                'location' => $location,
                'remark' => trim((string) ($rowData['remark'] ?? '')),
            ];
        }

        if (empty($validRows) && empty($errors)) {
            return back()->withErrors(['import_file' => 'No valid data rows were found in the uploaded file.']);
        }

        if (!empty($errors)) {
            return back()->withErrors(['import_file' => $errors]);
        }

        $existingControlNos = Machine::whereIn('control_no', array_keys($seenControlNos))
            ->pluck('control_no')
            ->all();

        if (!empty($existingControlNos)) {
            $errors = [];
            foreach ($validRows as $rowData) {
                if (in_array($rowData['control_no'], $existingControlNos, true)) {
                    $errors[] = "Row {$rowData['row']}: Control No '{$rowData['control_no']}' already exists in the system.";
                }
            }
            return back()->withErrors(['import_file' => $errors]);
        }

        $timestamp = now();
        $userId = $request->user()?->id;

        $insertData = array_map(function ($rowData) use ($timestamp, $userId) {
            return [
                'control_no' => $rowData['control_no'],
                'name' => $rowData['name'],
                'brand' => $rowData['brand'],
                'model' => $rowData['model'],
                'serial_no' => $rowData['serial_no'],
                'supplier' => $rowData['supplier'],
                'arrived_date' => $rowData['arrived_date'],
                'location' => $rowData['location'],
                'currency' => $rowData['currency'],
                'unit_price' => $rowData['unit_price'],
                'plant_id' => 1,
                'status_id' => 1,
                'category' => 'Production',
                'is_fixed_asset' => false,
                'remark' => $rowData['remark'],
                'created_by' => $userId,
                'updated_by' => $userId,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
        }, $validRows);

        Machine::insert($insertData);

        return redirect()->route('machines.index')->with('info', count($insertData) . ' machines imported successfully.');
    }

    /**
     * Show BOM editor for a machine.
     */
    public function editParts(Machine $machine)
    {
        $parts = Part::with(['category', 'unit'])->orderBy('name')->get();
        $machine->load('parts');

        return view('machines.parts', compact('machine', 'parts'));
    }

    /**
     * Return a partial list of machines for copying BOM (AJAX).
     */
    public function listForCopy(Request $request, Machine $machine)
    {
        $q = $request->query('q', null);

        $query = Machine::with('plant')->where('id', '!=', $machine->id)->orderBy('control_no');

        if ($q !== null && $q !== '') {
            $query->where(function ($b) use ($q) {
                $b->where('control_no', 'like', '%' . $q . '%')
                  ->orWhere('name', 'like', '%' . $q . '%');
            });
        } else {
            // By default, show machines that have the same name as the source machine
            $query->where('name', $machine->name);
        }

        $machines = $query->paginate(10)->withQueryString();

        return view('machines._copy_list', compact('machines', 'machine'));
    }

    /**
     * Copy BOM from $machine to selected target machines.
     */
    public function copyTo(Request $request, Machine $machine)
    {
        $request->validate([
            'targets' => 'required|array',
            'targets.*' => 'exists:machines,id|different:'.$machine->id,
        ]);

        $targets = $request->input('targets', []);

        // Prepare sync data from source machine parts
        $syncData = [];
        foreach ($machine->parts as $part) {
            $syncData[$part->id] = [
                'quantity' => $part->pivot->quantity ?? 1,
                'notes' => $part->pivot->notes ?? null,
            ];
        }

        foreach ($targets as $targetId) {
            $target = Machine::find($targetId);
            if ($target) {
                // Replace target BOM with source BOM
                $target->parts()->sync($syncData);
            }
        }

        session()->flash('info', 'BOM copied to selected machines.');

        if ($request->ajax()) {
            return response()->json(['status' => 'ok']);
        }

        return redirect()->route('machines.parts.edit', $machine->id)->with('info', 'BOM copied to selected machines.');
    }

    /**
     * Update BOM (parts list) for a machine.
     */
    public function updateParts(Request $request, Machine $machine)
    {
        $inputParts = $request->input('parts', []);
        $syncData = [];

        foreach ($inputParts as $partId => $data) {
            $quantity = isset($data['quantity']) ? (int) $data['quantity'] : 0;
            if ($quantity > 0) {
                $syncData[$partId] = ['quantity' => $quantity];
            }
        }

        $machine->parts()->sync($syncData);

        return redirect()->route('machines.show', $machine->id)->with('info', 'Bill of Materials updated.');
    }

    private function isImportRowEmpty(array $rowData): bool
    {
        foreach (['control_no', 'name', 'brand', 'model', 'serial_no', 'supplier', 'arrival_date', 'currency', 'unit_price', 'location', 'remark'] as $field) {
            if (trim((string) ($rowData[$field] ?? '')) !== '') {
                return false;
            }
        }

        return true;
    }

    private function parseImportFile($file): array
    {
        $sheets = Excel::toCollection(new MachineImport(), $file);
        $sheet = $sheets->first();

        if ($sheet === null) {
            return [];
        }

        $rows = [];
        foreach ($sheet as $index => $row) {
            if ($index === 0) {
                continue;
            }

            $rows[] = [
                'row' => $index + 1,
                'control_no' => $row[1] ?? '',
                'name' => $row[2] ?? '',
                'brand' => $row[3] ?? '',
                'model' => $row[4] ?? '',
                'serial_no' => $row[5] ?? '',
                'supplier' => $row[6] ?? '',
                'arrival_date' => $row[7] ?? '',
                'currency' => $row[8] ?? '',
                'unit_price' => $row[9] ?? '',
                'location' => $row[10] ?? '',
                'remark' => $row[12] ?? '',
            ];
        }

        return $rows;
    }

    private function parseImportDate(string $value): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (is_numeric($value)) {
            $floatValue = (float) $value;
            if ($floatValue > 59) {
                $floatValue -= 1;
            }
            $unixTimestamp = ($floatValue - 25569) * 86400;
            return gmdate('Y-m-d', (int) round($unixTimestamp));
        }

        try {
            return (new \DateTime($value))->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

}
