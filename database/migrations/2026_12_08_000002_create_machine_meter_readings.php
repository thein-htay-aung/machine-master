<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('machine_meters', function (Blueprint $table) {
            $table->foreignId('machine_id')->primary()->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->boolean('active')->default(true);
        });
        Schema::create('machine_meter_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('machine_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->decimal('reading', 15, 2);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['machine_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('machine_meter_readings');
        Schema::dropIfExists('machine_meters');
    }
};
