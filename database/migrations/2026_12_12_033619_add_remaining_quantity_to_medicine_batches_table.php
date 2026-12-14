
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('medicine_batches', 'remaining_quantity')) {
            Schema::table('medicine_batches', function (Blueprint $table) {
                $table->integer('remaining_quantity')->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('medicine_batches', 'remaining_quantity')) {
            Schema::table('medicine_batches', function (Blueprint $table) {
                $table->dropColumn('remaining_quantity');
            });
        }
    }
};
