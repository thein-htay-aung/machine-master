<?php

namespace Tests\Feature;

use App\Models\Machine;
use App\Models\Plant;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MachineUsageCategoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_meter_columns_are_ordered_by_category_then_name(): void
    {
        $role = Role::create(['name' => 'editor', 'description' => 'Editor']);
        $plant = Plant::create(['name' => 'WTY']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $generator = Machine::factory()->create(['plant_id' => $plant->id, 'name' => 'A generator', 'usage_group' => 'generator']);
        $compressorZ = Machine::factory()->create(['plant_id' => $plant->id, 'name' => 'Z compressor', 'usage_group' => 'compressor']);
        $compressorA = Machine::factory()->create(['plant_id' => $plant->id, 'name' => 'B compressor', 'usage_group' => 'compressor']);
        foreach ([$generator, $compressorZ, $compressorA] as $machine) {
            \Illuminate\Support\Facades\DB::table('machine_meters')->insert(['machine_id' => $machine->id, 'type' => 'hour', 'active' => true]);
        }

        $response = $this->actingAs($user)->get(route('meters.index', ['plant_id' => $plant->id, 'month' => '2026-01']))->assertOk();
        $this->assertSame([$compressorA->id, $compressorZ->id, $generator->id], $response->viewData('meters')->pluck('id')->all());
    }

    public function test_electrical_category_supports_both_hour_and_count_meters(): void
    {
        $role = Role::create(['name' => 'editor', 'description' => 'Editor']);
        $plant = Plant::create(['name' => 'WTY']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $counter = Machine::factory()->create(['plant_id' => $plant->id, 'name' => 'Blackout Counter']);
        $uptime = Machine::factory()->create(['plant_id' => $plant->id, 'name' => 'Up Time Meter']);

        $this->actingAs($user)->post(route('meters.setup.save'), [
            'plant_id' => $plant->id,
            'types' => [$counter->id => 'oltc', $uptime->id => 'hour'],
            'categories' => [$counter->id => 'electrical', $uptime->id => 'electrical'],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('machines', ['id' => $counter->id, 'usage_group' => 'electrical']);
        $this->assertDatabaseHas('machines', ['id' => $uptime->id, 'usage_group' => 'electrical']);
        $this->assertDatabaseHas('machine_meters', ['machine_id' => $counter->id, 'type' => 'oltc']);
        $this->assertDatabaseHas('machine_meters', ['machine_id' => $uptime->id, 'type' => 'hour']);
        $this->get(route('meters.edit', ['plant_id' => $plant->id, 'date' => '2026-01-01']))
            ->assertOk()->assertSee('Electrical')->assertSee('Blackout Counter')->assertSee('Up Time Meter');
        $this->get(route('meters.index', ['plant_id' => $plant->id, 'month' => '2026-01']))
            ->assertOk()->assertSee('Electrical running hours')->assertSee('Electrical counts');
    }

    public function test_fuel_setup_saves_category_and_groups_daily_inputs(): void
    {
        $role = Role::create(['name' => 'editor', 'description' => 'Editor']);
        $plant = Plant::create(['name' => 'WTY']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $machine = Machine::factory()->create(['plant_id' => $plant->id, 'name' => 'Utility unit']);

        $this->actingAs($user)->post(route('fuel.setup.save'), [
            'plant_id' => $plant->id,
            'opening_balance' => 100,
            'machines' => [$machine->id],
            'categories' => [$machine->id => 'water'],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('machines', ['id' => $machine->id, 'usage_group' => 'water']);
        $this->get(route('fuel.edit', ['plant_id' => $plant->id, 'date' => '2026-01-01']))
            ->assertOk()->assertSee('Water')->assertSee('Utility unit');
    }

    public function test_fuel_setup_rejects_category_changes_for_unselected_machines(): void
    {
        $role = Role::create(['name' => 'editor', 'description' => 'Editor']);
        $plant = Plant::create(['name' => 'WTY']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $machine = Machine::factory()->create(['plant_id' => $plant->id]);

        $this->actingAs($user)->post(route('fuel.setup.save'), [
            'plant_id' => $plant->id,
            'opening_balance' => 100,
            'categories' => [$machine->id => 'water'],
        ])->assertStatus(422);
    }
}
