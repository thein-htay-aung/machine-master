<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('cold_store_temperature_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('cold_store', 50)->unique();
            $table->float('temperature')->nullable();
            $table->timestamp('recorded_at')->nullable();
            $table->timestamp('last_logged_at')->nullable();
            $table->timestamps();
        });

        Schema::create('cold_store_equipment_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('equipment_group', 50)->unique();
            $table->boolean('compressor')->nullable();
            $table->boolean('condenser')->nullable();
            $table->boolean('evaporator')->nullable();
            $table->boolean('defrost')->nullable();
            $table->boolean('alarm')->nullable();
            $table->timestamp('recorded_at')->nullable();
            $table->timestamp('last_logged_at')->nullable();
            $table->timestamps();
        });

        Schema::create('cold_store_equipment_logs', function (Blueprint $table) {
            $table->id();
            $table->string('equipment_group', 50);
            $table->boolean('compressor')->nullable();
            $table->boolean('condenser')->nullable();
            $table->boolean('evaporator')->nullable();
            $table->boolean('defrost')->nullable();
            $table->boolean('alarm')->nullable();
            $table->timestamp('recorded_at');
            $table->timestamps();
            $table->index(['equipment_group', 'recorded_at']);
        });

        foreach (['cs_1_chill_pv', 'cs_1_cold_pv', 'cs_2_pv', 'cs_3_pv', 'cs_4_pv', 'cs_5_pv'] as $store) {
            $latest = DB::table('cold_store_temperatures')->where('cold_store', $store)
                ->orderByDesc('recorded_at')->orderByDesc('id')->first();
            DB::table('cold_store_temperature_statuses')->insert([
                'cold_store' => $store,
                'temperature' => $latest?->temperature,
                'recorded_at' => $latest?->recorded_at,
                'last_logged_at' => $latest?->recorded_at,
                'created_at' => $latest?->created_at ?? now(),
                'updated_at' => $latest?->updated_at ?? now(),
            ]);
        }
        foreach (['cs_1_chill_a', 'cs_1_chill_b', 'cs_1_cold_a', 'cs_1_cold_b', 'cs_2', 'cs_3', 'cs_4', 'cs_5'] as $group) {
            DB::table('cold_store_equipment_statuses')->insert([
                'equipment_group' => $group,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cold_store_equipment_logs');
        Schema::dropIfExists('cold_store_equipment_statuses');
        Schema::dropIfExists('cold_store_temperature_statuses');
    }
};
