<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\ValidasiStatus;
use App\Models\Absensi;
use App\Models\Dudi;
use App\Models\Guru;
use App\Models\HariLibur;
use App\Models\PengajuanKetidakhadiran;
use App\Models\PenempatanPKL;
use App\Models\PeriodePKL;
use App\Models\Siswa;
use App\Models\User;
use App\Services\Interfaces\AbsensiServiceInterface;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SiswaAbsensiRekapAndTimeRegressionTest extends TestCase
{
    use RefreshDatabase;

    private User $siswaUser;
    private Siswa $siswa;
    private Dudi $dudi;
    private Guru $guru;
    private PeriodePKL $periode;
    private PenempatanPKL $penempatan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);

        $guruUser = User::factory()->create(['email_verified_at' => now()]);
        $guruUser->assignRole(UserRole::GURU->value);
        $this->guru = Guru::factory()->create(['user_id' => $guruUser->id]);

        $dudiUser = User::factory()->create(['email_verified_at' => now()]);
        $dudiUser->assignRole(UserRole::DUDI->value);
        $this->dudi = Dudi::factory()->create([
            'user_id' => $dudiUser->id,
            'nama_perusahaan' => 'PT Uji Rekap',
            'hari_operasional' => ['senin', 'selasa', 'rabu', 'kamis', 'jumat'],
            'jam_masuk' => '08:00:00',
            'batas_terlambat' => '08:15:00',
            'batas_sangat_terlambat' => '09:00:00',
            'jam_pulang' => '16:00:00',
            'is_shift' => false,
            'status_aktif' => true,
        ]);

        $this->periode = PeriodePKL::factory()->create([
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);

        $this->siswaUser = User::factory()->create(['email_verified_at' => now()]);
        $this->siswaUser->assignRole(UserRole::SISWA->value);
        $this->siswa = Siswa::factory()->create(['user_id' => $this->siswaUser->id]);

        $this->penempatan = PenempatanPKL::factory()->create([
            'periode_pkl_id' => $this->periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $this->siswa->id,
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_historical_attendance_stores_pure_time_and_displays_without_todays_date_override(): void
    {
        // Simulate viewing on 2026-12-08 after checking in on 2026-12-04 and 2026-12-07
        Carbon::setTestNow('2026-12-08 09:20:00');

        $dec04 = Absensi::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-04',
            'jam_masuk' => '07:50:00',
            'jam_keluar' => '16:10:00',
            'status' => 'hadir',
            'status_validasi' => ValidasiStatus::MENUNGGU_VALIDASI->value,
        ]);

        $dec07 = Absensi::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-07',
            'jam_masuk' => '07:45:00',
            'jam_keluar' => '16:05:00',
            'status' => 'hadir',
            'status_validasi' => ValidasiStatus::MENUNGGU_VALIDASI->value,
        ]);

        // Raw DB columns must store only normalized TIME (no today's date 2026-12-08)
        $this->assertSame('07:50:00', $dec04->getRawOriginal('jam_masuk'));
        $this->assertSame('16:10:00', $dec04->getRawOriginal('jam_keluar'));

        $dec04Fresh = $dec04->fresh();
        $dec07Fresh = $dec07->fresh();

        // Cast Carbon instance anchors to each record's real tanggal (not 2026-12-08)
        $this->assertSame('2026-12-04 07:50:00', $dec04Fresh->jam_masuk->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-04 16:10:00', $dec04Fresh->jam_keluar->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-07 07:45:00', $dec07Fresh->jam_masuk->format('Y-m-d H:i:s'));
        $this->assertSame('07:50:00', (string) $dec04Fresh->jam_masuk);

        // Even after updating unrelated field via service, stored time stays clean H:i:s
        app(AbsensiServiceInterface::class)->update($dec04Fresh, ['keterangan' => 'Dicek']);
        $this->assertSame('07:50:00', $dec04Fresh->fresh()->getRawOriginal('jam_masuk'));

        // Student index & show pages display real dates and clean HH:MM times without '2026-12-08'
        $indexResponse = $this->actingAs($this->siswaUser)->get(route('siswa.absensi.index'));
        $indexResponse->assertOk();
        $indexResponse->assertSee('04/12/2026');
        $indexResponse->assertSee('07/12/2026');
        $indexResponse->assertSee('07:50');
        $indexResponse->assertSee('16:10');
        $indexResponse->assertSee('07:45');
        $indexResponse->assertSee('16:05');
        $indexResponse->assertDontSee('2026-12-08 07:50');
        $indexResponse->assertDontSee('2026-12-08 07:45');

        $showResponse = $this->actingAs($this->siswaUser)->get(route('siswa.absensi.show', $dec04->id));
        $showResponse->assertOk();
        $showResponse->assertSee('04/12/2026');
        $showResponse->assertSee('07:50');
        $showResponse->assertSee('16:10');
        $showResponse->assertDontSee('2026-12-08 07:50');
    }

    public function test_rekap_counts_attended_records_accurately_skips_holidays_and_never_marks_attended_days_as_bolos(): void
    {
        // Today = 2026-12-08 (Tuesday)
        // Operational Mon-Fri days in Dec 2026 (without holidays) = 23 days.
        // Mark 2026-12-01 (Tue) and 2026-12-25 (Fri) as official holidays -> total wajib = 21 days.
        // Elapsed operational days up to 2026-12-08: 02 (Wed), 03 (Thu), 04 (Fri), 07 (Mon), 08 (Tue) = 5 days.
        Carbon::setTestNow('2026-12-08 09:20:00');

        HariLibur::create(['tanggal' => '2026-12-01', 'nama' => 'Libur Awal Bulan']);
        HariLibur::create(['tanggal' => '2026-12-25', 'nama' => 'Libur Natal']);

        // 2026-12-02 (Wed): Approved Sakit
        PengajuanKetidakhadiran::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-02',
            'jenis' => 'sakit',
            'alasan' => 'Demam',
            'status' => 'disetujui',
        ]);

        // 2026-12-03 (Thu): no record & no leave => ONLY 1 Bolos!

        // 2026-12-04 (Fri): Hadir (Tepat Waktu), still menunggu_validasi
        Absensi::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-04',
            'jam_masuk' => '07:50:00',
            'jam_keluar' => '16:10:00',
            'status' => 'hadir',
            'status_validasi' => ValidasiStatus::MENUNGGU_VALIDASI->value,
        ]);

        // 2026-12-07 (Mon): Terlambat, still menunggu_validasi
        Absensi::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-07',
            'jam_masuk' => '08:25:00',
            'jam_keluar' => '16:00:00',
            'status' => 'terlambat',
            'status_validasi' => ValidasiStatus::MENUNGGU_VALIDASI->value,
        ]);

        // 2026-12-08 (Today): Sangat Terlambat (still running, not Bolos)
        Absensi::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-08',
            'jam_masuk' => '09:10:00',
            'status' => 'terlambat',
            'keterangan' => 'Sangat Terlambat',
            'status_validasi' => ValidasiStatus::MENUNGGU_VALIDASI->value,
        ]);

        $rekap = app(AbsensiServiceInterface::class)->calculateAttendance($this->penempatan->id);

        $this->assertSame(21, $rekap['total_hari']);
        $this->assertSame(5, $rekap['hari_berjalan']);
        $this->assertCount(1, $rekap['hadir']);
        $this->assertCount(1, $rekap['terlambat']);
        $this->assertCount(1, $rekap['sangat_terlambat']);
        $this->assertCount(1, $rekap['sakit']);
        $this->assertSame(['2026-12-03'], $rekap['bolos']);
        $this->assertSame(1, $rekap['summary']['alfa']);
        $this->assertSame(5, $rekap['summary']['total_hari']);

        // Rejected attendance must NOT count as hadir AND must NOT falsely count as Bolos
        $dec04 = Absensi::whereDate('tanggal', '2026-12-04')->firstOrFail();
        $dec04->update(['status_validasi' => ValidasiStatus::DITOLAK->value]);

        $rekapAfterReject = app(AbsensiServiceInterface::class)->calculateAttendance($this->penempatan->id);
        $this->assertCount(0, $rekapAfterReject['hadir']);
        $this->assertSame(['2026-12-03'], $rekapAfterReject['bolos']);
    }

    public function test_status_details_stay_consistent_with_stored_status_after_guru_correction_and_checkout_date(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');

        // Historical record on 2026-12-04 with 16:05 check-out (after 16:00 jam_pulang)
        $absensi = Absensi::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-04',
            'jam_masuk' => '07:55:00',
            'jam_keluar' => '16:05:00',
            'status' => 'terlambat', // E.g. corrected manually by Guru
            'keterangan' => 'Koreksi jam masuk oleh guru',
            'status_validasi' => ValidasiStatus::DISETUJUI->value,
        ]);

        $details = app(AbsensiServiceInterface::class)->getPresensiStatusDetails($absensi, $this->dudi);

        $this->assertSame('Terlambat', $details['check_in']['status']);
        $this->assertSame('07:55', $details['check_in']['time']);
        $this->assertSame('Tepat Waktu', $details['check_out']['status']);
        $this->assertSame('16:05', $details['check_out']['time']);
    }

    public function test_detail_and_list_status_always_match_even_after_dudi_schedule_change(): void
    {
        // DUDI schedule at check-in time: jam_masuk 08:00, batas_terlambat 08:15
        Carbon::setTestNow('2026-12-08 08:10:00');
        $absensi = Absensi::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-08',
            'jam_masuk' => '08:10:00',
            'jam_keluar' => '15:30:00', // Earlier than 16:00 -> Check-out status is Pulang Sebelum Waktu
            'status' => 'hadir',
            'status_validasi' => ValidasiStatus::MENUNGGU_VALIDASI->value,
        ]);

        // Admin/DUDI later tightens schedule to jam_masuk 07:30, batas_terlambat 07:45
        $this->dudi->update([
            'jam_masuk' => '07:30:00',
            'batas_terlambat' => '07:45:00',
        ]);

        // Both list/index ("Status Hari Ini" & "Riwayat Presensi") AND detail view MUST agree: 'Tepat Waktu'
        $indexResponse = $this->actingAs($this->siswaUser)->get(route('siswa.absensi.index'));
        $indexResponse->assertOk();
        $indexResponse->assertSee('Tepat Waktu');

        $showResponse = $this->actingAs($this->siswaUser)->get(route('siswa.absensi.show', $absensi->id));
        $showResponse->assertOk();
        $showResponse->assertSee('Tepat Waktu');
        $showResponse->assertSee('Pulang Sebelum Waktu');
        $showResponse->assertViewHas('statusDetails', function (array $details): bool {
            return $details['overall']['label'] === 'Tepat Waktu'
                && $details['check_in']['status'] === 'Tepat Waktu'
                && $details['check_out']['status'] === 'Pulang Sebelum Waktu';
        });
        // Check-in overall badge matches list badge exactly (not overwritten to Terlambat)
        $this->assertSame('Tepat Waktu', $absensi->fresh()->getResolvedStatusBadge()['label']);
    }

    public function test_stale_dudi_batas_terlambat_earlier_than_jam_masuk_uses_tolerance_safely(): void
    {
        // Migration default left batas_terlambat = 08:15:00 while DUDI configured jam_masuk = 10:00:00 (toleransi 15m)
        $this->dudi->update([
            'jam_masuk' => '10:00:00',
            'toleransi_keterlambatan' => 15,
            'batas_terlambat' => '08:15:00',
        ]);

        $this->assertSame('10:15:00', $this->dudi->fresh()->getEffectiveBatasTerlambat());

        $service = app(AbsensiServiceInterface::class);
        [$status, $ket] = $service->determineCheckInStatus(
            Carbon::parse('2026-12-08 10:10:00', 'Asia/Jakarta'),
            $this->dudi->jam_masuk,
            $this->dudi->fresh()->getEffectiveBatasTerlambat(),
            $this->dudi->fresh()->getEffectiveBatasSangatTerlambat(),
        );

        $this->assertSame('hadir', $status);
        $this->assertNull($ket);
    }
}
