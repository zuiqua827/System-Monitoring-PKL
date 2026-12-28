<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('dudi_operational_hours')) {
            Schema::table('dudi_operational_hours', function (Blueprint $table): void {
                if (! Schema::hasColumn('dudi_operational_hours', 'effective_from')) {
                    $table->date('effective_from')->nullable()->after('is_libur');
                }
                if (! Schema::hasColumn('dudi_operational_hours', 'schedule_updated_at')) {
                    $table->timestamp('schedule_updated_at')->nullable()->after('effective_from');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('dudi_operational_hours')) {
            Schema::table('dudi_operational_hours', function (Blueprint $table): void {
                $drops = array_values(array_filter([
                    Schema::hasColumn('dudi_operational_hours', 'effective_from') ? 'effective_from' : null,
                    Schema::hasColumn('dudi_operational_hours', 'schedule_updated_at') ? 'schedule_updated_at' : null,
                ]));
                if ($drops !== []) {
                    $table->dropColumn($drops);
                }
            });
        }
    }
};
