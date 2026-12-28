<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['cold_store_equipment_statuses', 'cold_store_equipment_logs'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->boolean('power')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['cold_store_equipment_statuses', 'cold_store_equipment_logs'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('power');
            });
        }
    }
};
