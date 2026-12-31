<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->softDeletes();
            $table->unsignedBigInteger('revision')->default(0);
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->unsignedBigInteger('deleted_by')->nullable();
        });
    }

    public function down(): void
    {
        // Do not resurrect deleted sales after their stock has been returned.
        if (\Illuminate\Support\Facades\DB::table('sales')->where('revision', '>', 0)->orWhereNotNull('deleted_at')->exists()) {
            throw new \RuntimeException('Rollback ditolak: ada penjualan yang telah dikoreksi atau dihapus. Pulihkan backup sebelum migrasi jika diperlukan.');
        }

        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['deleted_at', 'revision', 'last_edited_by', 'deleted_by']);
        });
    }
};
