<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Dudi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MigrationRollbackSafetyTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_migrations_rollback_and_re_migrate_cleanly_while_preserving_legacy_data(): void
    {
        // Confirm columns/tables exist after initial RefreshDatabase migrate
        $this->assertTrue(Schema::hasTable('dudi_shifts'));
        $this->assertTrue(Schema::hasColumn('dudi', 'is_shift'));
        $this->assertTrue(Schema::hasColumn('penempatan_pkl', 'shift_id'));
        $this->assertTrue(Schema::hasColumn('absensi', 'shift_id'));
        $this->assertTrue(Schema::hasColumn('dudi', 'sync_status'));
        $this->assertTrue(Schema::hasColumn('dudi', 'last_synced_at'));
        $this->assertTrue(Schema::hasColumn('dudi', 'sync_error'));
        $this->assertTrue(Schema::hasTable('dudi_operational_hours'));
        $this->assertTrue(Schema::hasColumn('periode_pkl', 'tanggal_efektif_penilaian'));

        // Rollback the 4 recent migrations (2026_12_05_* and 2026_12_16_*)
        $exitRollback = Artisan::call('migrate:rollback', ['--step' => 4, '--force' => true]);
        $this->assertSame(0, $exitRollback);

        $this->assertFalse(Schema::hasTable('dudi_operational_hours'));
        $this->assertFalse(Schema::hasColumn('periode_pkl', 'tanggal_efektif_penilaian'));
        $this->assertFalse(Schema::hasTable('dudi_shifts'));
        $this->assertFalse(Schema::hasColumn('dudi', 'is_shift'));
        $this->assertFalse(Schema::hasColumn('penempatan_pkl', 'shift_id'));
        $this->assertFalse(Schema::hasColumn('absensi', 'shift_id'));
        $this->assertFalse(Schema::hasColumn('dudi', 'sync_status'));
        $this->assertFalse(Schema::hasColumn('dudi', 'last_synced_at'));
        $this->assertFalse(Schema::hasColumn('dudi', 'sync_error'));

        // Seed legacy DUDI data BEFORE re-running migrate (1 linked to SiPintu, 1 local without SiPintu)
        $user1 = User::factory()->create(['email_verified_at' => now()]);
        $user2 = User::factory()->create(['email_verified_at' => now()]);

        $legacySipintuDudiId = DB::table('dudi')->insertGetId([
            'user_id' => $user1->id,
            'nama_perusahaan' => 'PT Legacy SiPintu',
            'sipintu_id' => 'sp-legacy-99',
            'alamat' => 'Jl. Industri No. 1',
            'jam_masuk' => '08:00:00',
            'jam_pulang' => '16:00:00',
            'status_aktif' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $legacyLocalDudiId = DB::table('dudi')->insertGetId([
            'user_id' => $user2->id,
            'nama_perusahaan' => 'CV Lokal Mandiri',
            'sipintu_id' => null,
            'alamat' => 'Jl. Raya No. 2',
            'jam_masuk' => '08:00:00',
            'jam_pulang' => '16:00:00',
            'status_aktif' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Re-apply migrations and verify legacy data is preserved & backfilled safely
        $exitMigrate = Artisan::call('migrate', ['--force' => true]);
        $this->assertSame(0, $exitMigrate);

        $sipintuDudi = Dudi::findOrFail($legacySipintuDudiId);
        $localDudi = Dudi::findOrFail($legacyLocalDudiId);

        $this->assertFalse((bool) $sipintuDudi->is_shift);
        $this->assertSame('synced', $sipintuDudi->sync_status);
        $this->assertNotNull($sipintuDudi->last_synced_at);

        $this->assertFalse((bool) $localDudi->is_shift);
        $this->assertSame('pending', $localDudi->sync_status);
        $this->assertTrue(Schema::hasTable('dudi_operational_hours'));
        $this->assertTrue(Schema::hasColumn('periode_pkl', 'tanggal_efektif_penilaian'));
    }
}
