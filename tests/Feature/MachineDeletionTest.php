<?php

namespace Tests\Feature;

use App\Models\Machine;
use App\Models\Plant;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MachineDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_machine_with_setup_but_no_history_can_be_deleted(): void
    {
        $role = Role::create(['name' => 'admin', 'description' => 'Admin']);
        $plant = Plant::create(['name' => 'WTY']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $machine = Machine::factory()->create(['plant_id' => $plant->id]);
        DB::table('machine_meters')->insert(['machine_id' => $machine->id, 'type' => 'hour', 'active' => false]);
        DB::table('fuel_machines')->insert(['machine_id' => $machine->id, 'active' => true]);

        $this->actingAs($user)->delete(route('machines.destroy', $machine))->assertRedirect()->assertSessionHas('info');

        $this->assertDatabaseMissing('machines', ['id' => $machine->id]);
        $this->assertDatabaseMissing('machine_meters', ['machine_id' => $machine->id]);
        $this->assertDatabaseMissing('fuel_machines', ['machine_id' => $machine->id]);
    }

    public function test_machine_with_meter_readings_cannot_be_deleted(): void
    {
        $role = Role::create(['name' => 'admin', 'description' => 'Admin']);
        $plant = Plant::create(['name' => 'WTY']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $machine = Machine::factory()->create(['plant_id' => $plant->id]);
        DB::table('machine_meters')->insert(['machine_id' => $machine->id, 'type' => 'hour', 'active' => true]);
        DB::table('machine_meter_readings')->insert(['machine_id' => $machine->id, 'date' => '2026-01-01', 'reading' => 100]);

        $this->actingAs($user)->delete(route('machines.destroy', $machine))->assertRedirect()->assertSessionHas('error');

        $this->assertDatabaseHas('machines', ['id' => $machine->id]);
        $this->assertDatabaseHas('machine_meter_readings', ['machine_id' => $machine->id, 'reading' => 100]);
        $this->assertDatabaseHas('machine_meters', ['machine_id' => $machine->id]);
    }

    public function test_machine_with_fuel_usage_cannot_be_deleted(): void
    {
        $role = Role::create(['name' => 'admin', 'description' => 'Admin']);
        $plant = Plant::create(['name' => 'WTY']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $machine = Machine::factory()->create(['plant_id' => $plant->id]);
        $day = DB::table('fuel_days')->insertGetId(['plant_id' => $plant->id, 'date' => '2026-01-01']);
        DB::table('fuel_machines')->insert(['machine_id' => $machine->id, 'active' => true]);
        DB::table('fuel_machine_usages')->insert(['fuel_day_id' => $day, 'machine_id' => $machine->id, 'quantity' => 10]);

        $this->actingAs($user)->delete(route('machines.destroy', $machine))->assertRedirect()->assertSessionHas('error');

        $this->assertDatabaseHas('machines', ['id' => $machine->id]);
        $this->assertDatabaseHas('fuel_machine_usages', ['machine_id' => $machine->id, 'quantity' => 10]);
        $this->assertDatabaseHas('fuel_machines', ['machine_id' => $machine->id]);
    }
}
