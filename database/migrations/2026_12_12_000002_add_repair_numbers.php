<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('machine_repairs', function (Blueprint $table) {
            $table->string('repair_no')->nullable()->unique();
            $table->unsignedSmallInteger('number_year')->nullable();
            $table->unsignedInteger('number_sequence')->nullable();
            $table->unique(['plant_id', 'number_year', 'number_sequence'], 'repair_plant_year_sequence_unique');
        });

        DB::table('machine_repairs')->orderBy('id')->chunkById(500, function ($repairs) {
            foreach ($repairs as $repair) {
                DB::table('machine_repairs')->where('id', $repair->id)->update([
                    'repair_no' => 'RP-'.str_pad((string) $repair->id, 6, '0', STR_PAD_LEFT),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('machine_repairs', function (Blueprint $table) {
            $table->dropUnique('repair_plant_year_sequence_unique');
            $table->dropUnique(['repair_no']);
            $table->dropColumn(['repair_no', 'number_year', 'number_sequence']);
        });
    }
};
