<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medicine_batches', function (Blueprint $table) {
            $table->id();

            $table->foreignId('medicine_id')
                  ->constrained()
                  ->cascadeOnDelete();

            $table->string('batch_number');

            $table->date('received_date')->nullable();
            $table->date('expiry_date');

            $table->integer('initial_quantity')->default(0);
            $table->integer('remaining_quantity')->default(0);

            $table->decimal('purchase_price', 14, 2)->default(0);
            $table->decimal('selling_price', 14, 2)->default(0);

            $table->timestamps();

            $table->unique(['medicine_id', 'batch_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medicine_batches');
    }
};