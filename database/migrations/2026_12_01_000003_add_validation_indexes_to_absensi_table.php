<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('absensi', function (Blueprint $table) {
            $table->index(['tanggal', 'status_validasi'], 'absensi_tanggal_status_validasi_idx');
            $table->index(['penempatan_pkl_id', 'status_validasi'], 'absensi_penempatan_status_validasi_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('absensi', function (Blueprint $table) {
            $table->dropIndex('absensi_tanggal_status_validasi_idx');
            $table->dropIndex('absensi_penempatan_status_validasi_idx');
        });
    }
};
