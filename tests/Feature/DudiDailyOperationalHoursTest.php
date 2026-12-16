<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AbsensiStatus;
use App\Enums\UserRole;
use App\Models\Absensi;
use App\Models\Dudi;
use App\Models\DudiOperationalHour;
use App\Models\Guru;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\PenempatanPKL;
use App\Models\PeriodePKL;
use App\Models\Siswa;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DudiDailyOperationalHoursTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;
    private User $dudiUser;
    private Dudi $dudi;
    private User $siswaUser;
    private Siswa $siswa;
    private PenempatanPKL $penempatan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        Storage::fake('local');
        Storage::fake('public');

        $this->adminUser = User::factory()->create(['email_verified_at' => now()]);
        $this->adminUser->assignRole(UserRole::SUPER_ADMIN->value);

        $guruUser = User::factory()->create(['email_verified_at' => now()]);
        $guruUser->assignRole(UserRole::GURU->value);
        $guru = Guru::create([
            'user_id' => $guruUser->id,
            'nip' => '198501012010011001',
            'nama' => 'Pak Guru',
        ]);

        $this->dudiUser = User::factory()->create(['email_verified_at' => now()]);
        $this->dudiUser->assignRole(UserRole::DUDI->value);
        $this->dudi = Dudi::create([
            'user_id' => $this->dudiUser->id,
            'nama_perusahaan' => 'PT Jadwal Dinamis',
            'penanggung_jawab' => 'Ibu Rina',
            'latitude' => -6.2000000,
            'longitude' => 106.8166660,
            'radius' => 200,
            'jam_masuk' => '08:00:00',
            'batas_terlambat' => '08:15:00',
            'batas_sangat_terlambat' => '09:00:00',
            'jam_pulang' => '17:00:00',
            'toleransi_keterlambatan' => 15,
            'hari_operasional' => ['senin', 'selasa', 'rabu', 'kamis', 'jumat'],
            'status_aktif' => true,
        ]);

        $jurusan = Jurusan::create(['kode' => 'RPL', 'nama' => 'Rekayasa Perangkat Lunak']);
        $kelas = Kelas::create([
            'jurusan_id' => $jurusan->id,
            'nama' => 'XII RPL 1',
            'tingkat' => 12,
            'tahun_ajaran' => '2026/2027',
        ]);
        $periode = PeriodePKL::create([
            'nama' => 'PKL 2026',
            'tahun_ajaran' => '2026/2027',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'Aktif',
        ]);

        $this->siswaUser = User::factory()->create(['email_verified_at' => now()]);
        $this->siswaUser->assignRole(UserRole::SISWA->value);
        $this->siswa = Siswa::create([
            'user_id' => $this->siswaUser->id,
            'class_id' => $kelas->id,
            'nis' => '20268801',
            'nama' => 'Siti Siswa',
        ]);

        $this->penempatan = PenempatanPKL::create([
            'periode_pkl_id' => $periode->id,
            'guru_id' => $guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $this->siswa->id,
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
            'mode_kerja' => 'WFO',
            'validasi_lokasi' => true,
        ]);
    }

    private function makePhoto(): string
    {
        $img = imagecreatetruecolor(80, 80);
        ob_start();
        imagejpeg($img, null, 80);
        $bytes = ob_get_clean();
        imagedestroy($img);

        return 'data:image/jpeg;base64,' . base64_encode((string) $bytes);
    }

    public function test_migration_schema_and_backward_compatible_fallback_work(): void
    {
        $this->assertTrue(Schema::hasTable('dudi_operational_hours'));
        $this->assertTrue(Schema::hasColumns('dudi_operational_hours', [
            'id', 'dudi_id', 'day_of_week', 'jam_masuk', 'jam_pulang', 'toleransi_menit', 'is_libur',
        ]));

        // DUDI with default jam_masuk/jam_pulang falls back cleanly
        $monday = Carbon::create(2026, 12, 14, 8, 10, 0, 'Asia/Jakarta');
        $schedule = $this->dudi->resolveEffectiveScheduleForDate($monday);
        $this->assertSame('default', $schedule['source']);
        $this->assertSame('08:00:00', $schedule['jam_masuk']);
        $this->assertTrue($this->dudi->hasOperationalScheduleConfigured());

        // DUDI with neither daily hours nor default hours reports unconfigured
        $unconfiguredDudi = new Dudi([
            'nama_perusahaan' => 'PT Belum Diatur',
            'jam_masuk' => null,
            'jam_pulang' => null,
            'status_aktif' => true,
        ]);
        $this->assertFalse($unconfiguredDudi->hasOperationalScheduleConfigured());
        $unconfiguredSchedule = $unconfiguredDudi->resolveEffectiveScheduleForDate($monday);
        $this->assertSame('unconfigured', $unconfiguredSchedule['source']);
        $this->assertFalse($unconfiguredSchedule['is_configured']);
    }

    public function test_dudi_and_admin_can_save_per_day_schedules_and_checkin_evaluates_by_day_of_week(): void
    {
        // DUDI saves Senin-Kamis 08:00-17:00 (tol 15m), Jumat 07:30-11:30 (tol 10m), Sabtu & Minggu libur
        $dailyPayload = [
            1 => ['is_libur' => '0', 'jam_masuk' => '08:00', 'jam_pulang' => '17:00', 'toleransi_menit' => 15],
            2 => ['is_libur' => '0', 'jam_masuk' => '08:00', 'jam_pulang' => '17:00', 'toleransi_menit' => 15],
            3 => ['is_libur' => '0', 'jam_masuk' => '08:00', 'jam_pulang' => '17:00', 'toleransi_menit' => 15],
            4 => ['is_libur' => '0', 'jam_masuk' => '08:00', 'jam_pulang' => '17:00', 'toleransi_menit' => 15],
            5 => ['is_libur' => '0', 'jam_masuk' => '07:30', 'jam_pulang' => '11:30', 'toleransi_menit' => 10],
            6 => ['is_libur' => '1'],
            0 => ['is_libur' => '1'],
        ];

        $this->actingAs($this->dudiUser)
            ->get(route('dudi.operasional.edit'))
            ->assertOk()
            ->assertSee('Jadwal Operasional Per Hari')
            ->assertSee('Terapkan jam Senin ke Senin–Jumat');

        $this->actingAs($this->dudiUser)
            ->put(route('dudi.operasional.update'), [
                'jam_masuk' => '08:00',
                'batas_terlambat' => '08:15',
                'batas_sangat_terlambat' => '09:00',
                'jam_pulang' => '17:00',
                'hari_operasional' => ['senin', 'selasa', 'rabu', 'kamis', 'jumat'],
                'daily_hours' => $dailyPayload,
            ])
            ->assertRedirect(route('dudi.operasional.edit'))
            ->assertSessionHas('success');

        $this->assertSame(7, DudiOperationalHour::where('dudi_id', $this->dudi->id)->count());
        $fridayRow = DudiOperationalHour::where('dudi_id', $this->dudi->id)
            ->where('day_of_week', Carbon::FRIDAY)
            ->firstOrFail();
        $this->assertSame('07:30:00', $fridayRow->getNormalizedJamMasuk());
        $this->assertSame('11:30:00', $fridayRow->getNormalizedJamPulang());
        $this->assertSame(10, $fridayRow->toleransi_menit);

        $saturday = Carbon::create(2026, 12, 19, 9, 0, 0, 'Asia/Jakarta');
        $friday = Carbon::create(2026, 12, 18, 7, 50, 0, 'Asia/Jakarta');
        $this->assertFalse($this->dudi->fresh()->isHariOperasional($saturday));
        $this->assertTrue($this->dudi->fresh()->isHariOperasional($friday));

        // 1. Check-in on Monday (2026-12-14) at 08:10 WIB -> HADIR (tolerance 15m from 08:00)
        Carbon::setTestNow(Carbon::create(2026, 12, 14, 8, 10, 0, 'Asia/Jakarta'));
        try {
            $this->actingAs($this->siswaUser)
                ->post(route('siswa.absensi.check-in'), [
                    'foto_base64' => $this->makePhoto(),
                    'latitude' => -6.2000100,
                    'longitude' => 106.8166660,
                ])
                ->assertRedirect(route('siswa.absensi.index'));

            $monAbsensi = Absensi::where('penempatan_pkl_id', $this->penempatan->id)
                ->whereDate('tanggal', '2026-12-14')
                ->firstOrFail();
            $this->assertSame(AbsensiStatus::HADIR->value, $monAbsensi->status);

            // Check-out on Monday so Tuesday/Friday can proceed cleanly
            Carbon::setTestNow(Carbon::create(2026, 12, 14, 17, 5, 0, 'Asia/Jakarta'));
            $this->actingAs($this->siswaUser)
                ->post(route('siswa.absensi.check-out'), [
                    'foto_base64' => $this->makePhoto(),
                    'latitude' => -6.2000100,
                    'longitude' => 106.8166660,
                ])
                ->assertRedirect(route('siswa.absensi.index'));

            // 2. Check-in on Friday (2026-12-18) at 07:50 WIB -> TERLAMBAT (Friday masuk 07:30 + 10m = 07:40!)
            Carbon::setTestNow(Carbon::create(2026, 12, 18, 7, 50, 0, 'Asia/Jakarta'));
            $this->actingAs($this->siswaUser)
                ->post(route('siswa.absensi.check-in'), [
                    'foto_base64' => $this->makePhoto(),
                    'latitude' => -6.2000100,
                    'longitude' => 106.8166660,
                ])
                ->assertRedirect(route('siswa.absensi.index'));

            $friAbsensi = Absensi::where('penempatan_pkl_id', $this->penempatan->id)
                ->whereDate('tanggal', '2026-12-18')
                ->firstOrFail();
            $this->assertSame(AbsensiStatus::TERLAMBAT->value, $friAbsensi->status);
        } finally {
            Carbon::setTestNow();
        }

        // Admin updates Saturday as half-day (08:00-12:00) via Admin DUDI detail page
        $dailyPayload[6] = ['is_libur' => '0', 'jam_masuk' => '08:00', 'jam_pulang' => '12:00', 'toleransi_menit' => 10];
        $this->actingAs($this->adminUser)
            ->put(route('admin.dudi.operational-hours.update', $this->dudi->id), [
                '_daily_only' => '1',
                'daily_hours' => $dailyPayload,
            ])
            ->assertRedirect(route('admin.dudi.show', $this->dudi->id))
            ->assertSessionHas('success');

        $this->assertTrue($this->dudi->fresh()->isHariOperasional($saturday));
        $this->assertSame('12:00:00', $this->dudi->fresh()->resolveEffectiveScheduleForDate($saturday)['jam_pulang']);
    }
}
