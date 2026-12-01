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
            $table->string('status_validasi', 30)
                ->default('menunggu_validasi')
                ->after('status')
                ->index();
            $table->foreignId('validated_by')
                ->nullable()
                ->after('keterangan')
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('validated_at')
                ->nullable()
                ->after('validated_by');
            $table->text('catatan_validasi')
                ->nullable()
                ->after('validated_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('absensi', function (Blueprint $table) {
            $table->dropForeign(['validated_by']);
            $table->dropIndex(['status_validasi']);
            $table->dropColumn([
                'status_validasi',
                'validated_by',
                'validated_at',
                'catatan_validasi',
            ]);
        });
    }
};
