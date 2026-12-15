<?php

namespace App\Console\Commands;

use DateTimeImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;
use Throwable;

class ImportSlbFuelWorkbook extends Command
{
    protected $signature = 'fuel:import-slb-2026
        {file : Path to the SLB diesel workbook}
        {--apply : Import the validated workbook}
        {--replace : Replace existing fuel records for overlapping dates}
        {--set-opening-balance : Set the SLB opening balance to the workbook value}';

    protected $description = 'Preview or import the SLB 2026 diesel workbook';

    private const MACHINES = [
        'C' => ['500 kVA', 'S-FC-GEN-004'],
        'D' => ['350 kVA', 'S-FC-GEN-003'],
        'E' => ['200 kVA', 'S-FC-GEN-002'],
        'F' => ['100 kVA', 'S-FC-GEN-001'],
    ];

    public function handle(): int
    {
        try {
            $file = $this->argument('file');
            if (!is_file($file) || !is_readable($file)) {
                throw new RuntimeException('The workbook cannot be read: '.$file);
            }
            $plant = DB::table('plants')->where('name', 'SLB')->first();
            if (!$plant) throw new RuntimeException('SLB plant was not found.');

            $mapping = [];
            foreach (self::MACHINES as $column => [$heading, $control]) {
                $machine = DB::table('machines')->where('plant_id', $plant->id)->where('control_no', $control)->first();
                if (!$machine) throw new RuntimeException("SLB machine $control was not found.");
                if (!DB::table('fuel_machines')->where('machine_id', $machine->id)->where('active', true)->exists()) {
                    throw new RuntimeException("$control is not enabled in SLB Fuel setup.");
                }
                $mapping[$column] = ['heading' => $heading, 'control' => $control, 'id' => $machine->id];
            }

            $book = IOFactory::createReader('Xlsx')->load($file);
            if ($book->getSheetCount() !== 1) throw new RuntimeException('Expected one SLB worksheet.');
            $sheet = $book->getSheet(0);
            foreach ($mapping as $column => $machine) {
                if (trim((string) $sheet->getCell($column.'2')->getValue()) !== $machine['heading']) {
                    throw new RuntimeException("Unexpected machine header in {$column}2.");
                }
            }
            foreach (['A1' => 'Date', 'B1' => 'In', 'G2' => 'Others'] as $cell => $heading) {
                if (trim((string) $sheet->getCell($cell)->getValue()) !== $heading) {
                    throw new RuntimeException("Unexpected heading in $cell.");
                }
            }
            $formula = strtoupper(str_replace(' ', '', (string) $sheet->getCell('I3')->getValue()));
            if (!preg_match('/^=(\d+(?:\.\d{1,2})?)\+B3-H3$/', $formula, $match)) {
                throw new RuntimeException('Cannot determine the opening balance from the first balance formula in I3.');
            }
            $opening = (float) $match[1];
            $rows = [];
            $received = 0;
            $used = 0;
            $otherCount = 0;
            $comments = $sheet->getComments();
            for ($row = 3; $row <= $sheet->getHighestDataRow(); $row++) {
                $dateCell = $sheet->getCell('A'.$row);
                $value = $dateCell->getValue();
                if ($value === null || $value === '') {
                    foreach (range('B', 'G') as $column) {
                        if ($sheet->getCell($column.$row)->getValue() !== null && $sheet->getCell($column.$row)->getValue() !== '') {
                            throw new RuntimeException("Missing date in A$row.");
                        }
                    }
                    continue;
                }
                if ($dateCell->isFormula()) throw new RuntimeException("Formula-based date in A$row.");
                if (is_numeric($value)) {
                    $date = ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
                } else {
                    $dateText = trim((string) $value);
                    $parsed = DateTimeImmutable::createFromFormat('!d.m.Y', $dateText);
                    if (!$parsed || $parsed->format('d.m.Y') !== $dateText) throw new RuntimeException("Invalid date in A$row: $dateText");
                    $date = $parsed->format('Y-m-d');
                }
                if (!str_starts_with($date, '2026-')) throw new RuntimeException("Date in A$row is outside 2026.");
                if (isset($rows[$date])) throw new RuntimeException("Duplicate date $date in row $row.");
                if ($rows && $date <= array_key_last($rows)) throw new RuntimeException("Dates are not in order at row $row.");

                $values = [];
                foreach (range('B', 'G') as $column) {
                    $cell = $sheet->getCell($column.$row);
                    $quantity = $cell->getValue();
                    if ($quantity === null || $quantity === '') {
                        $values[$column] = null;
                        continue;
                    }
                    if ($cell->isFormula() || !is_numeric($quantity) || (float) $quantity < 0 || (float) $quantity > 9999999999999 || abs((float) $quantity * 100 - round((float) $quantity * 100)) > 0.00001) {
                        throw new RuntimeException("Invalid or formula-based quantity in $column$row.");
                    }
                    $values[$column] = (float) $quantity;
                }
                $note = isset($comments['G'.$row]) ? trim($comments['G'.$row]->getText()->getPlainText()) : null;
                $rows[$date] = ['values' => $values, 'note' => $note ?: null];
                $received += (int) round(($values['B'] ?? 0) * 100);
                foreach (range('C', 'G') as $column) $used += (int) round(($values[$column] ?? 0) * 100);
                if (($values['G'] ?? 0) > 0) $otherCount++;
            }
            if (!$rows) throw new RuntimeException('The workbook has no fuel data to import.');

            $setting = DB::table('fuel_settings')->where('plant_id', $plant->id)->first();
            $overlap = DB::table('fuel_days')->where('plant_id', $plant->id)->whereIn('date', array_keys($rows))->count();
            $this->line('Plant: SLB');
            $this->line('Workbook opening balance: '.number_format($opening, 2).' L');
            $this->line('Current opening balance: '.($setting ? number_format((float) $setting->opening_balance, 2).' L' : 'not set'));
            $this->line('Dates: '.count($rows).' ('.array_key_first($rows).' to '.array_key_last($rows).')');
            $this->line('Existing dates that overlap: '.$overlap);
            $this->line('Fuel in: '.number_format($received / 100, 2).' L');
            $this->line('Fuel out: '.number_format($used / 100, 2).' L');
            $this->line('Calculated closing balance: '.number_format($opening + ($received - $used) / 100, 2).' L');
            $this->line('Other usage entries: '.$otherCount);
            foreach ($mapping as $machine) $this->line($machine['heading'].' -> '.$machine['control']);
            $this->warn('Other usage details and car numbers are not specified in the workbook. Cell comments, if present, are imported as notes.');
            if (!$this->option('apply')) {
                $this->info('Preview only. No database changes were made.');
                return self::SUCCESS;
            }

            DB::transaction(function () use ($plant, $rows, $mapping, $opening) {
                DB::table('plants')->where('id', $plant->id)->lockForUpdate()->first();
                $setting = DB::table('fuel_settings')->where('plant_id', $plant->id)->lockForUpdate()->first();
                if (!$setting || (float) $setting->opening_balance !== $opening) {
                    if (!$this->option('set-opening-balance')) {
                        throw new RuntimeException('SLB opening balance does not match the workbook. Set it in Fuel setup or use --set-opening-balance after reviewing existing records.');
                    }
                    DB::table('fuel_settings')->updateOrInsert(['plant_id' => $plant->id], ['opening_balance' => $opening, 'updated_at' => now()]);
                }
                $overlap = DB::table('fuel_days')->where('plant_id', $plant->id)->whereIn('date', array_keys($rows))->count();
                if ($overlap && !$this->option('replace')) {
                    throw new RuntimeException("Import stopped: $overlap dates already exist. No changes were made. Review and back up those records before using --replace.");
                }
                foreach ($rows as $date => $row) {
                    $day = DB::table('fuel_days')->where('plant_id', $plant->id)->where('date', $date)->lockForUpdate()->first();
                    if ($day) {
                        $id = $day->id;
                        DB::table('fuel_days')->where('id', $id)->update(['received' => $row['values']['B'], 'updated_by' => null, 'updated_at' => now()]);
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
                    if (($row['values']['G'] ?? 0) > 0) {
                        DB::table('fuel_other_usages')->insert(['fuel_day_id' => $id, 'purpose' => 'Imported other usage', 'quantity' => $row['values']['G'], 'note' => $row['note']]);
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
