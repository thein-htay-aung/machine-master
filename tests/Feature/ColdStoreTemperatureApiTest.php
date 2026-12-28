<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use App\Models\Plant;
use App\Models\Role;
use App\Models\User;
use Tests\TestCase;

class ColdStoreTemperatureApiTest extends TestCase
{
    use RefreshDatabase;

    private function readings(): array
    {
        return collect(array_keys(config('cold_stores.stores')))
            ->map(fn ($store) => ['cold_store' => $store, 'temperature' => -10])->all();
    }

    private function statuses(): array
    {
        return collect(array_keys(config('cold_stores.equipment_groups')))
            ->mapWithKeys(fn ($group) => [$group => [
                'compressor' => true, 'condenser' => false, 'evaporator' => null,
                'defrost' => false, 'power' => false,
            ]])->all();
    }

    public function test_plc_status_depends_on_when_the_latest_request_was_received(): void
    {
        $plant = Plant::create(['name' => 'WTY']);
        $role = Role::create(['name' => 'viewer', 'description' => 'Viewer']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $this->travelTo(\Carbon\Carbon::parse('2026-01-01 10:00:00'));
        $this->actingAs($user)->get(route('cold-stores.index'))->assertOk()->assertSee('Offline');

        config(['cold_stores.api_key' => 'test-key']);
        $this->postJson('/api/cold-store-temperatures', [
            'recorded_at' => '2026-01-01 09:00:00',
            'readings' => $this->readings(),
        ], ['X-API-Key' => 'test-key'])->assertCreated();
        $this->get(route('cold-stores.index'))->assertOk()->assertSee('Online');
        $this->travel(4)->minutes();
        $this->get(route('cold-stores.index'))->assertOk()->assertSee('Offline');
    }

    public function test_equipment_history_filters_group_and_date_and_preserves_unknown_states(): void
    {
        $plant = Plant::create(['name' => 'WTY']);
        $role = Role::create(['name' => 'viewer', 'description' => 'Viewer']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        DB::table('cold_store_equipment_logs')->insert([
            ['equipment_group' => 'cs_2', 'recorded_at' => '2026-01-01 10:05:30', 'power' => 1, 'compressor' => 0, 'condenser' => null, 'evaporator' => 1, 'defrost' => 0],
            ['equipment_group' => 'cs_3', 'recorded_at' => '2026-01-01 10:05:00', 'power' => 0, 'compressor' => null, 'condenser' => null, 'evaporator' => null, 'defrost' => null],
            ['equipment_group' => 'cs_2', 'recorded_at' => '2026-01-02 10:05:00', 'power' => 0, 'compressor' => null, 'condenser' => null, 'evaporator' => null, 'defrost' => null],
        ]);

        $response = $this->actingAs($user)->get(route('cold-stores.index', ['date' => '2026-01-01', 'equipment_group' => 'cs_2']))->assertOk();
        $chart = $response->viewData('equipmentChart');
        $this->assertCount(1, $chart);
        $this->assertSame('10:05:30', $chart[0]['time']);
        $this->assertEquals(605.5, $chart[0]['minute']);
        $this->assertTrue($chart[0]['power']);
        $this->assertFalse($chart[0]['compressor']);
        $this->assertNull($chart[0]['condenser']);
        $response->assertSee('cold-store-equipment-chart');
        $this->get(route('cold-stores.index', ['equipment_group' => 'invalid']))->assertSessionHasErrors('equipment_group');
    }

    public function test_estimated_running_hours_exclude_gaps_unknowns_and_other_groups(): void
    {
        $plant = Plant::create(['name' => 'WTY']);
        $role = Role::create(['name' => 'viewer', 'description' => 'Viewer']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $samples = [
            ['2025-12-31 23:57:00', 1, 1, null],
            ['2026-01-01 00:02:00', 0, 1, 1],
            ['2026-01-01 00:07:00', 1, 0, 0],
            ['2026-01-01 00:20:00', 1, 1, 1],
            ['2026-01-01 23:57:00', 1, 0, null],
            ['2026-01-02 00:02:00', 0, 1, 1],
        ];
        foreach ($samples as [$date, $power, $compressor, $condenser]) {
            DB::table('cold_store_equipment_logs')->insert([
                'equipment_group' => 'cs_2', 'recorded_at' => $date, 'power' => $power,
                'compressor' => $compressor, 'condenser' => $condenser, 'evaporator' => null, 'defrost' => 0,
            ]);
        }
        DB::table('cold_store_equipment_logs')->insert(['equipment_group' => 'cs_3', 'recorded_at' => '2026-01-01 00:04:00', 'power' => 1]);
        $response = $this->actingAs($user)->get(route('cold-stores.index', ['date' => '2026-01-01', 'equipment_group' => 'cs_2']))->assertOk();
        $totals = $response->viewData('equipmentTotals');
        $this->assertSame(['on_seconds' => 300, 'covered_seconds' => 600], $totals['power']);
        $this->assertSame(['on_seconds' => 420, 'covered_seconds' => 600], $totals['compressor']);
        $this->assertSame(['on_seconds' => 300, 'covered_seconds' => 300], $totals['condenser']);
        $this->assertSame(['on_seconds' => 0, 'covered_seconds' => 0], $totals['evaporator']);
        $response->assertSee('0.08 h')->assertSee('0.12 h')->assertDontSee('Covered:');
    }

    public function test_equipment_values_are_unknown_when_offline_or_outdated(): void
    {
        $plant = Plant::create(['name' => 'WTY']);
        $role = Role::create(['name' => 'viewer', 'description' => 'Viewer']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $this->travelTo(\Carbon\Carbon::parse('2026-01-01 10:00:00'));
        config(['cold_stores.api_key' => 'test-key']);
        $statuses = $this->statuses();
        foreach ($statuses as &$status) $status['evaporator'] = true;
        unset($status);
        $headers = ['X-API-Key' => 'test-key'];
        $this->postJson('/api/cold-store-temperatures', ['readings' => $this->readings(), 'machine_status' => $statuses], $headers)->assertCreated();
        $this->actingAs($user)->get(route('cold-stores.index'))->assertOk()->assertSee('aria-label="Evaporator: ON"', false);

        $this->travel(4)->minutes();
        $this->get(route('cold-stores.index'))->assertOk()->assertSee('aria-label="Evaporator: Unknown"', false)->assertDontSee('aria-label="Evaporator: ON"', false);
        $this->assertDatabaseHas('cold_store_equipment_statuses', ['equipment_group' => 'cs_1_cold_a', 'evaporator' => true]);

        $this->postJson('/api/cold-store-temperatures', ['readings' => $this->readings()], $headers)->assertCreated();
        $this->get(route('cold-stores.index'))->assertOk()->assertSee('Online')->assertSee('aria-label="Evaporator: Unknown"', false);
        $this->postJson('/api/cold-store-temperatures', ['readings' => $this->readings(), 'machine_status' => $statuses], $headers)->assertCreated();
        $this->get(route('cold-stores.index'))->assertOk()->assertSee('aria-label="Evaporator: ON"', false);
    }

    public function test_latest_values_update_each_minute_and_history_is_saved_every_five_minutes(): void
    {
        config(['cold_stores.api_key' => 'test-key']);
        $headers = ['X-API-Key' => 'test-key'];
        $readings = $this->readings();
        $statuses = $this->statuses();
        $payload = ['recorded_at' => '2026-01-01 10:00:00', 'readings' => $readings, 'machine_status' => $statuses];

        $this->postJson('/api/cold-store-temperatures', $payload, $headers)->assertCreated()
            ->assertJsonPath('temperature_history_count', 6)->assertJsonPath('equipment_history_count', 8);
        $statuses['cs_2']['compressor'] = false;
        $readings[0]['temperature'] = -9;
        $payload = ['recorded_at' => '2026-01-01 10:01:00', 'readings' => $readings, 'machine_status' => $statuses];
        $this->postJson('/api/cold-store-temperatures', $payload, $headers)->assertCreated()
            ->assertJsonPath('temperature_history_count', 0)->assertJsonPath('equipment_history_count', 0);
        $this->assertDatabaseHas('cold_store_equipment_statuses', ['equipment_group' => 'cs_2', 'compressor' => false, 'evaporator' => null]);
        $this->assertDatabaseHas('cold_store_temperature_statuses', ['cold_store' => $readings[0]['cold_store'], 'temperature' => -9]);
        $payload['recorded_at'] = '2026-01-01 10:05:00';
        $this->postJson('/api/cold-store-temperatures', $payload, $headers)->assertCreated()
            ->assertJsonPath('temperature_history_count', 6)->assertJsonPath('equipment_history_count', 8);
        $this->assertDatabaseCount('cold_store_temperatures', 12);
        $this->assertDatabaseCount('cold_store_equipment_logs', 16);

        $this->postJson('/api/cold-store-temperatures', ['recorded_at' => '2026-01-01 10:06:00', 'readings' => $readings], $headers)->assertCreated()
            ->assertJsonPath('equipment_history_count', 0);
        $this->assertDatabaseHas('cold_store_equipment_statuses', ['equipment_group' => 'cs_2', 'recorded_at' => '2026-01-01 10:05:00']);
    }

    public function test_old_incomplete_or_unauthorized_requests_do_not_change_data(): void
    {
        config(['cold_stores.api_key' => 'test-key']);
        $headers = ['X-API-Key' => 'test-key'];
        $payload = ['recorded_at' => '2026-01-01 10:00:00', 'readings' => $this->readings(), 'machine_status' => $this->statuses()];
        $this->postJson('/api/cold-store-temperatures', $payload)->assertUnauthorized();
        $this->postJson('/api/cold-store-temperatures', $payload, $headers)->assertCreated();
        $payload['recorded_at'] = '2026-01-01 09:59:00';
        $this->postJson('/api/cold-store-temperatures', $payload, $headers)->assertUnprocessable()->assertJsonValidationErrors('recorded_at');
        $payload['recorded_at'] = '2026-01-01 10:01:00';
        unset($payload['machine_status']['cs_2']['power']);
        $this->postJson('/api/cold-store-temperatures', $payload, $headers)->assertUnprocessable()->assertJsonValidationErrors('machine_status.cs_2.power');
        $this->assertDatabaseCount('cold_store_temperatures', 6);
        $this->assertDatabaseCount('cold_store_equipment_logs', 8);
        $this->assertSame('2026-01-01 10:00:00', DB::table('cold_store_equipment_statuses')->where('equipment_group', 'cs_2')->value('recorded_at'));
    }

    public function test_power_is_saved_and_shown_without_treating_legacy_alarm_as_power(): void
    {
        $plant = Plant::create(['name' => 'WTY']);
        $role = Role::create(['name' => 'viewer', 'description' => 'Viewer']);
        $user = User::factory()->create(['role_id' => $role->id, 'plant_id' => $plant->id]);
        $this->travelTo(\Carbon\Carbon::parse('2026-01-01 10:00:00'));
        config(['cold_stores.api_key' => 'test-key']);
        $statuses = $this->statuses();
        $statuses['cs_1_cold_a']['power'] = true;
        $statuses['cs_1_cold_b']['power'] = null;
        $headers = ['X-API-Key' => 'test-key'];
        $this->postJson('/api/cold-store-temperatures', ['readings' => $this->readings(), 'machine_status' => $statuses], $headers)->assertCreated();
        $this->assertDatabaseHas('cold_store_equipment_statuses', ['equipment_group' => 'cs_1_cold_a', 'power' => 1]);
        $this->assertDatabaseHas('cold_store_equipment_logs', ['equipment_group' => 'cs_1_cold_b', 'power' => null]);
        $this->actingAs($user)->get(route('cold-stores.index'))->assertOk()
            ->assertSee('aria-label="Power: ON"', false)->assertSee('aria-label="Power: OFF"', false)
            ->assertSee('aria-label="Power: Unknown"', false)->assertDontSee('aria-label="Alarm:', false);

        foreach ($statuses as &$status) {
            unset($status['power']);
            $status['alarm'] = true;
        }
        unset($status);
        $this->travel(5)->minutes();
        $this->postJson('/api/cold-store-temperatures', ['readings' => $this->readings(), 'machine_status' => $statuses], $headers)->assertCreated();
        $this->assertDatabaseHas('cold_store_equipment_statuses', ['equipment_group' => 'cs_1_cold_a', 'power' => null, 'alarm' => 1]);
        $this->get(route('cold-stores.index'))->assertOk()->assertSee('aria-label="Power: Unknown"', false)->assertDontSee('aria-label="Power: ON"', false);
    }

    public function test_offset_timestamp_is_stored_in_the_application_timezone(): void
    {
        config(['cold_stores.api_key' => 'test-key', 'app.timezone' => 'Asia/Yangon']);
        $this->postJson('/api/cold-store-temperatures', [
            'recorded_at' => '2026-01-01T03:30:00+00:00',
            'readings' => $this->readings(),
            'machine_status' => $this->statuses(),
        ], ['X-API-Key' => 'test-key'])->assertCreated();
        $this->assertDatabaseHas('cold_store_temperature_statuses', ['cold_store' => 'cs_2_pv', 'recorded_at' => '2026-01-01 10:00:00']);
        $this->assertDatabaseHas('cold_store_equipment_statuses', ['equipment_group' => 'cs_2', 'recorded_at' => '2026-01-01 10:00:00']);
    }
}
