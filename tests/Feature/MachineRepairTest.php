<?php

namespace Tests\Feature;

use App\Models\Machine;
use App\Models\Part;
use App\Models\Plant;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MachineRepairTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_page_and_filters_are_preserved_through_detail_and_edit(): void
    {
        $plant = Plant::create(['name' => 'WTY']);
        $role = Role::create(['name' => 'editor', 'description' => 'Editor']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $machine = Machine::factory()->create(['plant_id' => $plant->id, 'name' => 'Generator']);
        $data = [
            'plant_id' => $plant->id, 'machine_id' => $machine->id, 'repair_date' => '2026-01-01',
            'status' => 'open', 'problem' => 'Failure', 'repair_type' => 'internal',
        ];
        $this->actingAs($user);
        for ($i = 0; $i < 11; $i++) {
            $this->post(route('repairs.store'), $data)->assertSessionHasNoErrors();
        }
        $repair = DB::table('machine_repairs')->orderBy('id')->first();
        $filters = ['page' => 2, 'plant_id' => $plant->id, 'machine_name' => 'Generator', 'status' => 'open', 'date_from' => '2026-01-01'];
        $showUrl = route('repairs.show', ['repair' => $repair->id] + $filters);
        $editUrl = route('repairs.edit', ['repair' => $repair->id] + $filters);
        $this->get(route('repairs.index', $filters))->assertOk()->assertSee($showUrl);
        $this->get($showUrl)->assertOk()->assertSee(route('repairs.index', $filters))->assertSee($editUrl);
        $this->get($editUrl)->assertOk()->assertSee($showUrl)->assertSee(route('repairs.update', ['repair' => $repair->id] + $filters));
        $data['status'] = 'completed';
        $this->put(route('repairs.update', ['repair' => $repair->id] + $filters), $data)->assertRedirect($showUrl);
        $this->assertDatabaseHas('machine_repairs', ['id' => $repair->id, 'status' => 'completed']);
    }

    public function test_machine_can_be_corrected_within_the_plant_without_changing_parts_or_stock(): void
    {
        $plant = Plant::create(['name' => 'WTY']);
        $otherPlant = Plant::create(['name' => 'SLB']);
        $all = Plant::create(['name' => 'All']);
        $role = Role::create(['name' => 'editor', 'description' => 'Editor']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $all->id]);
        $first = Machine::factory()->create(['plant_id' => $plant->id, 'name' => 'Original machine']);
        $correct = Machine::factory()->create(['plant_id' => $plant->id, 'name' => 'Correct machine']);
        $otherMachine = Machine::factory()->create(['plant_id' => $otherPlant->id]);
        $part = Part::create(['name' => 'Bearing', 'plant_id' => $plant->id]);
        DB::table('current_stocks')->insert(['item_id' => $part->id, 'qty' => 10, 'last_purchase_price' => 5]);
        $data = [
            'plant_id' => $plant->id, 'machine_id' => $first->id, 'repair_date' => '2026-01-01',
            'status' => 'open', 'problem' => 'Failure', 'repair_type' => 'internal',
            'parts' => [['part_id' => $part->id, 'qty' => 3]],
        ];
        $this->actingAs($user)->post(route('repairs.store'), $data)->assertSessionHasNoErrors();
        $repair = DB::table('machine_repairs')->first();
        $this->get(route('repairs.edit', $repair->id))->assertOk()->assertSee('Correct machine');

        $data['machine_id'] = $correct->id;
        $this->put(route('repairs.update', $repair->id), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('machine_repairs', ['id' => $repair->id, 'machine_id' => $correct->id, 'repair_no' => $repair->repair_no]);
        $this->assertDatabaseHas('current_stocks', ['item_id' => $part->id, 'qty' => 7]);
        $this->assertDatabaseHas('machine_repair_parts', ['repair_id' => $repair->id, 'part_id' => $part->id, 'qty' => 3]);
        $this->assertSame(1, DB::table('issues')->where('repair_id', $repair->id)->count());

        $data['machine_id'] = $otherMachine->id;
        $this->put(route('repairs.update', $repair->id), $data)->assertSessionHasErrors('machine_id');
        $data['plant_id'] = $otherPlant->id;
        $data['parts'] = [];
        $this->put(route('repairs.update', $repair->id), $data)->assertSessionHasErrors('plant_id');
        $this->assertDatabaseHas('machine_repairs', ['id' => $repair->id, 'machine_id' => $correct->id, 'plant_id' => $plant->id]);
        $this->assertDatabaseHas('current_stocks', ['item_id' => $part->id, 'qty' => 7]);
    }

    public function test_index_filters_repair_status_with_other_filters(): void
    {
        $plant = Plant::create(['name' => 'WTY']);
        $role = Role::create(['name' => 'editor', 'description' => 'Editor']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $machine = Machine::factory()->create(['plant_id' => $plant->id, 'name' => 'Generator']);
        $data = ['plant_id' => $plant->id, 'machine_id' => $machine->id, 'repair_date' => '2026-01-01', 'problem' => 'Failure', 'repair_type' => 'internal'];
        $this->actingAs($user);
        foreach (['open', 'in_progress', 'completed'] as $status) {
            $this->post(route('repairs.store'), $data + ['status' => $status])->assertSessionHasNoErrors();
        }
        $response = $this->get(route('repairs.index', ['status' => 'in_progress', 'machine_name' => 'Generator', 'date_from' => '2026-01-01']))->assertOk();
        $this->assertSame(['in_progress'], $response->viewData('repairs')->pluck('status')->all());
        $this->get(route('repairs.index', ['status' => 'invalid']))->assertSessionHasErrors('status');
    }

    public function test_index_filters_machine_name_together_with_repair_dates(): void
    {
        $plant = Plant::create(['name' => 'WTY']);
        $role = Role::create(['name' => 'editor', 'description' => 'Editor']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $generator = Machine::factory()->create(['plant_id' => $plant->id, 'name' => 'Diesel Generator']);
        $compressor = Machine::factory()->create(['plant_id' => $plant->id, 'name' => 'Air Compressor']);
        $data = ['plant_id' => $plant->id, 'status' => 'open', 'problem' => 'Failure', 'repair_type' => 'internal'];
        $this->actingAs($user);
        $this->post(route('repairs.store'), $data + ['machine_id' => $generator->id, 'repair_date' => '2026-01-10'])->assertSessionHasNoErrors();
        $this->post(route('repairs.store'), $data + ['machine_id' => $generator->id, 'repair_date' => '2026-02-10'])->assertSessionHasNoErrors();
        $this->post(route('repairs.store'), $data + ['machine_id' => $compressor->id, 'repair_date' => '2026-01-10'])->assertSessionHasNoErrors();

        $response = $this->get(route('repairs.index', [
            'plant_id' => $plant->id, 'machine_name' => 'Generator', 'date_from' => '2026-01-01', 'date_to' => '2026-01-31',
        ]))->assertOk();
        $this->assertSame(['Diesel Generator'], $response->viewData('repairs')->pluck('machine_name')->all());
        $this->assertSame(['2026-01-10'], $response->viewData('repairs')->pluck('repair_date')->all());
    }

    public function test_index_filters_by_repair_date_range_and_plant(): void
    {
        $wty = Plant::create(['name' => 'WTY']);
        $slb = Plant::create(['name' => 'SLB']);
        $all = Plant::create(['name' => 'All']);
        $role = Role::create(['name' => 'editor', 'description' => 'Editor']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $all->id]);
        $wtyMachine = Machine::factory()->create(['plant_id' => $wty->id]);
        $slbMachine = Machine::factory()->create(['plant_id' => $slb->id]);
        $data = ['plant_id' => $wty->id, 'machine_id' => $wtyMachine->id, 'status' => 'open', 'problem' => 'Failure', 'repair_type' => 'internal'];
        $this->actingAs($user);
        foreach (['2026-01-01', '2026-01-10', '2026-01-20'] as $date) {
            $this->post(route('repairs.store'), $data + ['repair_date' => $date])->assertSessionHasNoErrors();
        }
        $this->post(route('repairs.store'), array_merge($data, ['plant_id' => $slb->id, 'machine_id' => $slbMachine->id, 'repair_date' => '2026-01-10']))->assertSessionHasNoErrors();

        $response = $this->get(route('repairs.index', ['plant_id' => $wty->id, 'date_from' => '2026-01-10', 'date_to' => '2026-01-20']))->assertOk();
        $this->assertSame(['2026-01-20', '2026-01-10'], $response->viewData('repairs')->pluck('repair_date')->all());
        $response = $this->get(route('repairs.index', ['date_to' => '2026-01-01']))->assertOk();
        $this->assertSame(['2026-01-01'], $response->viewData('repairs')->pluck('repair_date')->all());
        $this->get(route('repairs.index', ['date_from' => '2026-01-20', 'date_to' => '2026-01-10']))->assertSessionHasErrors('date_to');
    }

    public function test_repair_numbers_are_sequenced_by_plant_and_repair_year_and_remain_stable(): void
    {
        $wty = Plant::create(['name' => 'WTY']);
        $slb = Plant::create(['name' => 'SLB']);
        $all = Plant::create(['name' => 'All']);
        $role = Role::create(['name' => 'editor', 'description' => 'Editor']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $all->id]);
        $wtyMachine = Machine::factory()->create(['plant_id' => $wty->id]);
        $slbMachine = Machine::factory()->create(['plant_id' => $slb->id]);
        $data = ['plant_id' => $wty->id, 'machine_id' => $wtyMachine->id, 'repair_date' => '2026-01-01', 'status' => 'open', 'problem' => 'Failure', 'repair_type' => 'internal'];

        $this->actingAs($user)->post(route('repairs.store'), $data)->assertSessionHasNoErrors();
        $first = DB::table('machine_repairs')->where('repair_no', 'RP-W-2026-0001')->first();
        $this->assertNotNull($first);
        $this->post(route('repairs.store'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('machine_repairs', ['repair_no' => 'RP-W-2026-0002']);
        $data['plant_id'] = $slb->id;
        $data['machine_id'] = $slbMachine->id;
        $this->post(route('repairs.store'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('machine_repairs', ['repair_no' => 'RP-S-2026-0001']);
        $data['plant_id'] = $wty->id;
        $data['machine_id'] = $wtyMachine->id;
        $data['repair_date'] = '2027-01-01';
        $this->post(route('repairs.store'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('machine_repairs', ['repair_no' => 'RP-W-2027-0001']);
        $this->put(route('repairs.update', $first->id), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('machine_repairs', ['id' => $first->id, 'repair_no' => 'RP-W-2026-0001']);
    }

    public function test_other_part_uses_a_unit_from_master_and_preserves_the_relationship(): void
    {
        $plant = Plant::create(['name' => 'WTY']);
        $role = Role::create(['name' => 'admin', 'description' => 'Admin']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $machine = Machine::factory()->create(['plant_id' => $plant->id]);
        $unit = Unit::create(['name' => 'Pieces']);
        $data = [
            'plant_id' => $plant->id, 'machine_id' => $machine->id, 'repair_date' => '2026-01-01',
            'status' => 'open', 'problem' => 'Failure', 'repair_type' => 'internal',
            'other_parts' => [['name' => 'Seal', 'qty' => 2, 'unit_id' => $unit->id]],
        ];
        $this->actingAs($user)->post(route('repairs.store'), $data)->assertSessionHasNoErrors();
        $id = DB::table('machine_repairs')->value('id');
        $this->assertDatabaseHas('machine_repair_other_parts', ['repair_id' => $id, 'unit_id' => $unit->id]);
        $unit->update(['name' => 'Pcs']);
        $this->get(route('repairs.show', $id))->assertOk()->assertSee('2 Pcs');
        $this->get(route('repairs.edit', $id))->assertOk()->assertSee('Pcs');
        $this->delete(route('units.destroy', $unit))->assertSessionHas('error');
        $this->assertDatabaseHas('units', ['id' => $unit->id]);

        $data['other_parts'][0]['unit_id'] = 99999;
        $this->put(route('repairs.update', $id), $data)->assertSessionHasErrors('other_parts.0.unit_id');
        $this->assertDatabaseHas('machine_repair_other_parts', ['repair_id' => $id, 'unit_id' => $unit->id]);
    }

    public function test_other_parts_can_be_edited_without_stock_changes_and_unknown_costs_are_marked(): void
    {
        $plant = Plant::create(['name' => 'WTY']);
        $role = Role::create(['name' => 'editor', 'description' => 'Editor']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $machine = Machine::factory()->create(['plant_id' => $plant->id]);
        $data = [
            'plant_id' => $plant->id, 'machine_id' => $machine->id, 'repair_date' => '2026-01-01',
            'status' => 'open', 'problem' => 'Failure', 'repair_type' => 'supplier',
            'supplier_name' => 'Supplier', 'supplier_cost' => '20',
            'other_parts' => [
                ['name' => 'Seal', 'qty' => '2', 'unit' => 'pcs', 'price' => '3.50'],
                ['name' => 'Gasket', 'qty' => '1', 'included_in_supplier_cost' => '1'],
                ['name' => 'Wire', 'qty' => '1.5', 'unit' => 'm'],
            ],
        ];
        $this->actingAs($user)->post(route('repairs.store'), $data)->assertSessionHasNoErrors();
        $id = DB::table('machine_repairs')->value('id');
        $this->assertSame(3, DB::table('machine_repair_other_parts')->where('repair_id', $id)->count());
        $this->assertSame(0, DB::table('issues')->count());
        $this->get(route('repairs.show', $id))->assertOk()->assertSee('27.00 (incomplete)')
            ->assertSee('Included in supplier cost')->assertSee('Unknown');

        $data['other_parts'] = [['name' => 'Seal', 'qty' => '3', 'price' => '3.50']];
        $this->put(route('repairs.update', $id), $data)->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('machine_repair_other_parts')->where('repair_id', $id)->count());
        $this->get(route('repairs.show', $id))->assertOk()->assertSee('30.50')->assertDontSee('(incomplete)');

        $data['other_parts'] = [];
        $this->put(route('repairs.update', $id), $data)->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('machine_repair_other_parts')->count());
        $this->assertSame(0, DB::table('stock_adjustments')->count());
    }

    public function test_supplier_included_other_part_cannot_also_have_a_separate_price(): void
    {
        $plant = Plant::create(['name' => 'WTY']);
        $role = Role::create(['name' => 'editor', 'description' => 'Editor']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $machine = Machine::factory()->create(['plant_id' => $plant->id]);
        $this->actingAs($user)->post(route('repairs.store'), [
            'plant_id' => $plant->id, 'machine_id' => $machine->id, 'repair_date' => '2026-01-01',
            'status' => 'open', 'problem' => 'Failure', 'repair_type' => 'supplier', 'supplier_name' => 'Supplier',
            'other_parts' => [['name' => 'Seal', 'qty' => 1, 'price' => 5, 'included_in_supplier_cost' => 1]],
        ])->assertSessionHasErrors('other_parts.0.included_in_supplier_cost');
        $this->assertSame(0, DB::table('machine_repairs')->count());
    }

    public function test_repair_parts_are_issued_returned_and_rolled_back_when_stock_is_insufficient(): void
    {
        $plant = Plant::create(['name' => 'WTY']);
        $role = Role::create(['name' => 'editor', 'description' => 'Editor']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $machine = Machine::factory()->create(['plant_id' => $plant->id]);
        $part = Part::create(['name' => 'Bearing', 'plant_id' => $plant->id]);
        DB::table('current_stocks')->insert(['item_id' => $part->id, 'qty' => 10, 'last_purchase_price' => 5]);
        $data = [
            'plant_id' => $plant->id, 'machine_id' => $machine->id, 'repair_date' => '2026-01-01',
            'status' => 'open', 'problem' => 'Failure', 'repair_type' => 'supplier',
            'supplier_name' => 'Supplier', 'supplier_cost' => 20,
            'problem_found_date' => '2025-12-31', 'machine_condition' => 'stopped',
            'cause' => 'Bearing wear', 'repair_result' => 'Tested successfully',
            'parts' => [['part_id' => $part->id, 'qty' => 3]],
        ];

        $this->actingAs($user)->post(route('repairs.store'), $data)->assertSessionHasNoErrors();
        $id = DB::table('machine_repairs')->value('id');
        $this->assertDatabaseHas('current_stocks', ['item_id' => $part->id, 'qty' => 7]);
        $this->assertDatabaseHas('issues', ['repair_id' => $id, 'part_id' => $part->id, 'qty' => 3]);
        $this->assertDatabaseHas('machine_repairs', [
            'id' => $id, 'problem_found_date' => '2025-12-31', 'machine_condition' => 'stopped',
            'cause' => 'Bearing wear', 'repair_result' => 'Tested successfully',
        ]);
        $this->get(route('repairs.show', $id))->assertOk()->assertSee('35.00')
            ->assertSee('Bearing wear')->assertSee('Tested successfully')->assertSee('Stopped');

        $data['parts'][0]['qty'] = 1;
        $this->put(route('repairs.update', $id), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('current_stocks', ['item_id' => $part->id, 'qty' => 9]);
        $this->assertDatabaseHas('stock_adjustments', ['part_id' => $part->id, 'symbol' => '+', 'qty' => 2]);

        $data['parts'][0]['qty'] = 30;
        $this->put(route('repairs.update', $id), $data)->assertSessionHasErrors('parts');
        $this->assertDatabaseHas('current_stocks', ['item_id' => $part->id, 'qty' => 9]);
        $this->assertDatabaseHas('machine_repair_parts', ['repair_id' => $id, 'part_id' => $part->id, 'qty' => 1]);
    }

    public function test_problem_found_date_cannot_be_after_repair_date(): void
    {
        $plant = Plant::create(['name' => 'WTY']);
        $role = Role::create(['name' => 'editor', 'description' => 'Editor']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $machine = Machine::factory()->create(['plant_id' => $plant->id]);
        $this->actingAs($user)->post(route('repairs.store'), [
            'plant_id' => $plant->id, 'machine_id' => $machine->id,
            'problem_found_date' => '2026-01-02', 'repair_date' => '2026-01-01',
            'status' => 'open', 'problem' => 'Failure', 'repair_type' => 'internal',
        ])->assertSessionHasErrors('problem_found_date');
    }

    public function test_viewer_cannot_create_repairs(): void
    {
        $plant = Plant::create(['name' => 'WTY']);
        $role = Role::create(['name' => 'viewer', 'description' => 'Viewer']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $this->actingAs($user)->get(route('repairs.create'))->assertForbidden();
    }
}
