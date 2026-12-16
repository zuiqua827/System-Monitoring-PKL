<?php

declare(strict_types=1);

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
        if (! Schema::hasTable('dudi_operational_hours')) {
            Schema::create('dudi_operational_hours', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('dudi_id')
                    ->constrained('dudi')
                    ->cascadeOnUpdate()
                    ->cascadeOnDelete();
                // Carbon dayOfWeek: 0=Minggu, 1=Senin, ..., 6=Sabtu
                $table->unsignedTinyInteger('day_of_week');
                $table->time('jam_masuk')->nullable();
                $table->time('jam_pulang')->nullable();
                $table->unsignedSmallInteger('toleransi_menit')->nullable()->default(15);
                $table->boolean('is_libur')->default(false);
                $table->timestamps();

                $table->unique(['dudi_id', 'day_of_week'], 'dudi_operational_hours_dudi_day_unique');
                $table->index(['dudi_id', 'is_libur'], 'dudi_operational_hours_dudi_libur_idx');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dudi_operational_hours');
    }
};
