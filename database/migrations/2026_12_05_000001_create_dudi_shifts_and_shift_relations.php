<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('dudi', 'is_shift')) {
            Schema::table('dudi', function (Blueprint $table): void {
                $table->boolean('is_shift')->default(false)->after('status_aktif');
            });
        }

        if (! Schema::hasTable('dudi_shifts')) {
            Schema::create('dudi_shifts', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('dudi_id')->constrained('dudi')->cascadeOnDelete();
                $table->string('nama_shift', 100);
                $table->time('jam_masuk');
                $table->time('jam_pulang');
                $table->unsignedSmallInteger('toleransi_menit')->default(15);
                $table->boolean('is_overnight')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();

                $table->index(['dudi_id', 'is_active'], 'dudi_shifts_dudi_active_idx');
            });
        }

        if (! Schema::hasColumn('penempatan_pkl', 'shift_id')) {
            Schema::table('penempatan_pkl', function (Blueprint $table): void {
                $table->foreignId('shift_id')
                    ->nullable()
                    ->after('dudi_id')
                    ->constrained('dudi_shifts')
                    ->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('absensi', 'shift_id')) {
            Schema::table('absensi', function (Blueprint $table): void {
                $table->foreignId('shift_id')
                    ->nullable()
                    ->after('penempatan_pkl_id')
                    ->constrained('dudi_shifts')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('absensi', 'shift_id')) {
            Schema::table('absensi', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('shift_id');
            });
        }

        if (Schema::hasColumn('penempatan_pkl', 'shift_id')) {
            Schema::table('penempatan_pkl', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('shift_id');
            });
        }

        Schema::dropIfExists('dudi_shifts');

        if (Schema::hasColumn('dudi', 'is_shift')) {
            Schema::table('dudi', function (Blueprint $table): void {
                $table->dropColumn('is_shift');
            });
        }
    }
};
