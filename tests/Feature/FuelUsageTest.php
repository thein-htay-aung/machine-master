<?php

namespace Tests\Feature;

use App\Models\Machine;
use App\Models\Plant;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FuelUsageTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_running_hours_are_preserved_when_fuel_is_edited(): void
    {
        $role = Role::create(['name' => 'editor', 'description' => 'Editor']);
        $plant = Plant::create(['name' => 'WTY']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $machine = Machine::factory()->create(['plant_id' => $plant->id]);
        $this->actingAs($user)->post(route('fuel.setup.save'), ['plant_id' => $plant->id, 'opening_balance' => '100.00', 'machines' => [$machine->id], 'categories' => [$machine->id => 'generator']])->assertRedirect();
        $this->post(route('fuel.save'), ['plant_id' => $plant->id, 'date' => '2026-01-01', 'usage' => [$machine->id => 10]])->assertRedirect();
        \Illuminate\Support\Facades\DB::table('fuel_machine_usages')->where('machine_id', $machine->id)->update(['running_hours' => 1.5]);
        $this->post(route('fuel.save'), ['plant_id' => $plant->id, 'date' => '2026-01-01', 'usage' => [$machine->id => 20]])->assertRedirect();
        $this->assertDatabaseHas('fuel_machine_usages', ['machine_id' => $machine->id, 'quantity' => 20, 'running_hours' => 1.5]);
    }

    public function test_backdated_entries_update_later_balances_and_other_details(): void
    {
        $role = Role::create(['name' => 'editor', 'description' => 'Editor']);
        $plant = Plant::create(['name' => 'WTY']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $machine = Machine::factory()->create(['plant_id' => $plant->id]);
        $this->actingAs($user)->post(route('fuel.setup.save'), ['plant_id' => $plant->id, 'opening_balance' => '100.00', 'machines' => [$machine->id], 'categories' => [$machine->id => 'generator']])->assertRedirect();
        $this->post(route('fuel.save'), ['plant_id' => $plant->id, 'date' => '2026-02-01', 'usage' => [$machine->id => '10.25'], 'others' => [['purpose' => 'Car', 'car_number' => 'YGN-1234', 'quantity' => '5.25']]])->assertRedirect();
        $this->post(route('fuel.save'), ['plant_id' => $plant->id, 'date' => '2026-01-15', 'received' => '20.00', 'usage' => [$machine->id => '4.50']])->assertRedirect();
        $this->get(route('fuel.index', ['plant_id' => $plant->id, 'month' => '2026-02']))->assertOk()->assertSee('115.50 L')->assertSee('100.00 L')->assertSee('YGN-1234');
    }

    public function test_plant_access_and_machine_assignment_are_enforced(): void
    {
        $role = Role::create(['name' => 'editor', 'description' => 'Editor']);
        $plant = Plant::create(['name' => 'WTY']);
        $other = Plant::create(['name' => 'SLB']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $machine = Machine::factory()->create(['plant_id' => $other->id]);
        $this->actingAs($user)->get(route('fuel.index', ['plant_id' => $other->id]))->assertForbidden();
        $this->post(route('fuel.setup.save'), ['plant_id' => $plant->id, 'opening_balance' => 100, 'machines' => [$machine->id]])->assertSessionHasErrors('machines.0');
        $this->post(route('fuel.save'), ['plant_id' => $plant->id, 'date' => '2026-01-01', 'usage' => [$machine->id => 5]])->assertStatus(422);
    }
}
