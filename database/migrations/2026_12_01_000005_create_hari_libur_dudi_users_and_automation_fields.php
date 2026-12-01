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
        Schema::create('hari_libur', function (Blueprint $table) {
            $table->id();
            $table->date('tanggal')->unique();
            $table->string('nama');
            $table->text('keterangan')->nullable();
            $table->timestamps();
        });

        Schema::create('dudi_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dudi_id')
                ->constrained('dudi')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->string('jabatan')->nullable();
            $table->timestamps();

            $table->unique(['dudi_id', 'user_id']);
        });

        Schema::table('absensi', function (Blueprint $table) {
            $table->boolean('lupa_checkout')->default(false)->after('jam_keluar');
            $table->timestamp('dieskalasi_pada')->nullable()->after('validated_at');
            $table->boolean('auto_approved')->default(false)->after('dieskalasi_pada');
        });

        Schema::table('aktivitas', function (Blueprint $table) {
            $table->timestamp('dieskalasi_pada')->nullable()->after('approved_at');
            $table->boolean('auto_approved')->default(false)->after('dieskalasi_pada');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('aktivitas', function (Blueprint $table) {
            $table->dropColumn(['dieskalasi_pada', 'auto_approved']);
        });

        Schema::table('absensi', function (Blueprint $table) {
            $table->dropColumn(['lupa_checkout', 'dieskalasi_pada', 'auto_approved']);
        });

        Schema::dropIfExists('dudi_users');
        Schema::dropIfExists('hari_libur');
    }
};
