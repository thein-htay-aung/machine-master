<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('machine_repair_other_parts', function (Blueprint $table) {
            $table->foreignId('unit_id')->nullable()->constrained('units')->restrictOnDelete();
        });

        $units = DB::table('units')->get(['id', 'name'])
            ->groupBy(fn ($unit) => mb_strtolower(trim($unit->name)));
        DB::table('machine_repair_other_parts')->whereNotNull('unit')->orderBy('id')
            ->chunkById(500, function ($parts) use ($units) {
                foreach ($parts as $part) {
                    $matches = $units->get(mb_strtolower(trim($part->unit)), collect());
                    if ($matches->count() === 1) {
                        DB::table('machine_repair_other_parts')->where('id', $part->id)
                            ->update(['unit_id' => $matches->first()->id]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('machine_repair_other_parts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('unit_id');
        });
    }
};
