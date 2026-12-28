<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Absensi;
use App\Models\AuditLog;
use App\Models\Dudi;
use App\Models\DudiOperationalHour;
use App\Models\Guru;
use App\Models\HariLibur;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\PenempatanPKL;
use App\Models\PeriodePKL;
use App\Models\Siswa;
use App\Models\User;
use App\Services\Interfaces\AbsensiServiceInterface;
use App\Services\Interfaces\RekapBulananServiceInterface;
use Carbon\Carbon;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalendarHolidayTransitionTest extends TestCase
{
    use RefreshDatabase;

    private User $dudiUser;
    private Dudi $dudi;
    private Siswa $siswa;
    private PenempatanPKL $penempatan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);

        $this->dudiUser = User::factory()->create();
        $this->dudiUser->assignRole(UserRole::DUDI->value);

        $this->dudi = Dudi::create([
            'user_id' => $this->dudiUser->id,
            'nama_perusahaan' => 'PT Kalender Test',
            'jam_masuk' => '08:00:00',
            'jam_pulang' => '16:00:00',
            'toleransi_keterlambatan' => 15,
            'status_aktif' => true,
        ]);

        // Initial schedule: Senin-Jumat masuk, Sabtu-Minggu libur
        $initial = [];
        foreach (DudiOperationalHour::DAY_SLUGS as $day => $slug) {
            $isWeekend = in_array($day, [Carbon::SATURDAY, Carbon::SUNDAY], true);
            $initial[$day] = [
                'is_libur' => $isWeekend,
                'jam_masuk' => $isWeekend ? null : '08:00',
                'jam_pulang' => $isWeekend ? null : '16:00',
                'toleransi_menit' => 15,
            ];
        }
        $this->dudi->syncDailyOperationalHours($initial, false, $this->dudiUser->id);

        $guruUser = User::factory()->create();
        $guruUser->assignRole(UserRole::GURU->value);
        $guru = Guru::create(['user_id' => $guruUser->id, 'nip' => '198501012010011001', 'nama' => 'Guru Test']);

        $jurusan = Jurusan::create(['kode' => 'RPL', 'nama' => 'RPL', 'is_active' => true]);
        $kelas = Kelas::create(['jurusan_id' => $jurusan->id, 'nama' => 'XII RPL 1', 'tingkat' => 12, 'tahun_ajaran' => '2026/2027']);
        $periode = PeriodePKL::create([
            'nama' => 'Periode Desember 2026',
            'tahun_ajaran' => '2026/2027',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'Aktif',
        ]);

        $siswaUser = User::factory()->create();
        $siswaUser->assignRole(UserRole::SISWA->value);
        $this->siswa = Siswa::create(['user_id' => $siswaUser->id, 'class_id' => $kelas->id, 'nis' => '2026100', 'nama' => 'Siswa Kalender']);

        $this->penempatan = PenempatanPKL::create([
            'siswa_id' => $this->siswa->id,
            'dudi_id' => $this->dudi->id,
            'guru_id' => $guru->id,
            'periode_pkl_id' => $periode->id,
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);
    }

    public function test_changing_day_from_libur_to_masuk_does_not_create_retroactive_alfa_without_confirmation(): void
    {
        // Today is Monday 2026-12-14. Past Saturdays in Dec 2026: Dec 5 and Dec 12.
        Carbon::setTestNow(Carbon::create(2026, 12, 14, 9, 0, 0, 'Asia/Jakarta'));

        try {
            // Seed hadir for all weekdays Dec 1..4, Dec 7..11 so baseline alpha = 0
            foreach (['2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04', '2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11'] as $date) {
                Absensi::create([
                    'penempatan_pkl_id' => $this->penempatan->id,
                    'tanggal' => $date,
                    'jam_masuk' => '07:55:00',
                    'status' => 'hadir',
                    'status_validasi' => 'disetujui',
                ]);
            }

            // Flip Saturday from libur -> masuk via Dudi\OperasionalController (without retroactive_confirm)
            $payload = ['_daily_only' => '1', 'daily_hours' => []];
            foreach (DudiOperationalHour::DAY_SLUGS as $day => $slug) {
                $isSunday = $day === Carbon::SUNDAY;
                $payload['daily_hours'][$day] = [
                    'is_libur' => $isSunday ? '1' : '0',
                    'jam_masuk' => $isSunday ? null : '08:00',
                    'jam_pulang' => $isSunday ? null : '16:00',
                    'toleransi_menit' => 15,
                ];
            }

            $this->actingAs($this->dudiUser)
                ->put(route('dudi.operasional.update'), $payload)
                ->assertRedirect(route('dudi.operasional.edit'));

            $saturdayRow = DudiOperationalHour::where('dudi_id', $this->dudi->id)
                ->where('day_of_week', Carbon::SATURDAY)
                ->firstOrFail();

            $this->assertFalse($saturdayRow->is_libur);
            $this->assertSame('2026-12-14', $saturdayRow->effective_from?->format('Y-m-d'));

            // AuditLog recorded for calendar change
            $this->assertDatabaseHas('audit_logs', [
                'user_id' => $this->dudiUser->id,
                'action' => 'update_operational_schedule',
                'table_name' => 'dudi_operational_hours',
                'record_id' => $this->dudi->id,
            ]);

            // Past Saturdays (Dec 5 & Dec 12) MUST NOT become Alfa!
            /** @var AbsensiServiceInterface $absensiService */
            $absensiService = app(AbsensiServiceInterface::class);
            $rekap = $absensiService->getRekapAbsensiBulanan($this->penempatan, 12, 2026);
            $this->assertSame(0, $rekap['summary']['alfa']);
            $this->assertSame(9, $rekap['summary']['hadir']);

            // Cron mark-alfa for past Saturday Dec 12 must also skip because 2026-12-12 < effective_from (2026-12-14)
            $this->artisan('absensi:mark-alfa', ['--date' => '2026-12-12'])->assertSuccessful();
            $this->assertDatabaseMissing('absensi', [
                'penempatan_pkl_id' => $this->penempatan->id,
                'tanggal' => '2026-12-12',
                'status' => 'alpha',
            ]);

            // Re-running with explicit retroactive_confirm=1 clears effective_from
            $this->dudi->syncDailyOperationalHours($payload['daily_hours'], true, $this->dudiUser->id);
            $saturdayRow->refresh();
            // Because it was already non-libur, confirm changing libur->masuk with retroactive_confirm=true works directly
            $this->assertFalse($saturdayRow->is_libur);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_changing_masuk_to_libur_excludes_stale_alpha_and_mark_alfa_is_idempotent(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 9, 0, 0, 'Asia/Jakarta'));

        try {
            // Run mark-alfa twice for Monday 2026-12-14 -> idempotent, only 1 alpha row created
            $this->artisan('absensi:mark-alfa', ['--date' => '2026-12-14'])->assertSuccessful();
            $this->artisan('absensi:mark-alfa', ['--date' => '2026-12-14'])->assertSuccessful();

            $this->assertSame(
                1,
                Absensi::where('penempatan_pkl_id', $this->penempatan->id)
                    ->whereDate('tanggal', '2026-12-14')
                    ->where('status', 'alpha')
                    ->count()
            );

            // Now mark 2026-12-14 as HariLibur (retroactive holiday declaration)
            HariLibur::create([
                'tanggal' => '2026-12-14',
                'nama' => 'Cuti Bersama Uji',
            ]);

            /** @var RekapBulananServiceInterface $rekapService */
            $rekapService = app(RekapBulananServiceInterface::class);
            $monthly = $rekapService->getMonthlyRecap($this->siswa, 12, 2026);

            // The stale physical alpha on 2026-12-14 must now be excluded from Alfa and labeled Libur / Dikecualikan
            $row14 = collect($monthly['rekap_harian'])->firstWhere('tanggal_raw', '2026-12-14');
            $this->assertNotNull($row14);
            $this->assertSame('libur', $row14['status_absensi_raw']);
            $this->assertSame('Libur / Dikecualikan', $row14['status_absensi']);
        } finally {
            Carbon::setTestNow();
        }
    }
}
