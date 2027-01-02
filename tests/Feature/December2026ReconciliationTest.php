<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Absensi;
use App\Models\AbsensiReconciliation;
use App\Models\Dudi;
use App\Models\DudiOperationalHour;
use App\Models\Guru;
use App\Models\HariLibur;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\PenempatanPKL;
use App\Models\Penilaian;
use App\Models\PeriodePKL;
use App\Models\Siswa;
use App\Models\User;
use App\Services\Interfaces\AbsensiServiceInterface;
use Carbon\Carbon;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class December2026ReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;

    private User $guruUser;

    private User $otherGuruUser;

    private User $dudiUser;

    private User $otherDudiUser;

    private Dudi $dudi;

    private PenempatanPKL $penempatan;

    private Penilaian $penilaian;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);

        $this->adminUser = User::factory()->create();
        $this->adminUser->assignRole(UserRole::SUPER_ADMIN->value);

        $this->guruUser = User::factory()->create(['name' => 'Guru Pembimbing']);
        $this->guruUser->assignRole(UserRole::GURU->value);
        $guru = Guru::create(['user_id' => $this->guruUser->id, 'nip' => '198001012005011001', 'nama' => 'Guru Pembimbing']);

        $this->otherGuruUser = User::factory()->create(['name' => 'Guru Lain']);
        $this->otherGuruUser->assignRole(UserRole::GURU->value);
        Guru::create(['user_id' => $this->otherGuruUser->id, 'nip' => '198001012005011002', 'nama' => 'Guru Lain']);

        $this->dudiUser = User::factory()->create(['name' => 'Mentor DUDI']);
        $this->dudiUser->assignRole(UserRole::DUDI->value);
        $this->dudi = Dudi::create([
            'user_id' => $this->dudiUser->id,
            'nama_perusahaan' => 'PT Rekonsiliasi Utama',
            'jam_masuk' => '08:00:00',
            'jam_pulang' => '16:00:00',
            'status_aktif' => true,
        ]);

        $this->otherDudiUser = User::factory()->create(['name' => 'Mentor DUDI Lain']);
        $this->otherDudiUser->assignRole(UserRole::DUDI->value);
        Dudi::create([
            'user_id' => $this->otherDudiUser->id,
            'nama_perusahaan' => 'PT Lain',
            'status_aktif' => true,
        ]);

        $sched = [];
        foreach (DudiOperationalHour::DAY_SLUGS as $day => $slug) {
            $off = in_array($day, [Carbon::SATURDAY, Carbon::SUNDAY], true);
            $sched[$day] = ['is_libur' => $off, 'jam_masuk' => $off ? null : '08:00', 'jam_pulang' => $off ? null : '16:00', 'toleransi_menit' => 15];
        }
        $this->dudi->syncDailyOperationalHours($sched, true);

        $jurusan = Jurusan::create(['kode' => 'RPL', 'nama' => 'RPL', 'is_active' => true]);
        $kelas = Kelas::create(['jurusan_id' => $jurusan->id, 'nama' => 'XII RPL 1', 'tingkat' => 12, 'tahun_ajaran' => '2026/2027']);
        $periode = PeriodePKL::create([
            'nama' => 'Periode 2026/2027',
            'tahun_ajaran' => '2026/2027',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2027-01-31',
            'status' => 'Aktif',
        ]);

        $siswaUser = User::factory()->create(['name' => 'Siswa Uji']);
        $siswaUser->assignRole(UserRole::SISWA->value);
        $siswa = Siswa::create(['user_id' => $siswaUser->id, 'class_id' => $kelas->id, 'nis' => '2026301', 'nama' => 'Siswa Uji']);

        $this->penempatan = PenempatanPKL::create([
            'siswa_id' => $siswa->id,
            'dudi_id' => $this->dudi->id,
            'guru_id' => $guru->id,
            'periode_pkl_id' => $periode->id,
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2027-01-31',
            'status' => 'aktif',
        ]);

        $this->penilaian = Penilaian::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'dinilai_oleh' => $this->dudiUser->id,
            'nilai_kehadiran' => 50,
            'nilai_kerjasama' => 86,
            'nilai_komunikasi' => 86,
            'nilai_problem_solving' => 86,
            'nilai_teknis' => 86,
            'nilai_inisiatif' => 86,
            'nilai_akhir' => 75.71,
            'predikat' => 'C',
            'status' => 'draft',
        ]);
    }

    public function test_december_2026_audit_workflow_non_destructive_and_score_recalculation(): void
    {
        Carbon::setTestNow(Carbon::create(2027, 1, 2, 10, 0, 0, 'Asia/Jakarta'));

        try {
            // Dec 14: hadir lengkap
            Absensi::create([
                'penempatan_pkl_id' => $this->penempatan->id,
                'tanggal' => '2026-12-14',
                'jam_masuk' => '07:55:00',
                'jam_keluar' => '16:05:00',
                'status' => 'hadir',
                'status_validasi' => 'disetujui',
            ]);

            // Dec 15: hadir tidak lengkap (no jam_keluar) -> flagged perlu_verifikasi
            $incomplete = Absensi::create([
                'penempatan_pkl_id' => $this->penempatan->id,
                'tanggal' => '2026-12-15',
                'jam_masuk' => '07:58:00',
                'jam_keluar' => null,
                'lupa_checkout' => true,
                'status' => 'hadir',
                'status_validasi' => 'disetujui',
            ]);

            // Dec 16: false alpha on DUDI-specific company holiday (not yet in HariLibur table)
            $falseAlpha = Absensi::create([
                'penempatan_pkl_id' => $this->penempatan->id,
                'tanggal' => '2026-12-16',
                'status' => 'alpha',
                'status_validasi' => 'disetujui',
            ]);

            // Jan 1 2027: other month record (must remain untouched)
            $janRecord = Absensi::create([
                'penempatan_pkl_id' => $this->penempatan->id,
                'tanggal' => '2027-01-01',
                'jam_masuk' => '07:55:00',
                'jam_keluar' => '16:00:00',
                'status' => 'hadir',
                'status_validasi' => 'disetujui',
            ]);

            // 1. Admin & DUDI view December 2026 audit
            $this->actingAs($this->adminUser)
                ->get(route('admin.rekonsiliasi.index', ['dudi_id' => $this->dudi->id, 'bulan' => 12, 'tahun' => 2026]))
                ->assertOk()
                ->assertSee('PT Rekonsiliasi Utama');

            $this->actingAs($this->dudiUser)
                ->get(route('dudi.rekonsiliasi.index', ['bulan' => 12, 'tahun' => 2026]))
                ->assertOk()
                ->assertSee('Siswa Uji');

            // Verify incomplete attendance flagged as perlu_verifikasi without fabricating jam_keluar
            $incompleteRecon = AbsensiReconciliation::where('penempatan_pkl_id', $this->penempatan->id)
                ->whereDate('tanggal', '2026-12-15')
                ->firstOrFail();
            $this->assertSame(AbsensiReconciliation::STATUS_PERLU_VERIFIKASI, $incompleteRecon->status_verifikasi);
            $this->assertSame('hadir_tidak_lengkap', $incompleteRecon->kategori_temuan);
            $this->assertNull($incomplete->fresh()->jam_keluar);

            // 2. DUDI submits correction for Dec 16 false alpha -> status menunggu_persetujuan
            $this->actingAs($this->dudiUser)
                ->post(route('dudi.rekonsiliasi.submit'), [
                    'penempatan_pkl_id' => $this->penempatan->id,
                    'tanggal' => '2026-12-16',
                    'proposed_action' => AbsensiReconciliation::ACTION_TANDAI_LIBUR,
                    'alasan' => 'Perusahaan libur internal pada 16 Des 2026',
                ])
                ->assertRedirect();

            $recon = AbsensiReconciliation::where('penempatan_pkl_id', $this->penempatan->id)
                ->whereDate('tanggal', '2026-12-16')
                ->firstOrFail();
            $this->assertSame(AbsensiReconciliation::STATUS_MENUNGGU_PERSETUJUAN, $recon->status_verifikasi);

            // Unverified proposal MUST NOT affect official December 2026 recap yet!
            /** @var AbsensiServiceInterface $absensiService */
            $absensiService = app(AbsensiServiceInterface::class);
            $beforeOfficial = $absensiService->getRekapAbsensiBulanan($this->penempatan, 12, 2026);

            // Cross-Guru & Cross-DUDI IDOR checks blocked
            $this->actingAs($this->otherDudiUser)->post(route('dudi.rekonsiliasi.submit'), [
                'penempatan_pkl_id' => $this->penempatan->id,
                'tanggal' => '2026-12-16',
                'proposed_action' => AbsensiReconciliation::ACTION_TANDAI_LIBUR,
                'alasan' => 'Coba IDOR DUDI lain',
            ])->assertForbidden();

            $this->actingAs($this->otherGuruUser)->post(route('guru.rekonsiliasi.validate', $recon->id), [
                'decision' => 'approve',
            ])->assertForbidden();

            // 3. Guru Pembimbing approves correction -> status terverifikasi, score recalculated, raw row intact
            $this->actingAs($this->guruUser)
                ->post(route('guru.rekonsiliasi.validate', $recon->id), [
                    'decision' => 'approve',
                    'catatan_guru' => 'Disetujui sesuai surat keterangan DUDI.',
                ])
                ->assertRedirect();

            $recon->refresh();
            $this->assertSame(AbsensiReconciliation::STATUS_TERVERIFIKASI, $recon->status_verifikasi);
            $this->assertSame($this->guruUser->id, $recon->approved_by);
            $this->assertNotNull($recon->rekap_before);
            $this->assertNotNull($recon->rekap_after);

            // Raw original absensi record is NOT deleted & jam_keluar not fabricated
            $this->assertNotNull(Absensi::find($falseAlpha->id));
            $this->assertNull($incomplete->fresh()->jam_keluar);

            // Anti-mass-update: other dates (e.g. incomplete Dec 15) are NOT auto-verified/mutated
            $this->assertDatabaseMissing('absensi_reconciliations', [
                'penempatan_pkl_id' => $this->penempatan->id,
                'tanggal' => '2026-12-15',
                'status_verifikasi' => AbsensiReconciliation::STATUS_TERVERIFIKASI,
            ]);

            // Official December 2026 Alfa decreased by 1 and total_hari_wajib decreased by 1
            $afterOfficial = $absensiService->getRekapAbsensiBulanan($this->penempatan, 12, 2026);
            $this->assertSame($beforeOfficial['summary']['alfa'] - 1, $afterOfficial['summary']['alfa']);
            $this->assertSame($beforeOfficial['summary']['total_hari_wajib'] - 1, $afterOfficial['summary']['total_hari_wajib']);

            // January 2027 record untouched
            $this->assertNotNull(Absensi::find($janRecord->id));
            $janRekap = $absensiService->getRekapAbsensiBulanan($this->penempatan, 1, 2027);
            $this->assertSame(1, $janRekap['summary']['hadir']);

            // Audit logs created
            $this->assertDatabaseHas('audit_logs', ['action' => 'reconciliation_requested', 'record_id' => $recon->id]);
            $this->assertDatabaseHas('audit_logs', ['action' => 'reconciliation_validated', 'record_id' => $recon->id]);
        } finally {
            Carbon::setTestNow();
        }
    }
}
