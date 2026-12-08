<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fuel_machine_usages', function (Blueprint $table) {
            $table->decimal('quantity', 15, 2)->nullable()->change();
            $table->decimal('running_hours', 10, 2)->nullable();
        });
    }

    public function down(): void
    {
        // Preserve hours-only entries by making their missing quantity explicit before rollback.
        \Illuminate\Support\Facades\DB::table('fuel_machine_usages')->whereNull('quantity')->update(['quantity' => 0]);
        Schema::table('fuel_machine_usages', function (Blueprint $table) {
            $table->dropColumn('running_hours');
            $table->decimal('quantity', 15, 2)->nullable(false)->change();
        });
    }
};
