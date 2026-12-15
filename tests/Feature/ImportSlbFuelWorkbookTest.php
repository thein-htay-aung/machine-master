<?php

namespace Tests\Feature;

use App\Models\Machine;
use App\Models\Plant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ImportSlbFuelWorkbookTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_requires_review_and_preserves_existing_records_on_overlap(): void
    {
        $plant = Plant::create(['name' => 'SLB']);
        foreach ([1 => 100, 2 => 200, 3 => 350, 4 => 500] as $number => $capacity) {
            $machine = Machine::factory()->create([
                'plant_id' => $plant->id,
                'control_no' => sprintf('S-FC-GEN-%03d', $number),
                'name' => 'Generator '.$capacity.' KVA',
            ]);
            DB::table('fuel_machines')->insert(['machine_id' => $machine->id, 'active' => true]);
        }
        DB::table('fuel_settings')->insert(['plant_id' => $plant->id, 'opening_balance' => 1000]);
        $file = tempnam(sys_get_temp_dir(), 'slb_fuel_');
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        foreach (['A1' => 'Date', 'B1' => 'In', 'C2' => '500 kVA', 'D2' => '350 kVA', 'E2' => '200 kVA', 'F2' => '100 kVA', 'G2' => 'Others', 'A3' => '02.01.2026', 'B3' => 0, 'C3' => 0, 'D3' => 200, 'E3' => 0, 'F3' => 50, 'G3' => 20, 'I3' => '=3500+B3-H3'] as $cell => $value) {
            $sheet->setCellValue($cell, $value);
        }
        (new Xlsx($book))->save($file);

        try {
            $this->artisan('fuel:import-slb-2026', ['file' => $file])->assertSuccessful();
            $this->assertDatabaseCount('fuel_days', 0);
            $this->artisan('fuel:import-slb-2026', ['file' => $file, '--apply' => true])->assertFailed();
            $this->assertDatabaseHas('fuel_settings', ['plant_id' => $plant->id, 'opening_balance' => 1000]);
            $this->artisan('fuel:import-slb-2026', ['file' => $file, '--apply' => true, '--set-opening-balance' => true])->assertSuccessful();
            $this->assertDatabaseHas('fuel_settings', ['plant_id' => $plant->id, 'opening_balance' => 3500]);
            $this->assertDatabaseHas('fuel_days', ['plant_id' => $plant->id, 'date' => '2026-01-02']);
            $this->assertDatabaseHas('fuel_other_usages', ['quantity' => 20]);
            $this->artisan('fuel:import-slb-2026', ['file' => $file, '--apply' => true])->assertFailed();
            $this->assertDatabaseCount('fuel_days', 1);
        } finally {
            $book->disconnectWorksheets();
            @unlink($file);
        }
    }
}
