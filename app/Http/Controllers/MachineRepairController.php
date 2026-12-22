<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesPlantOptions;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MachineRepairController extends Controller
{
    use ResolvesPlantOptions;

    private function listQuery(Request $request): array
    {
        return Arr::only($request->query(), ['page', 'plant_id', 'machine_name', 'status', 'date_from', 'date_to']);
    }

    private function repair(int $id)
    {
        return DB::table('machine_repairs')->whereIn(
            'plant_id', $this->selectablePlantIds()
            )->where('id', $id)->first() ?? abort(404);
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'machine_name' => 'nullable|string|max:255',
            'status' => 'nullable|in:open,in_progress,completed',
            'date_from' => 'nullable|date_format:Y-m-d',
            'date_to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('date_from'), 'after_or_equal:date_from')],
        ]);
        $plants = $this->selectablePlants();
        $machineName = trim($filters['machine_name'] ?? '');
        $plant = $request->input('plant_id', $this->defaultPlantId());
        if ($plant && !$plants->contains('id', $plant)) abort(403);
        $repairs = DB::table('machine_repairs as r')->join('machines as m', 'm.id', '=', 'r.machine_id')
            ->join('plants as p', 'p.id', '=', 'r.plant_id')->whereIn('r.plant_id', $plants->pluck('id'))
            ->when($plant, fn ($query) => $query->where('r.plant_id', $plant))
            ->when($machineName !== '', fn ($query) => $query->where('m.name', 'like', '%'.$machineName.'%'))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('r.status', $status))
            ->when($filters['date_from'] ?? null, fn ($query, $date) => $query->where('r.repair_date', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($query, $date) => $query->where('r.repair_date', '<=', $date))
            ->select('r.*', 'm.name as machine_name', 'm.control_no', 'p.name as plant_name')
            ->orderByDesc('r.repair_date')->orderByDesc('r.id')->paginate(10)->withQueryString();
        $listQuery = $this->listQuery($request);
        return view('repairs.index', compact('repairs', 'plants', 'plant', 'listQuery'));
    }

    public function show(int $repair)
    {
        $record = $this->repair($repair);
        $machine = DB::table('machines')->where('id', $record->machine_id)->first();
        $plant = DB::table('plants')->where('id', $record->plant_id)->value('name');
        $parts = DB::table('machine_repair_parts as rp')->join('parts as p', 'p.id', '=', 'rp.part_id')
            ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->where('rp.repair_id', $repair)->select('rp.*', 'p.name', 'p.model', 'u.name as unit')->get();
        $otherParts = DB::table('machine_repair_other_parts as rp')
            ->leftJoin('units as u', 'u.id', '=', 'rp.unit_id')
            ->where('rp.repair_id', $repair)->orderBy('rp.id')
            ->select('rp.*', DB::raw('COALESCE(u.name, rp.unit) as unit'))->get();
        $createdBy = DB::table('users')->where('id', $record->created_by)->value('name');
        $updatedBy = DB::table('users')->where('id', $record->updated_by)->value('name');
        $listQuery = $this->listQuery(request());
        return view('repairs.show', compact('record', 'machine', 'plant', 'parts', 'otherParts', 'createdBy', 'updatedBy', 'listQuery'));
    }

    public function create()
    {
        return $this->form();
    }

    public function edit(int $repair)
    {
        return $this->form($this->repair($repair));
    }

    private function form($record = null)
    {
        $plants = $this->selectablePlants();
        $machines = DB::table('machines')->whereIn('plant_id', $plants->pluck('id'))->orderBy('name')->orderBy('control_no')->get();
        $parts = DB::table('parts as p')->leftJoin('current_stocks as s', 's.item_id', '=', 'p.id')
            ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')->whereIn('p.plant_id', $plants->pluck('id'))
            ->select('p.id', 'p.name', 'p.model', 'p.plant_id', 'p.is_active', 's.qty as stock', 'u.name as unit')->orderBy('p.name')->get();
        $selectedParts = $record ? DB::table('machine_repair_parts')->where('repair_id', $record->id)->get()->map(fn ($part) => (array) $part)->all() : [];
        $selectedOtherParts = $record ? DB::table('machine_repair_other_parts')->where('repair_id', $record->id)->orderBy('id')->get()->map(fn ($part) => (array) $part)->all() : [];
        $units = DB::table('units')->orderBy('name')->get(['id', 'name']);
        $listQuery = $this->listQuery(request());
        return view('repairs.form', compact('record', 'plants', 'machines', 'parts', 'units', 'selectedParts', 'selectedOtherParts', 'listQuery'));
    }

    public function store(Request $request)
    {
        return $this->save($request);
    }

    public function update(Request $request, int $repair)
    {
        return $this->save($request, $this->repair($repair));
    }

    private function save(Request $request, $record = null)
    {
        $data = $request->validate([
            'plant_id' => ['required', $this->plantValidationRule()],
            'machine_id' => ['required', Rule::exists('machines', 'id')->where('plant_id', $request->input('plant_id'))],
            'repair_date' => 'required|date',
            'problem_found_date' => 'nullable|date|before_or_equal:repair_date',
            'machine_condition' => 'nullable|in:stopped,abnormal,normal',
            'completed_date' => 'nullable|date|after_or_equal:repair_date',
            'status' => 'required|in:open,in_progress,completed',
            'problem' => 'required|string|max:5000',
            'cause' => 'nullable|string|max:5000',
            'work_performed' => 'nullable|string|max:5000',
            'repair_result' => 'nullable|string|max:5000',
            'repair_type' => 'required|in:internal,supplier',
            'repaired_by' => 'nullable|string|max:255',
            'supplier_name' => 'required_if:repair_type,supplier|nullable|string|max:255',
            'supplier_cost' => 'nullable|numeric|min:0|max:9999999999999|decimal:0,2',
            'invoice_reference' => 'nullable|string|max:255',
            'remarks' => 'nullable|string|max:5000',
            'parts' => 'nullable|array',
            'parts.*.part_id' => ['required', 'distinct', Rule::exists('parts', 'id')->where('plant_id', $request->input('plant_id'))],
            'parts.*.qty' => 'required|integer|min:1|max:2147483647',
            'parts.*.remark' => 'nullable|string|max:255',
            'other_parts' => 'nullable|array',
            'other_parts.*.name' => 'required|string|max:255',
            'other_parts.*.model' => 'nullable|string|max:255',
            'other_parts.*.qty' => 'required|numeric|gt:0|max:9999999999.99|decimal:0,2',
            'other_parts.*.unit' => 'nullable|string|max:50',
            'other_parts.*.unit_id' => 'nullable|integer|exists:units,id',
            'other_parts.*.price' => 'nullable|numeric|min:0|max:9999999999999|decimal:0,2',
            'other_parts.*.included_in_supplier_cost' => 'nullable|boolean',
            'other_parts.*.remark' => 'nullable|string|max:255',
        ]);
        foreach ($data['other_parts'] ?? [] as $index => $part) {
            if (!empty($part['included_in_supplier_cost']) && ($data['repair_type'] !== 'supplier' || ($part['price'] ?? null) !== null)) {
                throw ValidationException::withMessages(["other_parts.$index.included_in_supplier_cost" => 'A part included in the supplier cost must have no separate price and the repair must be performed by a supplier.']);
            }
        }
        if ($record && (int) $record->plant_id !== (int) $data['plant_id']) {
            throw ValidationException::withMessages(['plant_id' => 'The plant cannot be changed after the repair is created.']);
        }
        $items = collect($data['parts'] ?? [])->keyBy('part_id');
        $otherParts = $data['other_parts'] ?? [];
        unset($data['parts'], $data['other_parts']);
        if ($data['repair_type'] !== 'supplier') {
            $data['supplier_name'] = $data['supplier_cost'] = $data['invoice_reference'] = null;
        }
        $id = DB::transaction(function () use ($request, $data, $items, $otherParts, $record) {
            $now = now();
            if ($record) {
                $lockedRepair = DB::table('machine_repairs')->where('id', $record->id)->lockForUpdate()->first();
                $id = $record->id;
                $reference = $lockedRepair->repair_no;
                DB::table('machine_repairs')->where('id', $id)->update($data + ['updated_by' => $request->user()->id, 'updated_at' => $now]);
            } else {
                $plant = DB::table('plants')->where('id', $data['plant_id'])->lockForUpdate()->first();
                $plantCode = match ($plant->name) {
                    'WTY' => 'W',
                    'SLB' => 'S',
                    default => throw ValidationException::withMessages(['plant_id' => 'This plant does not have a repair number code.']),
                };
                $year = (int) \Carbon\Carbon::parse($data['repair_date'])->format('Y');
                $sequence = (int) DB::table('machine_repairs')->where('plant_id', $plant->id)
                    ->where('number_year', $year)->max('number_sequence') + 1;
                $reference = 'RP-'.$plantCode.'-'.$year.'-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
                $id = DB::table('machine_repairs')->insertGetId($data + [
                    'repair_no' => $reference, 'number_year' => $year, 'number_sequence' => $sequence,
                    'created_by' => $request->user()->id, 'updated_by' => $request->user()->id,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            $existing = DB::table('machine_repair_parts')->where('repair_id', $id)->get()->keyBy('part_id');
            $partIds = $existing->keys()->merge($items->keys())->unique()->sort()->values();
            foreach ($partIds as $partId) {
                $old = $existing->get($partId);
                $item = $items->get($partId);
                $qty = (int) ($item['qty'] ?? 0);
                $delta = $qty - (int) ($old->qty ?? 0);
                $stock = DB::table('current_stocks')->where('item_id', $partId)->lockForUpdate()->first();
                if (!$stock || ($delta > 0 && $stock->qty < $delta)) {
                    throw ValidationException::withMessages(['parts' => 'Insufficient stock for one of the selected parts.']);
                }
                $price = $old->price ?? $stock->last_purchase_price;
                if ($delta !== 0) {
                    $this->recordStockMovement($id, $reference, $data, $request, $stock, $delta, $price, $now);
                }
                if ($qty === 0) {
                    DB::table('machine_repair_parts')->where('repair_id', $id)->where('part_id', $partId)->delete();
                } else {
                    DB::table('machine_repair_parts')->updateOrInsert(['repair_id' => $id, 'part_id' => $partId], ['qty' => $qty, 'price' => $price, 'remark' => $item['remark'] ?? null]);
                }
            }
            DB::table('machine_repair_other_parts')->where('repair_id', $id)->delete();
            foreach ($otherParts as $part) {
                DB::table('machine_repair_other_parts')->insert([
                    'repair_id' => $id,
                    'name' => $part['name'],
                    'model' => $part['model'] ?? null,
                    'qty' => $part['qty'],
                    'unit_id' => $part['unit_id'] ?? null,
                    'unit' => !empty($part['unit_id']) ? null : ($part['unit'] ?? null),
                    'price' => $part['price'] ?? null,
                    'included_in_supplier_cost' => !empty($part['included_in_supplier_cost']),
                    'remark' => $part['remark'] ?? null,
                ]);
            }
            return $id;
        });
        return redirect()->route('repairs.show', ['repair' => $id] + $this->listQuery($request))->with('success', 'Repair saved.');
    }

    private function recordStockMovement(int $id, string $reference, array $data, Request $request, $stock, int $delta, $price, $now): void
    {
        $date = $now->toDateString();
        $amount = abs($delta) * (float) $price;
        if ($delta > 0) {
            DB::table('issues')->insert(['issue_no' => $reference, 'repair_id' => $id, 'part_id' => $stock->item_id, 'plant_id' => $data['plant_id'], 'qty' => $delta, 'price' => $price, 'amount' => $amount, 'remark' => 'Machine repair '.$reference, 'issued_date' => $date, 'issue_by' => $request->user()->name, 'created_by' => $request->user()->id, 'created_at' => $now]);
        } else {
            DB::table('stock_adjustments')->insert(['adjustment_no' => $reference, 'part_id' => $stock->item_id, 'plant_id' => $data['plant_id'], 'symbol' => '+', 'qty' => -$delta, 'price' => $price, 'amount' => $amount, 'reason' => 'Returned from machine repair '.$reference, 'adjusted_date' => $date, 'adjusted_by' => $request->user()->name, 'created_by' => $request->user()->id, 'created_at' => $now]);
        }
        DB::table('current_stocks')->where('item_id', $stock->item_id)->update(['qty' => $stock->qty - $delta]);
        $daily = DB::table('daily_stocks')->where('item_id', $stock->item_id)->where('date', $date)->lockForUpdate()->first();
        if ($daily) {
            if ($daily->stock_qty - $delta < 0) throw ValidationException::withMessages(['parts' => 'The daily stock balance is insufficient for this change.']);
            DB::table('daily_stocks')->where('id', $daily->id)->update(['out_qty' => $daily->out_qty + max($delta, 0), 'in_qty' => $daily->in_qty + max(-$delta, 0), 'stock_qty' => $daily->stock_qty - $delta]);
        } else {
            DB::table('daily_stocks')->insert(['item_id' => $stock->item_id, 'date' => $date, 'in_qty' => max(-$delta, 0), 'out_qty' => max($delta, 0), 'stock_qty' => $stock->qty - $delta]);
        }
        $future = DB::table('daily_stocks')->where('item_id', $stock->item_id)->where('date', '>', $date)->lockForUpdate()->get();
        foreach ($future as $day) {
            if ($day->stock_qty - $delta < 0) throw ValidationException::withMessages(['parts' => 'A later daily stock balance would become negative.']);
            DB::table('daily_stocks')->where('id', $day->id)->update(['stock_qty' => $day->stock_qty - $delta]);
        }
    }
}
