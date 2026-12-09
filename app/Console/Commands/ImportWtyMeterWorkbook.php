<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;
use Throwable;

class ImportWtyMeterWorkbook extends Command
{
    protected $signature = 'meters:import-wty-2026
        {file : Path to the WTY running-hour workbook}
        {--apply : Import the validated readings}
        {--replace : Replace existing readings for the same machine and date}
        {--skip-decreases : Skip workbook readings lower than the previous accepted reading}
        {--allow-decreases : Import decreasing readings exactly as recorded}';

    protected $description = 'Preview or import the WTY 2026 hour-meter and OLTC workbook';

    private const MACHINES = [
        'W-FC-GNT-004' => 'hour',
        'W-FC-GNT-001' => 'hour',
        'W-FC-GNT-002' => 'hour',
        'W-FC-GNT-003' => 'hour',
        'W-FC-SBL-001' => 'hour',
        'W-FC-TFM-001' => 'oltc',
    ];

    public function handle(): int
    {
        try {
            if ($this->option('skip-decreases') && $this->option('allow-decreases')) {
                throw new RuntimeException('Choose either --skip-decreases or --allow-decreases, not both.');
            }
            $file = $this->argument('file');
            if (!is_file($file) || !is_readable($file)) throw new RuntimeException('The workbook cannot be read: '.$file);
            $plant = DB::table('plants')->where('name', 'WTY')->first();
            if (!$plant) throw new RuntimeException('WTY plant was not found.');

            $machines = [];
            foreach (self::MACHINES as $control => $type) {
                $machine = DB::table('machines')->where('plant_id', $plant->id)->where('control_no', $control)->first();
                if (!$machine) throw new RuntimeException("WTY machine $control was not found.");
                $meter = DB::table('machine_meters')->where('machine_id', $machine->id)->first();
                if (!$meter || !$meter->active || $meter->type !== $type) {
                    throw new RuntimeException("$control must be enabled as an ".($type === 'oltc' ? 'OLTC counter' : 'hour meter').' in Meter setup.');
                }
                $machines[$control] = $machine;
            }

            $reader = IOFactory::createReader('Xlsx');
            $book = $reader->load($file);
            $rows = [];
            foreach (range(1, 12) as $month) {
                $sheetName = date('M', mktime(0, 0, 0, $month, 1, 2026));
                $sheet = $book->getSheetByName($sheetName);
                if (!$sheet) throw new RuntimeException("Missing $sheetName sheet.");
                if (trim((string) $sheet->getCell('A1')->getValue()) !== 'Particular') {
                    throw new RuntimeException("Unexpected header in $sheetName A1.");
                }
                $daysInMonth = (int) date('t', mktime(0, 0, 0, $month, 1, 2026));
                for ($day = 1; $day <= $daysInMonth; $day++) {
                    $column = Coordinate::stringFromColumnIndex($day + 1);
                    if ((string) $sheet->getCell($column.'1')->getValue() !== (string) $day) {
                        throw new RuntimeException("Unexpected day in $sheetName {$column}1.");
                    }
                }
                $seen = [];
                for ($row = 2; $row <= $sheet->getHighestDataRow(); $row++) {
                    $label = trim((string) $sheet->getCell('A'.$row)->getValue());
                    if ($label === '') continue;
                    if (!preg_match('/\(([^()]+)\)\s*$/', $label, $matches)) {
                        throw new RuntimeException("Unrecognized machine label in $sheetName A$row: $label");
                    }
                    $control = $matches[1];
                    if (!isset($machines[$control]) || isset($seen[$control])) {
                        throw new RuntimeException("Unknown or duplicate machine $control in $sheetName.");
                    }
                    $seen[$control] = true;
                    for ($day = 1; $day <= $daysInMonth; $day++) {
                        $coordinate = Coordinate::stringFromColumnIndex($day + 1).$row;
                        $cell = $sheet->getCell($coordinate);
                        $value = $cell->getValue();
                        if ($value === null || $value === '') continue;
                        if ($cell->isFormula() || !is_numeric($value) || (float) $value < 0 || (float) $value > 9999999999999 || abs((float) $value * 100 - round((float) $value * 100)) > 0.00001) {
                            throw new RuntimeException("Invalid or formula-based reading in $sheetName $coordinate.");
                        }
                        if (self::MACHINES[$control] === 'oltc' && floor((float) $value) != (float) $value) {
                            throw new RuntimeException("OLTC reading must be a whole number in $sheetName $coordinate.");
                        }
                        $date = sprintf('2026-%02d-%02d', $month, $day);
                        $rows[$control][$date] = (float) $value;
                    }
                }
                foreach (array_keys(self::MACHINES) as $control) {
                    if (!isset($seen[$control])) throw new RuntimeException("Missing machine $control in $sheetName.");
                }
            }

            $decreases = [];
            $skipped = [];
            foreach ($rows as $control => &$readings) {
                ksort($readings);
                $previous = null;
                $previousDate = null;
                foreach ($readings as $date => $value) {
                    if ($previous !== null && $value < $previous) {
                        $description = "$control: $previousDate ($previous) → $date ($value)";
                        $decreases[] = $description;
                        if ($this->option('skip-decreases')) {
                            $skipped[] = $description;
                            unset($readings[$date]);
                            continue;
                        }
                    }
                    $previous = $value;
                    $previousDate = $date;
                }
            }
            unset($readings);
            if (!$rows) throw new RuntimeException('The workbook has no readings to import.');

            $overlaps = 0;
            $existing = [];
            foreach ($machines as $control => $machine) {
                $existing[$control] = DB::table('machine_meter_readings')->where('machine_id', $machine->id)->orderBy('date')->pluck('reading', 'date')->all();
                $overlaps += count(array_intersect(array_keys($rows[$control] ?? []), array_keys($existing[$control])));
            }
            $this->line('Plant: WTY');
            foreach ($machines as $control => $machine) {
                $readings = $rows[$control] ?? [];
                $this->line($control.' ('.self::MACHINES[$control].'): '.count($readings).' readings'.($readings ? ' ('.array_key_first($readings).' to '.array_key_last($readings).')' : ''));
            }
            $this->line('Existing readings that overlap: '.$overlaps);
            if ($decreases) {
                $this->warn($this->option('skip-decreases') ? 'Out-of-sequence readings skipped:' : 'Out-of-sequence readings:');
                foreach ($decreases as $description) $this->line('  '.$description);
            }
            $this->line('No starting reading before 2026-01-01 is supplied by this workbook.');
            if (!$this->option('apply')) {
                $this->info('Preview only. No database changes were made.');
                return self::SUCCESS;
            }
            if ($decreases && !$this->option('skip-decreases') && !$this->option('allow-decreases')) {
                throw new RuntimeException('Import stopped because readings decrease. Correct the workbook or choose an explicit handling option.');
            }
            if ($overlaps && !$this->option('replace')) {
                throw new RuntimeException('Import stopped because readings overlap. No changes were made. Use --replace only after reviewing and backing up the database.');
            }

            DB::transaction(function () use ($plant, $rows, $machines) {
                DB::table('plants')->where('id', $plant->id)->lockForUpdate()->first();
                foreach ($machines as $control => $machine) {
                    $readings = $rows[$control] ?? [];
                    $current = DB::table('machine_meter_readings')->where('machine_id', $machine->id)->lockForUpdate()->pluck('reading', 'date')->all();
                    if (!$this->option('replace') && array_intersect(array_keys($readings), array_keys($current))) {
                        throw new RuntimeException("Import stopped: existing readings overlap for $control. No changes were made.");
                    }
                    $combined = array_replace($current, $readings);
                    ksort($combined);
                    $previous = null;
                    foreach ($combined as $date => $value) {
                        if (!$this->option('allow-decreases') && $previous !== null && (float) $value < $previous) {
                            throw new RuntimeException("Import stopped: $control has an out-of-sequence reading at $date when combined with existing records. No changes were made.");
                        }
                        $previous = (float) $value;
                    }
                    foreach ($readings as $date => $value) {
                        DB::table('machine_meter_readings')->updateOrInsert(
                            ['machine_id' => $machine->id, 'date' => $date],
                            ['reading' => $value, 'updated_at' => now()]
                        );
                    }
                }
            });
            $this->info('Import completed. Fuel records were not changed.');
            if ($skipped) $this->warn(count($skipped).' out-of-sequence readings were skipped.');
            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }
    }
}
