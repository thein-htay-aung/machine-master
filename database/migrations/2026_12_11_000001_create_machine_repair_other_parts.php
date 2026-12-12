<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('machine_repair_other_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_id')->constrained('machine_repairs')->cascadeOnDelete();
            $table->string('name');
            $table->string('model')->nullable();
            $table->decimal('qty', 12, 2);
            $table->string('unit', 50)->nullable();
            $table->decimal('price', 15, 2)->nullable();
            $table->boolean('included_in_supplier_cost')->default(false);
            $table->string('remark')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('machine_repair_other_parts');
    }
};
