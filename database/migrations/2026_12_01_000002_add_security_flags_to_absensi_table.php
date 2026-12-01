<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Bersihkan potensi duplikat (penempatan_pkl_id, tanggal) sebelum memastikan unique constraint
        $duplicates = DB::table('absensi')
            ->select('penempatan_pkl_id', 'tanggal', DB::raw('MIN(id) as keep_id'), DB::raw('COUNT(*) as total'))
            ->groupBy('penempatan_pkl_id', 'tanggal')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $dup) {
            DB::table('absensi')
                ->where('penempatan_pkl_id', $dup->penempatan_pkl_id)
                ->where('tanggal', $dup->tanggal)
                ->where('id', '!=', $dup->keep_id)
                ->delete();
        }

        if (!Schema::hasIndex('absensi', ['penempatan_pkl_id', 'tanggal'], 'unique')) {
            Schema::table('absensi', function (Blueprint $table) {
                $table->unique(['penempatan_pkl_id', 'tanggal']);
            });
        }

        Schema::table('absensi', function (Blueprint $table) {
            $table->boolean('di_luar_radius')->default(false)->after('lokasi_valid');
            $table->boolean('gps_tidak_tersedia')->default(false)->after('di_luar_radius');
            $table->boolean('foto_mencurigakan')->default(false)->after('gps_tidak_tersedia');
            $table->text('catatan_keamanan')->nullable()->after('foto_mencurigakan');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('absensi', function (Blueprint $table) {
            $table->dropColumn([
                'di_luar_radius',
                'gps_tidak_tersedia',
                'foto_mencurigakan',
                'catatan_keamanan',
            ]);
        });
    }
};
