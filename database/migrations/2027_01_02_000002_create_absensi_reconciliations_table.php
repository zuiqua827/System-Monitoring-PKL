<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('absensi_reconciliations')) {
            Schema::create('absensi_reconciliations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('penempatan_pkl_id')
                    ->constrained('penempatan_pkl')
                    ->cascadeOnUpdate()
                    ->cascadeOnDelete();
                $table->foreignId('absensi_id')
                    ->nullable()
                    ->constrained('absensi')
                    ->cascadeOnUpdate()
                    ->nullOnDelete();
                $table->foreignId('dudi_id')
                    ->constrained('dudi')
                    ->cascadeOnUpdate()
                    ->cascadeOnDelete();
                $table->date('tanggal');
                $table->unsignedTinyInteger('bulan');
                $table->unsignedSmallInteger('tahun');
                $table->string('status_verifikasi', 32)->default('belum_diperiksa');
                $table->string('kategori_temuan', 50)->nullable();
                $table->string('proposed_action', 50)->nullable();
                $table->json('before_data')->nullable();
                $table->json('after_data')->nullable();
                $table->json('rekap_before')->nullable();
                $table->json('rekap_after')->nullable();
                $table->text('alasan')->nullable();
                $table->text('catatan_guru')->nullable();
                $table->foreignId('requested_by')
                    ->nullable()
                    ->constrained('users')
                    ->cascadeOnUpdate()
                    ->nullOnDelete();
                $table->timestamp('requested_at')->nullable();
                $table->foreignId('approved_by')
                    ->nullable()
                    ->constrained('users')
                    ->cascadeOnUpdate()
                    ->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();

                $table->unique(['penempatan_pkl_id', 'tanggal'], 'absensi_reconciliations_penempatan_tanggal_unique');
                $table->index(['dudi_id', 'tahun', 'bulan', 'status_verifikasi'], 'absensi_reconciliations_dudi_periode_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('absensi_reconciliations');
    }
};
