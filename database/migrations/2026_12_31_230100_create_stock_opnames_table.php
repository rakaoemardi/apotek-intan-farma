<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_opnames', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medicine_batch_id')->nullable()->constrained('medicine_batches')->nullOnDelete();
            $table->foreignId('medicine_id')->nullable()->constrained('medicines')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('medicine_name');
            $table->string('medicine_code');
            $table->string('user_name');
            $table->date('received_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->unsignedInteger('expected_quantity');
            $table->unsignedInteger('counted_quantity');
            $table->integer('difference');
            $table->string('notes', 500);
            $table->timestamp('counted_at')->index();
            $table->uuid('request_token')->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_opnames');
    }
};
