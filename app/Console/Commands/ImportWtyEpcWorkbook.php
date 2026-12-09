<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;
use Throwable;

class ImportWtyEpcWorkbook extends Command
{
    protected $signature = 'meters:import-wty-epc-2026
        {file : Path to the WTY EPC workbook}
        {--apply : Import the validated readings}
        {--replace : Replace existing readings for the same machine and date}';

    protected $description = 'Preview or import the WTY 2026 EPC meter workbook';

    private const METERS = [
        'B' => ['Energy Meter', 'W-FC-EGM-001', 'mwh'],
        'C' => ['EPC Up Time Meter', 'W-FC-EPM-001', 'hour'],
        'D' => ['EPC Blackout Counter', 'W-FC-EBC-001', 'oltc'],
    ];

    public function handle(): int
    {
        try {
            $file = $this->argument('file');
            if (!is_file($file) || !is_readable($file)) {
                throw new RuntimeException('The workbook cannot be read: '.$file);
            }
            $plant = DB::table('plants')->where('name', 'WTY')->first();
            if (!$plant) throw new RuntimeException('WTY plant was not found.');

            $machines = [];
            foreach (self::METERS as $column => [$heading, $control, $type]) {
                $machine = DB::table('machines')->where('plant_id', $plant->id)->where('control_no', $control)->first();
                if (!$machine) throw new RuntimeException("WTY machine $control was not found.");
                $meter = DB::table('machine_meters')->where('machine_id', $machine->id)->first();
                if (!$meter || !$meter->active) throw new RuntimeException("$control must be enabled in Meter setup.");
                if ($machine->usage_group !== 'electrical') throw new RuntimeException("Set the category for $control to Electrical in Meter setup.");
                $hasReadings = DB::table('machine_meter_readings')->where('machine_id', $machine->id)->exists();
                if ($meter->type !== $type && ($column !== 'B' || $hasReadings)) {
                    throw new RuntimeException("The unit for $control does not match the workbook. Check Meter setup and existing readings.");
                }
                $machines[$column] = ['name' => $heading, 'control' => $control, 'id' => $machine->id, 'type' => $type, 'current_type' => $meter->type];
            }

            $reader = IOFactory::createReader('Xlsx');
            $book = $reader->load($file);
            if ($book->getSheetCount() !== 1) throw new RuntimeException('Expected one worksheet in the EPC workbook.');
            $sheet = $book->getSheet(0);
            if (trim((string) $sheet->getCell('A1')->getValue()) !== 'Date') throw new RuntimeException('Expected Date in cell A1.');
            foreach ($machines as $column => $machine) {
                if (trim((string) $sheet->getCell($column.'1')->getValue()) !== $machine['name']) {
                    throw new RuntimeException("Unexpected header in $column".'1.');
                }
            }

            $rows = array_fill_keys(array_keys(self::METERS), []);
            $seenDates = [];
            for ($row = 2; $row <= $sheet->getHighestDataRow(); $row++) {
                $values = [];
                foreach ($machines as $column => $machine) {
                    $cell = $sheet->getCell($column.$row);
                    $value = $cell->getValue();
                    if ($value === null || $value === '') continue;
                    if ($cell->isFormula() || !is_numeric($value) || (float) $value < 0 || (float) $value > 9999999999999 || abs((float) $value * 100 - round((float) $value * 100)) > 0.00001) {
                        throw new RuntimeException("Invalid or formula-based reading in $column$row.");
                    }
                    if ($machine['type'] === 'oltc' && floor((float) $value) != (float) $value) {
                        throw new RuntimeException("Counter reading in $column$row must be a whole number.");
                    }
                    $values[$column] = (float) $value;
                }
                if (!$values) continue;
                $dateCell = $sheet->getCell('A'.$row);
                $dateValue = $dateCell->getValue();
                if ($dateCell->isFormula() || !is_numeric($dateValue)) throw new RuntimeException("Invalid date in A$row.");
                $date = ExcelDate::excelToDateTimeObject((float) $dateValue)->format('Y-m-d');
                if (substr($date, 0, 4) !== '2026') throw new RuntimeException("Date in A$row is outside 2026.");
                if (isset($seenDates[$date])) throw new RuntimeException("Duplicate date $date in A$row.");
                $seenDates[$date] = true;
                foreach ($values as $column => $value) $rows[$column][$date] = $value;
            }

            $decreases = [];
            $overlaps = 0;
            foreach ($machines as $column => $machine) {
                ksort($rows[$column]);
                if (!$rows[$column]) throw new RuntimeException('No readings found for '.$machine['name'].'.');
                $previous = null;
                $previousDate = null;
                foreach ($rows[$column] as $date => $value) {
                    if ($previous !== null && $value < $previous) {
                        $decreases[] = $machine['name'].": $previousDate ($previous) -> $date ($value)";
                    }
                    $previous = $value;
                    $previousDate = $date;
                }
                $overlaps += DB::table('machine_meter_readings')->where('machine_id', $machine['id'])->whereIn('date', array_keys($rows[$column]))->count();
            }

            $this->line('Plant: WTY');
            foreach ($machines as $column => $machine) {
                $this->line($machine['name'].' ('.$machine['control'].', '.\App\Support\MeterUnits::LABELS[$machine['type']].'): '.count($rows[$column]).' readings ('.array_key_first($rows[$column]).' to '.array_key_last($rows[$column]).')');
            }
            $this->line('Existing readings that overlap: '.$overlaps);
            if ($machines['B']['current_type'] !== 'mwh') {
                $this->warn('Energy Meter is currently configured with a different unit. It will be set to MWh on import only if it has no existing readings.');
            }
            if ($decreases) {
                $this->warn('Out-of-sequence readings:');
                foreach ($decreases as $description) $this->line('  '.$description);
            }
            if (!$this->option('apply')) {
                $this->info('Preview only. No database changes were made.');
                return self::SUCCESS;
            }
            if ($decreases) throw new RuntimeException('Import stopped because readings decrease. Correct the workbook first. No changes were made.');
            if ($overlaps && !$this->option('replace')) {
                throw new RuntimeException('Import stopped because readings overlap. No changes were made. Use --replace only after reviewing and backing up the database.');
            }

            DB::transaction(function () use ($plant, $rows, $machines) {
                DB::table('plants')->where('id', $plant->id)->lockForUpdate()->first();
                foreach ($machines as $column => $machine) {
                    $meter = DB::table('machine_meters')->where('machine_id', $machine['id'])->lockForUpdate()->first();
                    if (!$meter || !$meter->active) throw new RuntimeException($machine['control'].' is no longer enabled in Meter setup.');
                    $current = DB::table('machine_meter_readings')->where('machine_id', $machine['id'])->lockForUpdate()->pluck('reading', 'date')->all();
                    if ($meter->type !== $machine['type']) {
                        if ($column !== 'B' || $current) throw new RuntimeException('Cannot change the unit for '.$machine['control'].' because it does not match the workbook or has existing readings.');
                        DB::table('machine_meters')->where('machine_id', $machine['id'])->update(['type' => 'mwh']);
                    }
                    if (!$this->option('replace') && array_intersect(array_keys($rows[$column]), array_keys($current))) {
                        throw new RuntimeException('Existing readings overlap for '.$machine['control'].'. No changes were made.');
                    }
                    $combined = array_replace($current, $rows[$column]);
                    ksort($combined);
                    $previous = null;
                    foreach ($combined as $date => $value) {
                        if ($previous !== null && (float) $value < $previous) {
                            throw new RuntimeException('Out-of-sequence reading for '.$machine['control'].' on '.$date.' when combined with existing records. No changes were made.');
                        }
                        $previous = (float) $value;
                    }
                    foreach ($rows[$column] as $date => $value) {
                        DB::table('machine_meter_readings')->updateOrInsert(
                            ['machine_id' => $machine['id'], 'date' => $date],
                            ['reading' => $value, 'updated_by' => null, 'updated_at' => now()]
                        );
                    }
                }
            });
            $this->info('Import completed. Other machines and fuel records were not changed.');
            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }
    }
}
