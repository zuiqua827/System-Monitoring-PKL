<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('periode_pkl', 'tanggal_efektif_penilaian')) {
            Schema::table('periode_pkl', function (Blueprint $table): void {
                $table->date('tanggal_efektif_penilaian')->nullable()->after('tanggal_selesai');
            });
        }

        if (Schema::hasColumn('dudi', 'jam_masuk') && Schema::hasColumn('dudi', 'jam_pulang')) {
            Schema::table('dudi', function (Blueprint $table): void {
                $table->time('jam_masuk')->nullable()->change();
                $table->time('jam_pulang')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('periode_pkl', 'tanggal_efektif_penilaian')) {
            Schema::table('periode_pkl', function (Blueprint $table): void {
                $table->dropColumn('tanggal_efektif_penilaian');
            });
        }
    }
};
