<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('machine_repairs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plant_id')->constrained()->restrictOnDelete();
            $table->foreignId('machine_id')->constrained()->restrictOnDelete();
            $table->date('repair_date');
            $table->date('completed_date')->nullable();
            $table->string('status');
            $table->text('problem');
            $table->text('work_performed')->nullable();
            $table->string('repair_type');
            $table->string('repaired_by')->nullable();
            $table->string('supplier_name')->nullable();
            $table->decimal('supplier_cost', 15, 2)->nullable();
            $table->string('invoice_reference')->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('machine_repair_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_id')->constrained('machine_repairs')->restrictOnDelete();
            $table->foreignId('part_id')->constrained('parts')->restrictOnDelete();
            $table->unsignedInteger('qty');
            $table->decimal('price', 15, 2);
            $table->string('remark')->nullable();
            $table->unique(['repair_id', 'part_id']);
        });
        Schema::table('issues', function (Blueprint $table) {
            $table->foreignId('repair_id')->nullable()->constrained('machine_repairs')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('issues', function (Blueprint $table) {
            $table->dropConstrainedForeignId('repair_id');
        });
        Schema::dropIfExists('machine_repair_parts');
        Schema::dropIfExists('machine_repairs');
    }
};
