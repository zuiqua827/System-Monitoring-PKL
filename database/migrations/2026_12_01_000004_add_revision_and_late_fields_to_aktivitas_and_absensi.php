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
        Schema::table('aktivitas', function (Blueprint $table) {
            $table->boolean('terlambat_diisi')->default(false)->after('status');
            $table->text('alasan_terlambat')->nullable()->after('terlambat_diisi');
            $table->json('riwayat_penolakan')->nullable()->after('rejected_reason');
        });

        Schema::table('absensi', function (Blueprint $table) {
            $table->json('riwayat_penolakan')->nullable()->after('catatan_validasi');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('aktivitas', function (Blueprint $table) {
            $table->dropColumn([
                'terlambat_diisi',
                'alasan_terlambat',
                'riwayat_penolakan',
            ]);
        });

        Schema::table('absensi', function (Blueprint $table) {
            $table->dropColumn(['riwayat_penolakan']);
        });
    }
};
