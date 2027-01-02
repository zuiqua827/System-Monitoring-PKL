<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hari_libur')) {
            Schema::table('hari_libur', function (Blueprint $table): void {
                if (! Schema::hasColumn('hari_libur', 'kategori')) {
                    $table->string('kategori', 30)->default('nasional')->after('nama');
                }
                if (! Schema::hasColumn('hari_libur', 'created_by')) {
                    $table->foreignId('created_by')
                        ->nullable()
                        ->after('keterangan')
                        ->constrained('users')
                        ->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('hari_libur')) {
            Schema::table('hari_libur', function (Blueprint $table): void {
                if (Schema::hasColumn('hari_libur', 'created_by')) {
                    $table->dropConstrainedForeignId('created_by');
                }
                if (Schema::hasColumn('hari_libur', 'kategori')) {
                    $table->dropColumn('kategori');
                }
            });
        }
    }
};
