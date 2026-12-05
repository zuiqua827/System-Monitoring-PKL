<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dudi', function (Blueprint $table): void {
            if (! Schema::hasColumn('dudi', 'sync_status')) {
                $table->string('sync_status', 20)->default('pending')->after('sipintu_id');
                $table->index('sync_status', 'dudi_sync_status_idx');
            }

            if (! Schema::hasColumn('dudi', 'last_synced_at')) {
                $table->timestamp('last_synced_at')->nullable()->after('sipintu_synced_at');
            }

            if (! Schema::hasColumn('dudi', 'sync_error')) {
                $table->text('sync_error')->nullable()->after('last_synced_at');
            }
        });

        // Preserve existing SiPintu-connected DUDI records by marking them 'synced'
        DB::table('dudi')
            ->where(function ($query): void {
                $query->whereNotNull('sipintu_id')
                    ->orWhereNotNull('sipintu_user_id');
            })
            ->update([
                'sync_status' => 'synced',
                'last_synced_at' => DB::raw('COALESCE(sipintu_synced_at, updated_at)'),
            ]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('dudi', 'sync_status')) {
            Schema::table('dudi', function (Blueprint $table): void {
                $table->dropIndex('dudi_sync_status_idx');
            });
        }

        $columns = array_values(array_filter(
            ['sync_error', 'last_synced_at', 'sync_status'],
            static fn (string $col): bool => Schema::hasColumn('dudi', $col),
        ));

        if ($columns !== []) {
            Schema::table('dudi', function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }
};
