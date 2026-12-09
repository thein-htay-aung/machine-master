<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->string('usage_group', 20)->nullable();
        });

        $configured = DB::table('machines')
            ->leftJoin('machine_meters', 'machine_meters.machine_id', '=', 'machines.id')
            ->leftJoin('fuel_machines', 'fuel_machines.machine_id', '=', 'machines.id')
            ->where(function ($query) {
                $query->whereNotNull('machine_meters.machine_id')->orWhereNotNull('fuel_machines.machine_id');
            })
            ->select('machines.id', 'machines.name', 'machine_meters.type')->get();

        foreach ($configured as $machine) {
            $name = mb_strtolower($machine->name);
            $group = match (true) {
                $machine->type === 'oltc' => 'electrical',
                str_contains($name, 'generator') => 'generator',
                str_contains($name, 'compressor') => 'compressor',
                str_contains($name, 'boiler') => 'boiler',
                str_contains($name, 'transformer'), str_contains($name, 'electrical') => 'electrical',
                str_contains($name, 'water') => 'water',
                default => null,
            };
            if ($group !== null) DB::table('machines')->where('id', $machine->id)->update(['usage_group' => $group]);
        }
    }

    public function down(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->dropColumn('usage_group');
        });
    }
};
