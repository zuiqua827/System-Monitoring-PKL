<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\ValidasiStatus;
use App\Models\Absensi;
use App\Models\Dudi;
use App\Models\DudiShift;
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
use Illuminate\Support\Facades\Storage;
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

    public function test_lupa_checkout_yesterday_does_not_block_today_checkin_and_overnight_shift_is_not_closed_at_midnight(): void
    {
        Storage::fake('public');
        $this->dudi->update([
            'latitude' => -6.5888900,
            'longitude' => 110.6684000,
            'is_shift' => true,
        ]);

        $overnightShift = DudiShift::create([
            'dudi_id' => $this->dudi->id,
            'nama_shift' => 'Shift Malam',
            'jam_masuk' => '22:00:00',
            'jam_pulang' => '06:00:00',
            'toleransi_menit' => 15,
            'is_overnight' => true,
            'is_active' => true,
        ]);

        // Case 1: Yesterday regular record closed by scheduler (lupa_checkout = true) must NOT block today's Check-In
        Absensi::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-07',
            'jam_masuk' => '08:00:00',
            'jam_keluar' => null,
            'lupa_checkout' => true,
            'status' => 'hadir',
            'status_validasi' => ValidasiStatus::MENUNGGU_VALIDASI->value,
        ]);

        Carbon::setTestNow('2026-12-08 22:05:00');
        $this->assertNull(app(AbsensiServiceInterface::class)->getTodayAbsensi($this->penempatan->id));

        $checkInResp = $this->actingAs($this->siswaUser)->post(route('siswa.absensi.check-in'), [
            'foto_base64' => $this->makeFakeCameraBase64(),
            'latitude' => -6.5888900,
            'longitude' => 110.6684000,
            'accuracy' => 10,
            'shift_id' => $overnightShift->id,
        ]);
        $checkInResp->assertRedirect(route('siswa.absensi.index'));
        $checkInResp->assertSessionHas('success');

        $overnightAbsensi = Absensi::where('penempatan_pkl_id', $this->penempatan->id)
            ->whereDate('tanggal', '2026-12-08')
            ->firstOrFail();

        // Case 2: At 00:10 next day, midnight scheduler must NOT mark overnight shift as lupa_checkout
        Carbon::setTestNow('2026-12-09 00:10:00');
        $this->artisan('absensi:mark-alfa', ['--date' => '2026-12-08'])->assertExitCode(0);

        $overnightAbsensi->refresh();
        $this->assertFalse((bool) $overnightAbsensi->lupa_checkout);
        $this->assertNull($overnightAbsensi->jam_keluar);

        // Case 3: Student can successfully check out at 05:55 on 2026-12-09 for the 2026-12-08 overnight shift
        Carbon::setTestNow('2026-12-09 05:55:00');
        $checkOutResp = $this->actingAs($this->siswaUser)->post(route('siswa.absensi.check-out'), [
            'foto_base64' => $this->makeFakeCameraBase64(),
            'latitude' => -6.5888900,
            'longitude' => 110.6684000,
            'accuracy' => 10,
        ]);
        $checkOutResp->assertRedirect(route('siswa.absensi.index'));
        $checkOutResp->assertSessionHas('success');

        $overnightAbsensi->refresh();
        $this->assertNotNull($overnightAbsensi->jam_keluar);
    }

    public function test_checkout_rejects_non_attendance_row_without_check_in(): void
    {
        Storage::fake('public');
        Carbon::setTestNow('2026-12-08 12:00:00');

        $izinRow = Absensi::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-08',
            'status' => 'izin',
            'keterangan' => 'Keperluan keluarga',
            'jam_masuk' => null,
            'jam_keluar' => null,
            'lupa_checkout' => false,
            'status_validasi' => ValidasiStatus::DISETUJUI->value,
        ]);

        $indexResponse = $this->actingAs($this->siswaUser)->get(route('siswa.absensi.index'));
        $indexResponse->assertOk();
        $indexResponse->assertSee('Status Hari Ini: Izin');
        $indexResponse->assertDontSee('Belum Check Out');

        $checkoutResponse = $this->actingAs($this->siswaUser)->post(route('siswa.absensi.check-out'), [
            'foto_base64' => $this->makeFakeCameraBase64(),
            'latitude' => -6.5888900,
            'longitude' => 110.6684000,
        ]);
        $checkoutResponse->assertSessionHas('error');
        $this->assertNull($izinRow->fresh()->jam_keluar);
    }

    public function test_checkin_accepts_selected_shift_and_comma_decimal_gps_coordinates(): void
    {
        Storage::fake('public');
        $this->dudi->update([
            'latitude' => -6.5888900,
            'longitude' => 110.6684000,
            'is_shift' => true,
        ]);

        DudiShift::create([
            'dudi_id' => $this->dudi->id,
            'nama_shift' => 'Shift Pagi',
            'jam_masuk' => '07:00:00',
            'jam_pulang' => '15:00:00',
            'toleransi_menit' => 15,
            'is_overnight' => false,
            'is_active' => true,
        ]);

        $shiftSiang = DudiShift::create([
            'dudi_id' => $this->dudi->id,
            'nama_shift' => 'Shift Siang',
            'jam_masuk' => '13:00:00',
            'jam_pulang' => '21:00:00',
            'toleransi_menit' => 15,
            'is_overnight' => false,
            'is_active' => true,
        ]);

        Carbon::setTestNow('2026-12-08 13:05:00');

        $indexResp = $this->actingAs($this->siswaUser)->get(route('siswa.absensi.index'));
        $indexResp->assertOk();
        $indexResp->assertSee('id="shift-selector"', false);
        $indexResp->assertSee('Shift Siang');

        $checkInResp = $this->actingAs($this->siswaUser)->post(route('siswa.absensi.check-in'), [
            'foto_base64' => $this->makeFakeCameraBase64(),
            'latitude' => '-6,5888900',
            'longitude' => '110,6684000',
            'accuracy' => '14,5',
            'shift_id' => $shiftSiang->id,
        ]);

        $checkInResp->assertRedirect(route('siswa.absensi.index'));
        $checkInResp->assertSessionHas('success');

        $saved = Absensi::where('penempatan_pkl_id', $this->penempatan->id)
            ->whereDate('tanggal', '2026-12-08')
            ->firstOrFail();

        $this->assertSame($shiftSiang->id, $saved->shift_id);
        $this->assertSame('hadir', $saved->status);
        $this->assertEqualsWithDelta(-6.58889, (float) $saved->latitude_masuk, 0.0001);
        $this->assertEqualsWithDelta(110.6684, (float) $saved->longitude_masuk, 0.0001);
    }

    public function test_gps_accuracy_tolerance_allows_legitimate_drift_and_rejects_far_outside_radius(): void
    {
        Storage::fake('public');
        $this->dudi->update([
            'latitude' => -6.5888900,
            'longitude' => 110.6684000,
        ]);
        Carbon::setTestNow('2026-12-08 07:55:00');

        // ~125m north of DUDI (with 100m base radius + bounded 50m GPS accuracy tolerance = 150m effective radius)
        $nearResp = $this->actingAs($this->siswaUser)->post(route('siswa.absensi.check-in'), [
            'foto_base64' => $this->makeFakeCameraBase64(),
            'latitude' => -6.5877650,
            'longitude' => 110.6684000,
            'accuracy' => 50,
        ]);
        $nearResp->assertRedirect(route('siswa.absensi.index'));
        $nearResp->assertSessionHas('success');

        // Another student ~1.1km away even with high spoofed accuracy (200m) must remain blocked (cap = 50m -> max 150m)
        $otherUser = User::factory()->create(['email_verified_at' => now()]);
        $otherUser->assignRole(UserRole::SISWA->value);
        $otherSiswa = Siswa::factory()->create(['user_id' => $otherUser->id]);
        PenempatanPKL::factory()->create([
            'periode_pkl_id' => $this->periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $otherSiswa->id,
            'status' => 'aktif',
        ]);

        $farResp = $this->actingAs($otherUser)->post(route('siswa.absensi.check-in'), [
            'foto_base64' => $this->makeFakeCameraBase64(),
            'latitude' => -6.5788900,
            'longitude' => 110.6684000,
            'accuracy' => 200,
        ]);
        $farResp->assertSessionHas('error');
        $this->assertStringContainsString('maksimal 100 m', strtolower((string) session('error')));
    }

    public function test_dudi_views_hide_anomaly_warnings_and_siswa_show_supports_rejected_resubmit(): void
    {
        Storage::fake('public');
        $this->dudi->update([
            'latitude' => -6.5888900,
            'longitude' => 110.6684000,
        ]);
        Carbon::setTestNow('2026-12-08 08:00:00');

        $absensi = Absensi::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-08',
            'jam_masuk' => '08:00:00',
            'status' => 'hadir',
            'status_validasi' => ValidasiStatus::DITOLAK->value,
            'catatan_validasi' => 'Foto buram, harap foto ulang',
            'di_luar_radius' => true,
            'gps_tidak_tersedia' => true,
            'foto_mencurigakan' => true,
            'catatan_keamanan' => 'Anomali internal flag',
        ]);

        $dudiUser = $this->dudi->user;
        $dudiIndex = $this->actingAs($dudiUser)->get(route('dudi.absensi.index'));
        $dudiIndex->assertOk();
        $dudiIndex->assertDontSee('Anomali');

        $dudiShow = $this->actingAs($dudiUser)->get(route('dudi.absensi.show', $absensi->id));
        $dudiShow->assertOk();
        $dudiShow->assertDontSee('Peringatan Anomali');
        $dudiShow->assertDontSee('Foto Mencurigakan');

        $siswaShow = $this->actingAs($this->siswaUser)->get(route('siswa.absensi.show', $absensi->id));
        $siswaShow->assertOk();
        $siswaShow->assertSee('Kirim Ulang Bukti Kehadiran (Revisi)');
        $siswaShow->assertSee('Foto buram, harap foto ulang');
        $siswaShow->assertSee(route('siswa.absensi.resubmit', $absensi->id));

        $resubmitResp = $this->actingAs($this->siswaUser)->post(route('siswa.absensi.resubmit', $absensi->id), [
            'foto_base64' => $this->makeFakeCameraBase64(),
            'latitude' => -6.5888900,
            'longitude' => 110.6684000,
            'accuracy' => 12,
        ]);
        $resubmitResp->assertRedirect(route('siswa.absensi.show', $absensi->id));
        $resubmitResp->assertSessionHas('success');

        $absensi->refresh();
        $this->assertSame(ValidasiStatus::MENUNGGU_VALIDASI->value, $absensi->status_validasi);
        $this->assertTrue((bool) $absensi->validasi_lokasi_aktif);
    }

    private function makeFakeCameraBase64(): string
    {
        $img = imagecreatetruecolor(100, 100);
        ob_start();
        imagejpeg($img, null, 85);
        $bytes = ob_get_clean();
        imagedestroy($img);

        return 'data:image/jpeg;base64,' . base64_encode((string) $bytes);
    }
}
