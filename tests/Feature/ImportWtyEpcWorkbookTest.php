<?php

namespace Tests\Feature;

use App\Models\Machine;
use App\Models\Plant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ImportWtyEpcWorkbookTest extends TestCase
{
    use RefreshDatabase;

    private string $workbookPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workbookPath = tempnam(sys_get_temp_dir(), 'epc-import-');
    }

    protected function tearDown(): void
    {
        if (is_file($this->workbookPath)) unlink($this->workbookPath);
        parent::tearDown();
    }

    public function test_import_preserves_decimal_mwh_and_blocks_overlaps(): void
    {
        $machines = $this->configureMeters();
        $this->writeWorkbook(10.25, 11.50);

        $this->artisan('meters:import-wty-epc-2026', ['file' => $this->workbookPath])->assertSuccessful();
        $this->assertDatabaseCount('machine_meter_readings', 0);
        $this->artisan('meters:import-wty-epc-2026', ['file' => $this->workbookPath, '--apply' => true])->assertSuccessful();
        $this->assertDatabaseHas('machine_meters', ['machine_id' => $machines['energy'], 'type' => 'mwh']);
        $this->assertDatabaseHas('machine_meter_readings', ['machine_id' => $machines['energy'], 'date' => '2026-01-01', 'reading' => 10.25]);
        $this->assertDatabaseCount('machine_meter_readings', 6);
        $this->artisan('meters:import-wty-epc-2026', ['file' => $this->workbookPath, '--apply' => true])->assertFailed();
        $this->assertDatabaseCount('machine_meter_readings', 6);
    }

    public function test_decreasing_readings_do_not_change_the_database_or_unit(): void
    {
        $machines = $this->configureMeters();
        $this->writeWorkbook(10.25, 9.50);

        $this->artisan('meters:import-wty-epc-2026', ['file' => $this->workbookPath, '--apply' => true])->assertFailed();
        $this->assertDatabaseCount('machine_meter_readings', 0);
        $this->assertDatabaseHas('machine_meters', ['machine_id' => $machines['energy'], 'type' => 'oltc']);
    }

    private function configureMeters(): array
    {
        $plant = Plant::create(['name' => 'WTY']);
        $ids = [];
        foreach (['energy' => ['W-FC-EGM-001', 'oltc'], 'uptime' => ['W-FC-EPM-001', 'hour'], 'blackout' => ['W-FC-EBC-001', 'oltc']] as $key => [$control, $type]) {
            $machine = Machine::factory()->create(['plant_id' => $plant->id, 'control_no' => $control, 'usage_group' => 'electrical']);
            DB::table('machine_meters')->insert(['machine_id' => $machine->id, 'type' => $type, 'active' => true]);
            $ids[$key] = $machine->id;
        }
        return $ids;
    }

    private function writeWorkbook(float $first, float $second): void
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->fromArray(['Date', 'Energy Meter', 'EPC Up Time Meter', 'EPC Blackout Counter'], null, 'A1');
        $sheet->fromArray([Date::PHPToExcel(new \DateTimeImmutable('2026-01-01')), $first, 100, 5], null, 'A2');
        $sheet->fromArray([Date::PHPToExcel(new \DateTimeImmutable('2026-01-02')), $second, 101, 6], null, 'A3');
        (new Xlsx($book))->save($this->workbookPath);
    }
}
