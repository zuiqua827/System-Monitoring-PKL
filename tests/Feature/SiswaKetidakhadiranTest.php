<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\ValidasiStatus;
use App\Models\Absensi;
use App\Models\Dudi;
use App\Models\Guru;
use App\Models\PenempatanPKL;
use App\Models\PengajuanKetidakhadiran;
use App\Models\PeriodePKL;
use App\Models\Siswa;
use App\Models\User;
use App\Notifications\PklEventNotification;
use App\Services\Interfaces\AbsensiServiceInterface;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SiswaKetidakhadiranTest extends TestCase
{
    use RefreshDatabase;

    private User $siswaUser;
    private Siswa $siswa;
    private User $dudiUser;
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

        $this->dudiUser = User::factory()->create(['name' => 'Pembimbing DUDI', 'email_verified_at' => now()]);
        $this->dudiUser->assignRole(UserRole::DUDI->value);
        $this->dudi = Dudi::factory()->create([
            'user_id' => $this->dudiUser->id,
            'nama_perusahaan' => 'PT Uji Ketidakhadiran',
            'hari_operasional' => ['senin', 'selasa', 'rabu', 'kamis', 'jumat'],
            'jam_masuk' => '08:00:00',
            'batas_terlambat' => '08:15:00',
            'batas_sangat_terlambat' => '09:00:00',
            'jam_pulang' => '16:00:00',
            'status_aktif' => true,
        ]);

        $this->periode = PeriodePKL::factory()->create([
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);

        $this->siswaUser = User::factory()->create(['email_verified_at' => now()]);
        $this->siswaUser->assignRole(UserRole::SISWA->value);
        $this->siswa = Siswa::factory()->create([
            'user_id' => $this->siswaUser->id,
            'nama' => 'Siswa Uji',
        ]);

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

    public function test_siswa_can_submit_and_dudi_approval_syncs_absensi_without_bolos(): void
    {
        Storage::fake('public');
        Notification::fake();
        Carbon::setTestNow('2026-12-03 08:30:00');

        $file = UploadedFile::fake()->image('surat_dokter.jpg', 400, 300);

        $storeResp = $this->actingAs($this->siswaUser)
            ->post(route('siswa.ketidakhadiran.store'), [
                'tanggal' => '2026-12-03',
                'jenis' => 'sakit',
                'alasan' => 'Demam tinggi perlu istirahat',
                'lampiran' => $file,
            ]);

        $storeResp->assertRedirect(route('siswa.ketidakhadiran.index'));
        $storeResp->assertSessionHas('success');

        $pengajuan = PengajuanKetidakhadiran::where('penempatan_pkl_id', $this->penempatan->id)->firstOrFail();
        $this->assertSame('menunggu', $pengajuan->status);
        $this->assertNotNull($pengajuan->lampiran);
        Storage::disk('public')->assertExists($pengajuan->lampiran);
        Notification::assertSentTo($this->dudiUser, PklEventNotification::class);

        $indexResp = $this->actingAs($this->siswaUser)->get(route('siswa.ketidakhadiran.index'));
        $indexResp->assertOk();
        $indexResp->assertSee('Demam tinggi perlu istirahat');
        $indexResp->assertSee('Batalkan');

        // DUDI approves
        $processResp = $this->actingAs($this->dudiUser)
            ->post(route('dudi.ketidakhadiran.process', $pengajuan->id), [
                'status' => 'disetujui',
                'catatan' => 'Lekas sembuh',
            ]);
        $processResp->assertRedirect(route('dudi.ketidakhadiran.index'));
        $processResp->assertSessionHas('success');

        Notification::assertSentTo($this->siswaUser, PklEventNotification::class);

        $absensi = Absensi::where('penempatan_pkl_id', $this->penempatan->id)
            ->whereDate('tanggal', '2026-12-03')
            ->firstOrFail();

        $this->assertSame('sakit', $absensi->status);
        $this->assertSame(ValidasiStatus::DISETUJUI->value, $absensi->status_validasi);
        $this->assertSame($this->dudiUser->id, $absensi->validated_by);

        // Verify rekap counts 2026-12-03 under Sakit, never Bolos
        Carbon::setTestNow('2026-12-08 10:00:00');
        $rekap = app(AbsensiServiceInterface::class)->calculateAttendance($this->penempatan->id, '2026-12-03', '2026-12-03');
        $this->assertCount(1, $rekap['sakit']);
        $this->assertSame([], $rekap['bolos']);
    }

    public function test_late_approval_and_stale_alpha_record_yield_to_approved_leave_in_rekap(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');

        // Case 1: MarkAlfaAbsensi created 'alpha' for 2026-12-03 before DUDI approved student's late submission
        $alphaRow = Absensi::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-03',
            'status' => 'alpha',
            'status_validasi' => ValidasiStatus::DISETUJUI->value,
            'keterangan' => 'Sistem Otomatis (Tidak ada check-in/pengajuan)',
        ]);

        $this->actingAs($this->siswaUser)->post(route('siswa.ketidakhadiran.store'), [
            'tanggal' => '2026-12-03',
            'jenis' => 'izin',
            'alasan' => 'Urusan keluarga mendadak',
        ])->assertRedirect(route('siswa.ketidakhadiran.index'));

        $pengajuan = PengajuanKetidakhadiran::firstOrFail();
        $this->actingAs($this->dudiUser)->post(route('dudi.ketidakhadiran.process', $pengajuan->id), [
            'status' => 'disetujui',
        ])->assertRedirect(route('dudi.ketidakhadiran.index'));

        $alphaRow->refresh();
        $this->assertSame('izin', $alphaRow->status);
        $this->assertSame(ValidasiStatus::DISETUJUI->value, $alphaRow->status_validasi);

        // Case 2: Defense-in-depth — even if a stale 'alpha' row exists on 2026-12-04 alongside an approved PengajuanKetidakhadiran
        Absensi::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-04',
            'status' => 'alpha',
            'status_validasi' => ValidasiStatus::DISETUJUI->value,
        ]);
        PengajuanKetidakhadiran::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-04',
            'jenis' => 'sakit',
            'alasan' => 'Izin sakit susulan',
            'status' => 'disetujui',
        ]);

        $service = app(AbsensiServiceInterface::class);
        $rekap = $service->calculateAttendance($this->penempatan->id, '2026-12-03', '2026-12-04');
        $this->assertCount(1, $rekap['izin']);
        $this->assertCount(1, $rekap['sakit']);
        $this->assertSame([], $rekap['bolos']);
        $this->assertSame(0, $rekap['summary']['alfa']);

        $laporan = $service->getLaporanAbsensiData([
            'siswa_id' => $this->siswa->id,
            'tanggal_mulai' => '2026-12-03',
            'tanggal_akhir' => '2026-12-04',
        ]);
        $statuses = $laporan['records']->pluck('status')->sort()->values()->all();
        $this->assertSame(['izin', 'sakit'], $statuses);
    }

    public function test_siswa_can_cancel_pending_resubmit_rejected_and_duplicate_cleans_orphan_file(): void
    {
        Storage::fake('public');
        Carbon::setTestNow('2026-12-03 08:00:00');

        // 1. Submit & cancel pending
        $file1 = UploadedFile::fake()->image('bukti1.jpg');
        $this->actingAs($this->siswaUser)->post(route('siswa.ketidakhadiran.store'), [
            'tanggal' => '2026-12-03',
            'jenis' => 'izin',
            'alasan' => 'Awalnya salah pilih tanggal',
            'lampiran' => $file1,
        ])->assertRedirect(route('siswa.ketidakhadiran.index'));

        $first = PengajuanKetidakhadiran::firstOrFail();
        $firstPath = (string) $first->lampiran;
        Storage::disk('public')->assertExists($firstPath);

        $this->actingAs($this->siswaUser)
            ->delete(route('siswa.ketidakhadiran.destroy', $first->id))
            ->assertRedirect(route('siswa.ketidakhadiran.index'))
            ->assertSessionHas('success');

        Storage::disk('public')->assertMissing($firstPath);
        $this->assertDatabaseCount('pengajuan_ketidakhadiran', 0);

        // 2. Re-submit -> duplicate must fail & clean uploaded duplicate file
        $file2 = UploadedFile::fake()->image('bukti2.jpg');
        $this->actingAs($this->siswaUser)->post(route('siswa.ketidakhadiran.store'), [
            'tanggal' => '2026-12-03',
            'jenis' => 'sakit',
            'alasan' => 'Batuk dan demam',
            'lampiran' => $file2,
        ])->assertRedirect(route('siswa.ketidakhadiran.index'));

        $second = PengajuanKetidakhadiran::firstOrFail();
        $secondPath = (string) $second->lampiran;

        $dupFile = UploadedFile::fake()->image('dup.jpg');
        $this->actingAs($this->siswaUser)->post(route('siswa.ketidakhadiran.store'), [
            'tanggal' => '2026-12-03',
            'jenis' => 'izin',
            'alasan' => 'Duplikat yang harus ditolak',
            'lampiran' => $dupFile,
        ])->assertSessionHas('error');

        $this->assertCount(1, Storage::disk('public')->allFiles('pengajuan_ketidakhadiran'));
        Storage::disk('public')->assertExists($secondPath);

        // 3. DUDI rejects -> Siswa can re-submit on same date & old attachment replaced cleanly
        $this->actingAs($this->dudiUser)->post(route('dudi.ketidakhadiran.process', $second->id), [
            'status' => 'ditolak',
            'catatan' => 'Foto surat dokter buram',
        ])->assertRedirect(route('dudi.ketidakhadiran.index'));

        $file3 = UploadedFile::fake()->image('bukti_jelas.png');
        $this->actingAs($this->siswaUser)->post(route('siswa.ketidakhadiran.store'), [
            'tanggal' => '2026-12-03',
            'jenis' => 'sakit',
            'alasan' => 'Lampiran surat dokter diperjelas',
            'lampiran' => $file3,
        ])->assertRedirect(route('siswa.ketidakhadiran.index'))->assertSessionHas('success');

        $second->refresh();
        $this->assertSame('menunggu', $second->status);
        $this->assertNull($second->catatan_validasi);
        $this->assertNotSame($secondPath, $second->lampiran);
        Storage::disk('public')->assertMissing($secondPath);
        Storage::disk('public')->assertExists((string) $second->lampiran);
    }

    public function test_date_bounds_checkin_conflict_authorization_and_safe_filter_queries(): void
    {
        Storage::fake('public');
        Carbon::setTestNow('2026-12-04 09:00:00');

        // Outside PKL range
        $this->actingAs($this->siswaUser)->post(route('siswa.ketidakhadiran.store'), [
            'tanggal' => '2026-11-30',
            'jenis' => 'izin',
            'alasan' => 'Di luar masa PKL',
        ])->assertSessionHas('error');

        // Existing check-in on 2026-12-04 blocks ketidakhadiran submission
        Absensi::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-04',
            'jam_masuk' => '07:55:00',
            'status' => 'hadir',
            'status_validasi' => ValidasiStatus::MENUNGGU_VALIDASI->value,
        ]);

        $this->actingAs($this->siswaUser)->post(route('siswa.ketidakhadiran.store'), [
            'tanggal' => '2026-12-04',
            'jenis' => 'izin',
            'alasan' => 'Sudah check in tapi mau izin',
        ])->assertSessionHas('error');

        // Another student cannot cancel first student's pengajuan
        $otherUser = User::factory()->create(['email_verified_at' => now()]);
        $otherUser->assignRole(UserRole::SISWA->value);
        Siswa::factory()->create(['user_id' => $otherUser->id]);

        $pending = PengajuanKetidakhadiran::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-07',
            'jenis' => 'izin',
            'alasan' => 'Urusan keluarga',
            'status' => 'menunggu',
        ]);

        $this->actingAs($otherUser)
            ->delete(route('siswa.ketidakhadiran.destroy', $pending->id))
            ->assertForbidden();

        // Invalid sort/status query parameters must stay HTTP 200 (safe whitelist)
        $this->actingAs($this->siswaUser)
            ->get(route('siswa.ketidakhadiran.index', ['sort' => 'non_existent_col', 'status' => 'invalid']))
            ->assertOk();
    }
}
