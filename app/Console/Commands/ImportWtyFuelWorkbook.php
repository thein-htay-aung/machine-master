<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;
use Throwable;

class ImportWtyFuelWorkbook extends Command
{
    protected $signature = 'fuel:import-wty-2026
        {file : Path to the 2026 Diesel In-Out workbook}
        {--apply : Import the validated workbook}
        {--replace : Replace fuel records for overlapping dates}';

    protected $description = 'Preview or import the agreed WTY 2026 diesel workbook';

    private const MAPPING = [
        'C' => ['100kVA', 'W-FC-GNT-004'],
        'D' => ['300kVA-1', 'W-FC-GNT-001'],
        'E' => ['300kVA-2', 'W-FC-GNT-003'],
        'F' => ['500kVA', 'W-FC-GNT-002'],
        'G' => ['Boiler', 'W-FC-SBL-001'],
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

            $mapping = [];
            foreach (self::MAPPING as $column => [$heading, $control]) {
                $machine = DB::table('machines')->where('plant_id', $plant->id)->where('control_no', $control)->first();
                if (!$machine) throw new RuntimeException("WTY machine $control was not found. Check machine setup before importing.");
                if (!DB::table('fuel_machines')->where('machine_id', $machine->id)->where('active', true)->exists()) {
                    throw new RuntimeException("$control is not enabled in WTY Fuel setup.");
                }
                $mapping[$column] = ['heading' => $heading, 'control' => $control, 'id' => $machine->id];
            }

            $reader = IOFactory::createReader('Xlsx');
            $book = $reader->load($file);
            $january = $book->getSheetByName('January');
            if (!$january || !is_numeric($january->getCell('B1')->getValue())) {
                throw new RuntimeException('The January opening balance is missing.');
            }
            $opening = (float) $january->getCell('B1')->getValue();
            $setting = DB::table('fuel_settings')->where('plant_id', $plant->id)->first();
            if (!$setting || (float) $setting->opening_balance !== $opening) {
                throw new RuntimeException('WTY opening balance in Fuel setup must match the workbook January opening balance ('.number_format($opening, 2).' L).');
            }

            $rows = [];
            $received = 0;
            $used = 0;
            $otherCount = 0;
            foreach (range(1, 12) as $month) {
                $sheetName = date('F', mktime(0, 0, 0, $month, 1, 2026));
                $sheet = $book->getSheetByName($sheetName);
                if (!$sheet) throw new RuntimeException("Missing $sheetName sheet.");
                foreach ($mapping as $column => $machine) {
                    if (trim((string) $sheet->getCell($column.'3')->getValue()) !== $machine['heading']) {
                        throw new RuntimeException("Unexpected machine header in $sheetName {$column}3.");
                    }
                }
                if (trim((string) $sheet->getCell('H3')->getValue()) !== 'Others') {
                    throw new RuntimeException("Unexpected Others header in $sheetName H3.");
                }

                $daysInMonth = (int) date('t', mktime(0, 0, 0, $month, 1, 2026));
                for ($day = 1; $day <= $daysInMonth; $day++) {
                    $rowNumber = $day + 3;
                    $date = sprintf('2026-%02d-%02d', $month, $day);
                    $dateValue = $sheet->getCell('A'.$rowNumber)->getValue();
                    if (!is_numeric($dateValue) || ExcelDate::excelToDateTimeObject((float) $dateValue)->format('Y-m-d') !== $date) {
                        throw new RuntimeException("Unexpected date in $sheetName A$rowNumber.");
                    }
                    $values = [];
                    $hasValues = false;
                    foreach (range('B', 'H') as $column) {
                        $cell = $sheet->getCell($column.$rowNumber);
                        $value = $cell->getValue();
                        if ($value === null || $value === '') {
                            $values[$column] = null;
                            continue;
                        }
                        if ($cell->isFormula() || !is_numeric($value) || (float) $value < 0 || (float) $value > 9999999999999 || abs((float) $value * 100 - round((float) $value * 100)) > 0.00001) {
                            throw new RuntimeException("Invalid or formula-based quantity in $sheetName $column$rowNumber.");
                        }
                        $values[$column] = (float) $value;
                        $hasValues = true;
                    }
                    if (!$hasValues) continue;

                    $comments = $sheet->getComments();
                    $comment = isset($comments['H'.$rowNumber]) ? trim($comments['H'.$rowNumber]->getText()->getPlainText()) : null;
                    $rows[$date] = ['values' => $values, 'note' => $comment ?: null];
                    $received += (int) round(($values['B'] ?? 0) * 100);
                    foreach (range('C', 'H') as $column) $used += (int) round(($values[$column] ?? 0) * 100);
                    if (($values['H'] ?? 0) > 0) $otherCount++;
                }
            }
            if (!$rows) throw new RuntimeException('The workbook has no fuel data to import.');

            $overlap = DB::table('fuel_days')->where('plant_id', $plant->id)->whereIn('date', array_keys($rows))->count();
            $this->line('Plant: WTY');
            $this->line('Opening balance: '.number_format($opening, 2).' L');
            $this->line('Dates: '.count($rows).' ('.array_key_first($rows).' to '.array_key_last($rows).')');
            $this->line('Existing dates that overlap: '.$overlap);
            $this->line('Fuel in: '.number_format($received / 100, 2).' L');
            $this->line('Fuel out: '.number_format($used / 100, 2).' L');
            $this->line('Other usage entries: '.$otherCount);
            foreach ($mapping as $machine) $this->line($machine['heading'].' → '.$machine['control']);
            $this->warn('Other-usage quantities and their cell comments will be imported. Other purposes and car numbers are not specified in the workbook.');
            $this->warn('Comments on fuel-in cells are not stored by the current fuel form.');

            if (!$this->option('apply')) {
                $this->info('Preview only. No database changes were made.');
                return self::SUCCESS;
            }

            DB::transaction(function () use ($plant, $rows, $mapping) {
                DB::table('plants')->where('id', $plant->id)->lockForUpdate()->first();
                $overlap = DB::table('fuel_days')->where('plant_id', $plant->id)->whereIn('date', array_keys($rows))->count();
                if ($overlap && !$this->option('replace')) {
                    throw new RuntimeException("Import stopped: $overlap dates already exist. No changes were made. Use --replace only after reviewing those records and backing up the database.");
                }
                foreach ($rows as $date => $row) {
                    $day = DB::table('fuel_days')->where('plant_id', $plant->id)->where('date', $date)->lockForUpdate()->first();
                    if ($day) {
                        $id = $day->id;
                        DB::table('fuel_days')->where('id', $id)->update(['received' => $row['values']['B'], 'updated_at' => now()]);
                        DB::table('fuel_machine_usages')->where('fuel_day_id', $id)->whereNotNull('running_hours')->update(['quantity' => null]);
                        DB::table('fuel_machine_usages')->where('fuel_day_id', $id)->whereNull('running_hours')->delete();
                        DB::table('fuel_other_usages')->where('fuel_day_id', $id)->delete();
                    } else {
                        $id = DB::table('fuel_days')->insertGetId(['plant_id' => $plant->id, 'date' => $date, 'received' => $row['values']['B'], 'created_at' => now(), 'updated_at' => now()]);
                    }
                    foreach ($mapping as $column => $machine) {
                        if ($row['values'][$column] !== null) {
                            DB::table('fuel_machine_usages')->updateOrInsert(['fuel_day_id' => $id, 'machine_id' => $machine['id']], ['quantity' => $row['values'][$column]]);
                        }
                    }
                    if (($row['values']['H'] ?? 0) > 0) {
                        DB::table('fuel_other_usages')->insert(['fuel_day_id' => $id, 'purpose' => 'Imported other usage', 'quantity' => $row['values']['H'], 'note' => $row['note']]);
                    }
                }
            });
            $this->info('Import completed. Meter readings were not changed.');
            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }
    }
}
