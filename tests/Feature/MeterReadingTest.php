<?php

namespace Tests\Feature;

use App\Models\Machine;
use App\Models\Plant;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MeterReadingTest extends TestCase
{
    use RefreshDatabase;

    public function test_fuel_report_uses_latest_earlier_reading_across_months(): void
    {
        $role = Role::create(['name' => 'editor', 'description' => 'Editor']);
        $plant = Plant::create(['name' => 'WTY']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $machine = Machine::factory()->create(['plant_id' => $plant->id]);
        $this->actingAs($user)->post(route('meters.setup.save'), ['plant_id' => $plant->id, 'types' => [$machine->id => 'hour'], 'categories' => [$machine->id => 'generator']]);
        $this->post(route('fuel.setup.save'), ['plant_id' => $plant->id, 'opening_balance' => 1000, 'machines' => [$machine->id], 'categories' => [$machine->id => 'generator']]);
        $this->post(route('meters.save'), ['plant_id' => $plant->id, 'date' => '2026-01-02', 'readings' => [$machine->id => 300]]);
        $this->post(route('meters.save'), ['plant_id' => $plant->id, 'date' => '2026-12-01', 'readings' => [$machine->id => 520]]);
        $this->post(route('fuel.save'), ['plant_id' => $plant->id, 'date' => '2026-12-01', 'usage' => [$machine->id => 50]]);

        $response = $this->get(route('meters.fuel-report', ['plant_id' => $plant->id, 'month' => '2026-12']))->assertOk();
        $entry = $response->viewData('rows')['2026-12-01'][$machine->id];
        $this->assertEquals(220, $entry['hours']);
        $this->assertSame('2026-01-02', $entry['previous_date']);
        $this->assertNull($entry['rate']);
        $summary = $response->viewData('summaries')[$machine->id];
        $this->assertSame(22000, $summary['hours']);
        $this->assertEqualsWithDelta(50 / 220, $summary['rate'], 0.000001);
    }

    public function test_not_used_meters_are_hidden_but_their_readings_are_preserved(): void
    {
        $role = Role::create(['name' => 'editor', 'description' => 'Editor']);
        $plant = Plant::create(['name' => 'WTY']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $machine = Machine::factory()->create(['plant_id' => $plant->id, 'name' => 'Generator 100 kVA']);

        $this->actingAs($user)->post(route('meters.setup.save'), ['plant_id' => $plant->id, 'types' => [$machine->id => 'hour'], 'categories' => [$machine->id => 'generator']])->assertRedirect();
        $this->post(route('meters.save'), ['plant_id' => $plant->id, 'date' => '2026-01-01', 'readings' => [$machine->id => 300]])->assertRedirect();
        $this->post(route('meters.setup.save'), ['plant_id' => $plant->id, 'types' => [$machine->id => '']])->assertRedirect();

        $this->get(route('meters.index', ['plant_id' => $plant->id, 'month' => '2026-01']))
            ->assertOk()->assertDontSee('Generator 100 kVA');
        $this->assertDatabaseHas('machine_meter_readings', ['machine_id' => $machine->id, 'date' => '2026-01-01', 'reading' => 300]);

        $this->post(route('meters.setup.save'), ['plant_id' => $plant->id, 'types' => [$machine->id => 'hour'], 'categories' => [$machine->id => 'generator']])->assertRedirect();
        $this->get(route('meters.index', ['plant_id' => $plant->id, 'month' => '2026-01']))
            ->assertOk()->assertSee('Generator 100 kVA')->assertSee('R: 300');
    }

    public function test_daily_fuel_rate_requires_a_previous_day_reading_and_positive_hours(): void
    {
        $role = Role::create(['name' => 'editor', 'description' => 'Editor']);
        $plant = Plant::create(['name' => 'WTY']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $machine = Machine::factory()->create(['plant_id' => $plant->id]);
        $this->actingAs($user)->post(route('meters.setup.save'), ['plant_id' => $plant->id, 'types' => [$machine->id => 'hour'], 'categories' => [$machine->id => 'generator']]);
        $this->post(route('fuel.setup.save'), ['plant_id' => $plant->id, 'opening_balance' => 1000, 'machines' => [$machine->id], 'categories' => [$machine->id => 'generator']]);
        foreach (['2025-12-31' => 100, '2026-01-01' => 110, '2026-01-03' => 120, '2026-01-04' => 120] as $date => $reading) {
            $this->post(route('meters.save'), ['plant_id' => $plant->id, 'date' => $date, 'readings' => [$machine->id => $reading]]);
        }
        foreach (['2026-01-01', '2026-01-03', '2026-01-04'] as $date) {
            $this->post(route('fuel.save'), ['plant_id' => $plant->id, 'date' => $date, 'usage' => [$machine->id => 20]]);
        }
        $rows = $this->get(route('meters.fuel-report', ['plant_id' => $plant->id, 'machine_id' => $machine->id, 'month' => '2026-01']))
            ->assertOk()->viewData('rows');
        $this->assertEquals(2, $rows['2026-01-01'][$machine->id]['rate']);
        $this->assertNull($rows['2026-01-03'][$machine->id]['rate']);
        $this->assertNull($rows['2026-01-04'][$machine->id]['rate']);
    }

    public function test_fuel_report_shows_multiple_machines_for_the_selected_plant(): void
    {
        $role = Role::create(['name' => 'editor', 'description' => 'Editor']);
        $plant = Plant::create(['name' => 'WTY']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $first = Machine::factory()->create(['plant_id' => $plant->id, 'name' => 'Generator One']);
        $second = Machine::factory()->create(['plant_id' => $plant->id, 'name' => 'Generator Two']);
        $this->actingAs($user)->post(route('meters.setup.save'), ['plant_id' => $plant->id, 'types' => [$first->id => 'hour', $second->id => 'hour'], 'categories' => [$first->id => 'generator', $second->id => 'generator']]);
        $this->post(route('fuel.setup.save'), ['plant_id' => $plant->id, 'opening_balance' => 100, 'machines' => [$first->id, $second->id], 'categories' => [$first->id => 'generator', $second->id => 'generator']]);
        $response = $this->get(route('meters.fuel-report', ['plant_id' => $plant->id, 'month' => '2026-01']))->assertOk();
        $response->assertSee('Generator One')->assertSee('Generator Two');
        $this->assertArrayHasKey($first->id, $response->viewData('rows')['2026-01-01']);
        $this->assertArrayHasKey($second->id, $response->viewData('rows')['2026-01-01']);
    }

    public function test_backdated_meter_readings_recalculate_and_reject_invalid_order(): void
    {
        $role = Role::create(['name' => 'editor', 'description' => 'Editor']);
        $plant = Plant::create(['name' => 'WTY']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $machine = Machine::factory()->create(['plant_id' => $plant->id]);
        $this->actingAs($user)->post(route('meters.setup.save'), ['plant_id' => $plant->id, 'types' => [$machine->id => 'hour'], 'categories' => [$machine->id => 'generator']])->assertRedirect();
        $this->post(route('meters.save'), ['plant_id' => $plant->id, 'date' => '2026-01-03', 'readings' => [$machine->id => 310]])->assertRedirect();
        $this->post(route('meters.save'), ['plant_id' => $plant->id, 'date' => '2026-01-01', 'readings' => [$machine->id => 300]])->assertRedirect();
        $this->post(route('meters.save'), ['plant_id' => $plant->id, 'date' => '2026-01-02', 'readings' => [$machine->id => 305]])->assertRedirect();
        $response = $this->get(route('meters.index', ['plant_id' => $plant->id, 'month' => '2026-01']))->assertOk();
        $rows = $response->viewData('rows');
        $this->assertEquals(5, $rows['2026-01-03'][$machine->id]['difference']);
        $this->post(route('meters.save'), ['plant_id' => $plant->id, 'date' => '2026-01-02', 'readings' => [$machine->id => 315]])->assertSessionHasErrors('readings.'.$machine->id);
    }
}
