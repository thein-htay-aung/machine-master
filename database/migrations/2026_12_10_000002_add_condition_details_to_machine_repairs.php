<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('machine_repairs', function (Blueprint $table) {
            $table->date('problem_found_date')->nullable();
            $table->string('machine_condition')->nullable();
            $table->text('cause')->nullable();
            $table->text('repair_result')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('machine_repairs', function (Blueprint $table) {
            $table->dropColumn(['problem_found_date', 'machine_condition', 'cause', 'repair_result']);
        });
    }
};
