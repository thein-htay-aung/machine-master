<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('fuel_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plant_id')->unique()->constrained()->restrictOnDelete();
            $table->decimal('opening_balance', 15, 2);
            $table->timestamps();
        });
        Schema::create('fuel_machines', function (Blueprint $table) {
            $table->foreignId('machine_id')->primary()->constrained()->restrictOnDelete();
            $table->boolean('active')->default(true);
        });
        Schema::create('fuel_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plant_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->decimal('received', 15, 2)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['plant_id', 'date']);
        });
        Schema::create('fuel_machine_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fuel_day_id')->constrained()->cascadeOnDelete();
            $table->foreignId('machine_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 15, 2);
            $table->unique(['fuel_day_id', 'machine_id']);
        });
        Schema::create('fuel_other_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fuel_day_id')->constrained()->cascadeOnDelete();
            $table->string('purpose');
            $table->string('car_number')->nullable();
            $table->decimal('quantity', 15, 2);
            $table->text('note')->nullable();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('fuel_other_usages');
        Schema::dropIfExists('fuel_machine_usages');
        Schema::dropIfExists('fuel_days');
        Schema::dropIfExists('fuel_machines');
        Schema::dropIfExists('fuel_settings');
    }
};
