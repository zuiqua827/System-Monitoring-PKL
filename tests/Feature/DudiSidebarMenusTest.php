<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AbsensiStatus;
use App\Enums\AktivitasStatus;
use App\Enums\StatusValidasi;
use App\Enums\UserRole;
use App\Models\Absensi;
use App\Models\Aktivitas;
use App\Models\Dudi;
use App\Models\DudiShift;
use App\Models\Guru;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\PenempatanPKL;
use App\Models\PengajuanKetidakhadiran;
use App\Models\Penilaian;
use App\Models\PeriodePKL;
use App\Models\Siswa;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DudiSidebarMenusTest extends TestCase
{
    use RefreshDatabase;

    private User $dudiUser;
    private User $mentorUser;
    private User $otherDudiUser;
    private User $noProfileDudiUser;
    private Dudi $dudi;
    private Dudi $otherDudi;
    private Guru $guru;
    private Jurusan $jurusan;
    private Kelas $kelas;
    private PeriodePKL $periodeAktif;
    private PeriodePKL $periodeArsip;
    private Siswa $siswaAktif;
    private Siswa $siswaBelumDinilai;
    private Siswa $siswaBatal;
    private Siswa $siswaOtherDudi;
    private PenempatanPKL $penempatanAktif;
    private PenempatanPKL $penempatanBelumDinilai;
    private PenempatanPKL $penempatanBatal;
    private PenempatanPKL $penempatanOtherDudi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);

        $this->dudiUser = User::factory()->create([
            'name' => 'HRD PT Maju Jaya',
            'email' => 'dudi.maju@example.com',
            'email_verified_at' => now(),
        ]);
        $this->dudiUser->assignRole(UserRole::DUDI->value);

        $this->dudi = Dudi::create([
            'user_id' => $this->dudiUser->id,
            'nama_perusahaan' => 'PT Maju Jaya',
            'penanggung_jawab' => 'Siti Aminah',
            'bidang_usaha' => 'Teknologi Informasi',
            'alamat' => 'Jl. Sudirman No. 10',
            'no_telepon' => '021555111',
            'email_perusahaan' => 'hrd@majujaya.test',
            'latitude' => -6.2000000,
            'longitude' => 106.8166660,
            'radius' => 100,
            'jam_masuk' => '08:00:00',
            'batas_terlambat' => '08:15:00',
            'batas_sangat_terlambat' => '09:00:00',
            'jam_pulang' => '17:00:00',
            'toleransi_keterlambatan' => 15,
            'hari_operasional' => ['senin', 'selasa', 'rabu', 'kamis', 'jumat'],
            'status_aktif' => true,
        ]);

        // Mentor linked via dudi_users pivot (not Dudi::user_id owner)
        $this->mentorUser = User::factory()->create([
            'name' => 'Mentor Lapangan',
            'email' => 'mentor.maju@example.com',
            'email_verified_at' => now(),
        ]);
        $this->mentorUser->assignRole(UserRole::DUDI->value);
        $this->dudi->pembimbingUsers()->attach($this->mentorUser->id, ['jabatan' => 'Supervisor IT']);

        $this->otherDudiUser = User::factory()->create([
            'name' => 'HRD PT Sebelah',
            'email' => 'dudi.sebelah@example.com',
            'email_verified_at' => now(),
        ]);
        $this->otherDudiUser->assignRole(UserRole::DUDI->value);
        $this->otherDudi = Dudi::create([
            'user_id' => $this->otherDudiUser->id,
            'nama_perusahaan' => 'PT Sebelah',
            'penanggung_jawab' => 'Budi Sebelah',
            'jam_masuk' => '08:00:00',
            'jam_pulang' => '17:00:00',
            'toleransi_keterlambatan' => 15,
            'status_aktif' => true,
        ]);

        $this->noProfileDudiUser = User::factory()->create([
            'name' => 'Unlinked DUDI User',
            'email_verified_at' => now(),
        ]);
        $this->noProfileDudiUser->assignRole(UserRole::DUDI->value);

        $guruUser = User::factory()->create([
            'name' => 'Pak Ahmad Pembimbing',
            'email_verified_at' => now(),
        ]);
        $guruUser->assignRole(UserRole::GURU->value);
        $this->guru = Guru::create([
            'user_id' => $guruUser->id,
            'nip' => '198001012010011001',
            'nama' => 'Pak Ahmad, S.Pd.',
            'no_hp' => '081298765432',
        ]);

        $this->jurusan = Jurusan::create([
            'kode' => 'TJKT',
            'nama' => 'Teknik Jaringan Komputer dan Telekomunikasi',
        ]);

        $this->kelas = Kelas::create([
            'jurusan_id' => $this->jurusan->id,
            'nama' => 'XII TJKT 1',
            'tingkat' => 12,
            'tahun_ajaran' => '2026/2027',
        ]);

        $this->periodeAktif = PeriodePKL::create([
            'nama' => 'PKL Semester Gasal 2026',
            'tahun_ajaran' => '2026/2027',
            'tanggal_mulai' => '2026-10-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'Aktif',
        ]);

        $this->periodeArsip = PeriodePKL::create([
            'nama' => 'PKL Arsip 2025',
            'tahun_ajaran' => '2025/2026',
            'tanggal_mulai' => '2025-07-01',
            'tanggal_selesai' => '2025-09-30',
            'status' => 'Selesai',
        ]);

        $this->siswaAktif = $this->createSiswa('Andi Pratama', '2026001', '08111111111');
        $this->siswaBelumDinilai = $this->createSiswa('Citra Lestari', '2026002', '08222222222');
        $this->siswaBatal = $this->createSiswa('Bima Dibatalkan', '2026003', '08333333333');
        $this->siswaOtherDudi = $this->createSiswa('Deni Perusahaan Lain', '2026004', '08444444444');

        $this->penempatanAktif = PenempatanPKL::create([
            'periode_pkl_id' => $this->periodeAktif->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $this->siswaAktif->id,
            'tanggal_mulai' => '2026-10-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
            'mode_kerja' => 'WFO',
            'validasi_lokasi' => true,
        ]);

        $this->penempatanBelumDinilai = PenempatanPKL::create([
            'periode_pkl_id' => $this->periodeArsip->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $this->siswaBelumDinilai->id,
            'tanggal_mulai' => '2025-07-01',
            'tanggal_selesai' => '2025-09-30',
            'status' => 'selesai',
            'mode_kerja' => 'WFO',
            'validasi_lokasi' => true,
        ]);

        $this->penempatanBatal = PenempatanPKL::create([
            'periode_pkl_id' => $this->periodeAktif->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $this->siswaBatal->id,
            'tanggal_mulai' => '2026-10-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'dibatalkan',
            'mode_kerja' => 'WFO',
            'validasi_lokasi' => true,
        ]);

        $this->penempatanOtherDudi = PenempatanPKL::create([
            'periode_pkl_id' => $this->periodeAktif->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->otherDudi->id,
            'siswa_id' => $this->siswaOtherDudi->id,
            'tanggal_mulai' => '2026-10-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
            'mode_kerja' => 'WFO',
            'validasi_lokasi' => true,
        ]);
    }

    private function createSiswa(string $nama, string $nis, string $noTelepon): Siswa
    {
        $user = User::factory()->create([
            'name' => $nama,
            'email_verified_at' => now(),
        ]);
        $user->assignRole(UserRole::SISWA->value);

        return Siswa::create([
            'user_id' => $user->id,
            'class_id' => $this->kelas->id,
            'nis' => $nis,
            'nisn' => '00' . $nis,
            'nama' => $nama,
            'jenis_kelamin' => 'L',
            'no_telepon' => $noTelepon,
        ]);
    }

    public function test_dashboard_works_for_owner_and_mentor_excludes_canceled_and_links_student_detail(): void
    {
        Carbon::setTestNow('2026-12-08 09:30:00');

        try {
            Absensi::create([
                'penempatan_pkl_id' => $this->penempatanAktif->id,
                'tanggal' => '2026-12-08',
                'jam_masuk' => '07:55:00',
                'status' => AbsensiStatus::HADIR->value,
                'status_validasi' => StatusValidasi::MENUNGGU_VALIDASI->value,
            ]);

            // Canceled placement attendance must NOT appear in recent activity
            Absensi::create([
                'penempatan_pkl_id' => $this->penempatanBatal->id,
                'tanggal' => '2026-12-08',
                'jam_masuk' => '07:50:00',
                'status' => AbsensiStatus::HADIR->value,
                'status_validasi' => StatusValidasi::MENUNGGU_VALIDASI->value,
            ]);

            $respOwner = $this->actingAs($this->dudiUser)->get(route('dudi.dashboard'));
            $respOwner->assertOk()
                ->assertSee($this->siswaAktif->nama)
                ->assertSee(route('dudi.siswa.show', $this->penempatanAktif->id))
                ->assertDontSee($this->siswaBatal->nama . ' Check In')
                ->assertDontSee('sm:grid-cols-1 sm:grid-cols-2');

            // Mentor linked via dudi_users must access dashboard cleanly
            $this->actingAs($this->mentorUser)->get(route('dudi.dashboard'))->assertOk();

            // DUDI user without profile is rejected with 403
            $this->actingAs($this->noProfileDudiUser)->get(route('dudi.dashboard'))->assertForbidden();
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_data_siswa_pkl_displays_phone_numbers_excludes_canceled_by_default_and_guards_shift(): void
    {
        $indexResp = $this->actingAs($this->mentorUser)->get(route('dudi.siswa.index'));
        $indexResp->assertOk()
            ->assertSee($this->siswaAktif->nama)
            ->assertSee($this->siswaBelumDinilai->nama)
            ->assertDontSee($this->siswaBatal->nama)
            ->assertDontSee($this->siswaOtherDudi->nama);

        // Explicit filter for dibatalkan still works
        $this->actingAs($this->dudiUser)
            ->get(route('dudi.siswa.index', ['status' => 'dibatalkan']))
            ->assertOk()
            ->assertSee($this->siswaBatal->nama);

        // Detail page displays correct student phone & guru phone (not '-')
        $showResp = $this->actingAs($this->mentorUser)->get(route('dudi.siswa.show', $this->penempatanAktif->id));
        $showResp->assertOk()
            ->assertSee($this->siswaAktif->no_telepon)
            ->assertSee($this->guru->no_hp);

        $shift = DudiShift::create([
            'dudi_id' => $this->dudi->id,
            'nama_shift' => 'Shift Pagi',
            'jam_masuk' => '07:30:00',
            'jam_pulang' => '15:30:00',
            'toleransi_menit' => 15,
            'is_overnight' => false,
            'is_active' => true,
        ]);

        // Shift update rejected for canceled placement
        $this->actingAs($this->dudiUser)
            ->put(route('dudi.siswa.shift.update', $this->penempatanBatal->id), ['shift_id' => $shift->id])
            ->assertForbidden();

        // Cross-DUDI student forbidden
        $this->actingAs($this->dudiUser)
            ->get(route('dudi.siswa.show', $this->penempatanOtherDudi->id))
            ->assertForbidden();
    }

    public function test_absensi_menu_filters_archived_periode_and_blocks_canceled_or_other_dudi(): void
    {
        $absensiArsip = Absensi::create([
            'penempatan_pkl_id' => $this->penempatanBelumDinilai->id,
            'tanggal' => '2025-08-10',
            'jam_masuk' => '08:25:00',
            'status' => AbsensiStatus::TERLAMBAT->value,
            'status_validasi' => StatusValidasi::MENUNGGU_VALIDASI->value,
        ]);

        $absensiBatal = Absensi::create([
            'penempatan_pkl_id' => $this->penempatanBatal->id,
            'tanggal' => '2026-10-10',
            'jam_masuk' => '07:55:00',
            'status' => AbsensiStatus::HADIR->value,
            'status_validasi' => StatusValidasi::MENUNGGU_VALIDASI->value,
        ]);

        $resp = $this->actingAs($this->mentorUser)->get(route('dudi.absensi.index', [
            'status' => 'terlambat',
            'periode_id' => $this->periodeArsip->id,
        ]));
        $resp->assertOk()
            ->assertSee($this->periodeArsip->nama)
            ->assertSee($this->siswaBelumDinilai->nama)
            ->assertDontSee($this->siswaBatal->nama);

        // Canceled placement attendance must be forbidden on show & verify
        $this->actingAs($this->dudiUser)->get(route('dudi.absensi.show', $absensiBatal->id))->assertForbidden();
        $this->actingAs($this->dudiUser)->post(route('dudi.absensi.verify', $absensiBatal->id), [
            'status_validasi' => 'disetujui',
        ])->assertForbidden();

        // Validasi succeeded
        $this->actingAs($this->mentorUser)
            ->post(route('dudi.absensi.verify', $absensiArsip->id), [
                'status_validasi' => 'disetujui',
                'catatan_validasi' => 'Terverifikasi mentor',
            ])
            ->assertRedirect(route('dudi.absensi.show', $absensiArsip->id));
    }

    public function test_ketidakhadiran_menu_supports_search_excludes_canceled_and_fixes_typo(): void
    {
        $pengajuanAktif = PengajuanKetidakhadiran::create([
            'penempatan_pkl_id' => $this->penempatanAktif->id,
            'tanggal' => '2026-11-12',
            'jenis' => 'izin',
            'alasan' => 'Urusan keluarga mendesak',
            'status' => 'menunggu',
        ]);

        $pengajuanBatal = PengajuanKetidakhadiran::create([
            'penempatan_pkl_id' => $this->penempatanBatal->id,
            'tanggal' => '2026-11-12',
            'jenis' => 'sakit',
            'alasan' => 'Demam',
            'status' => 'menunggu',
        ]);

        $indexResp = $this->actingAs($this->mentorUser)->get(route('dudi.ketidakhadiran.index', [
            'search' => $this->siswaAktif->nama,
        ]));
        $indexResp->assertOk()
            ->assertSee($this->siswaAktif->nama)
            ->assertDontSee($this->siswaBatal->nama);

        // Approve and verify typo fixed ("Divalidasi", not "Divallidasi")
        $this->actingAs($this->mentorUser)
            ->post(route('dudi.ketidakhadiran.process', $pengajuanAktif->id), [
                'status' => 'disetujui',
                'catatan' => 'Disetujui mentor',
            ])
            ->assertRedirect(route('dudi.ketidakhadiran.index'));

        $showResp = $this->actingAs($this->dudiUser)->get(route('dudi.ketidakhadiran.show', $pengajuanAktif->id));
        $showResp->assertOk()
            ->assertSee('Divalidasi')
            ->assertDontSee('Divallidasi');

        // Canceled placement forbidden
        $this->actingAs($this->dudiUser)->get(route('dudi.ketidakhadiran.show', $pengajuanBatal->id))->assertForbidden();
        $this->actingAs($this->dudiUser)->post(route('dudi.ketidakhadiran.process', $pengajuanBatal->id), [
            'status' => 'disetujui',
        ])->assertForbidden();
    }

    public function test_aktivitas_menu_handles_null_times_bulk_verify_and_validator_attribution(): void
    {
        $aktivitasNullJam = Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatanBelumDinilai->id,
            'tanggal' => '2025-08-11',
            'jam_mulai' => null,
            'jam_selesai' => null,
            'judul' => 'Setup Jaringan Lab',
            'deskripsi' => 'Merakit kabel UTP dan pengujian koneksi',
            'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
        ]);

        $aktivitasAktif = Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatanAktif->id,
            'tanggal' => '2026-11-15',
            'jam_mulai' => '08:30:00',
            'jam_selesai' => '15:30:00',
            'judul' => 'Konfigurasi Mikrotik',
            'deskripsi' => 'Routing dasar dan firewall',
            'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
        ]);

        $aktivitasBatal = Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatanBatal->id,
            'tanggal' => '2026-11-15',
            'judul' => 'Aktivitas Batal',
            'deskripsi' => 'Tidak boleh tampil',
            'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
        ]);

        $indexResp = $this->actingAs($this->mentorUser)->get(route('dudi.aktivitas.index', [
            'periode_id' => $this->periodeArsip->id,
        ]));
        $indexResp->assertOk()
            ->assertSee('Setup Jaringan Lab')
            ->assertSee('Menunggu Validasi')
            ->assertDontSee('Aktivitas Batal');

        // Show with null jam_mulai/jam_selesai must render safely without crashing
        $this->actingAs($this->mentorUser)->get(route('dudi.aktivitas.show', $aktivitasNullJam->id))
            ->assertOk()
            ->assertSee('Setup Jaringan Lab');

        // Single validation by mentor sets approvedBy and renders validator on show page
        $this->actingAs($this->mentorUser)
            ->put(route('dudi.aktivitas.update', $aktivitasNullJam->id), [
                'status' => 'disetujui',
                'catatan_reviewer' => 'Bagus, teruskan.',
            ])
            ->assertRedirect(route('dudi.aktivitas.show', $aktivitasNullJam->id));

        $this->actingAs($this->dudiUser)
            ->get(route('dudi.aktivitas.show', $aktivitasNullJam->id))
            ->assertOk()
            ->assertSee('Divalidasi oleh: ' . $this->mentorUser->name);

        // Bulk verify own active student works, but including canceled/other DUDI aborts 403
        $this->actingAs($this->dudiUser)
            ->post(route('dudi.aktivitas.bulk-verify'), [
                'ids' => [$aktivitasAktif->id, $aktivitasBatal->id],
                'status' => 'disetujui',
            ])
            ->assertForbidden();

        $this->actingAs($this->dudiUser)
            ->post(route('dudi.aktivitas.bulk-verify'), [
                'ids' => [$aktivitasAktif->id],
                'status' => 'disetujui',
                'catatan_reviewer' => 'Massal disetujui',
            ])
            ->assertRedirect(route('dudi.aktivitas.index'));

        $this->assertSame('disetujui', $aktivitasAktif->fresh()->status);
    }

    public function test_penilaian_flow_supports_a_plus_mentor_create_idor_guard_and_zero_scores(): void
    {
        // Create page for mentor loads ungraded non-canceled placements cleanly
        $createResp = $this->actingAs($this->mentorUser)->get(route('dudi.penilaian.create'));
        $createResp->assertOk()
            ->assertSee($this->siswaAktif->nama)
            ->assertSee('NIS: ' . $this->siswaAktif->nis)
            ->assertDontSee($this->siswaBatal->nama)
            ->assertDontSee($this->siswaOtherDudi->nama);

        // AJAX attendance score works for mentor & rejects other DUDI / canceled placement
        $this->actingAs($this->mentorUser)
            ->getJson(route('penilaian.ajax.attendance', $this->penempatanAktif->id))
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->actingAs($this->mentorUser)
            ->getJson(route('penilaian.ajax.attendance', $this->penempatanOtherDudi->id))
            ->assertForbidden();

        $this->actingAs($this->mentorUser)
            ->getJson(route('penilaian.ajax.attendance', $this->penempatanBatal->id))
            ->assertForbidden();

        // Store IDOR guard: DUDI cannot store penilaian for another DUDI or canceled placement
        $this->actingAs($this->dudiUser)
            ->post(route('dudi.penilaian.store'), [
                'penempatan_pkl_id' => $this->penempatanOtherDudi->id,
                'nilai_kerjasama' => 90,
                'nilai_komunikasi' => 90,
                'nilai_problem_solving' => 90,
                'nilai_teknis' => 90,
                'nilai_inisiatif' => 90,
            ])
            ->assertForbidden();

        $this->actingAs($this->dudiUser)
            ->post(route('dudi.penilaian.store'), [
                'penempatan_pkl_id' => $this->penempatanBatal->id,
                'nilai_kerjasama' => 90,
                'nilai_komunikasi' => 90,
                'nilai_problem_solving' => 90,
                'nilai_teknis' => 90,
                'nilai_inisiatif' => 90,
            ])
            ->assertForbidden();

        // Store with 100s + 100% operational attendance => A+
        Carbon::setTestNow('2026-12-08 10:00:00');
        try {
            $this->penempatanAktif->update([
                'tanggal_mulai' => '2026-12-07',
                'tanggal_selesai' => '2026-12-31',
            ]);

            Absensi::create([
                'penempatan_pkl_id' => $this->penempatanAktif->id,
                'tanggal' => '2026-12-07',
                'jam_masuk' => '07:50:00',
                'status' => AbsensiStatus::HADIR->value,
                'status_validasi' => StatusValidasi::DISETUJUI->value,
            ]);

            Absensi::create([
                'penempatan_pkl_id' => $this->penempatanAktif->id,
                'tanggal' => '2026-12-08',
                'jam_masuk' => '07:52:00',
                'status' => AbsensiStatus::HADIR->value,
                'status_validasi' => StatusValidasi::DISETUJUI->value,
            ]);

            $this->actingAs($this->mentorUser)
                ->post(route('dudi.penilaian.store'), [
                    'penempatan_pkl_id' => $this->penempatanAktif->id,
                    'nilai_kerjasama' => 100,
                    'nilai_komunikasi' => 100,
                    'nilai_problem_solving' => 100,
                    'nilai_teknis' => 100,
                    'nilai_inisiatif' => 100,
                    'catatan' => 'Kinerja luar biasa',
                ])
                ->assertRedirect(route('dudi.penilaian.index'));
        } finally {
            Carbon::setTestNow();
        }

        $penilaian = Penilaian::where('penempatan_pkl_id', $this->penempatanAktif->id)->firstOrFail();
        $this->assertSame('A+', $penilaian->predikat);

        $this->actingAs($this->mentorUser)
            ->get(route('dudi.penilaian.index', ['periode_id' => $this->periodeAktif->id]))
            ->assertOk()
            ->assertSee('A+ (Sangat Memuaskan)');

        $this->actingAs($this->mentorUser)
            ->get(route('dudi.penilaian.show', $penilaian->id))
            ->assertOk()
            ->assertSee('A+');

        // Finalize locks further edits and blocks duplicate store overwrite
        $this->actingAs($this->mentorUser)
            ->post(route('dudi.penilaian.finalize', $penilaian->id))
            ->assertRedirect(route('dudi.penilaian.index'));

        $this->actingAs($this->mentorUser)
            ->get(route('dudi.penilaian.edit', $penilaian->id))
            ->assertForbidden();

        $this->actingAs($this->dudiUser)
            ->from(route('dudi.penilaian.create'))
            ->post(route('dudi.penilaian.store'), [
                'penempatan_pkl_id' => $this->penempatanAktif->id,
                'nilai_kerjasama' => 50,
                'nilai_komunikasi' => 50,
                'nilai_problem_solving' => 50,
                'nilai_teknis' => 50,
                'nilai_inisiatif' => 50,
            ])
            ->assertSessionHasErrors(['penempatan_pkl_id']);
    }

    public function test_laporan_pkl_all_subreports_and_exports_work_without_singkatan_or_status_mismatch(): void
    {
        Absensi::create([
            'penempatan_pkl_id' => $this->penempatanAktif->id,
            'tanggal' => '2026-10-06',
            'jam_masuk' => '07:55:00',
            'jam_keluar' => '17:05:00',
            'status' => AbsensiStatus::HADIR->value,
            'status_validasi' => StatusValidasi::DISETUJUI->value,
        ]);

        Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatanAktif->id,
            'tanggal' => '2026-10-06',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '16:00:00',
            'judul' => 'Maintenance Server',
            'deskripsi' => 'Monitoring syslog dan backup',
            'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
        ]);

        Penilaian::create([
            'penempatan_pkl_id' => $this->penempatanAktif->id,
            'dinilai_oleh' => $this->dudiUser->id,
            'nilai_kehadiran' => 0,
            'nilai_kerjasama' => 0,
            'nilai_komunikasi' => 0,
            'nilai_problem_solving' => 0,
            'nilai_teknis' => 0,
            'nilai_inisiatif' => 0,
            'nilai_akhir' => 0,
            'predikat' => 'D',
            'status' => 'draft',
            'tanggal_penilaian' => '2026-12-01',
        ]);

        // Hub page
        $this->actingAs($this->mentorUser)
            ->get(route('dudi.laporan.index'))
            ->assertOk()
            ->assertSee('Tampilkan Laporan');

        // 1. Laporan Siswa
        $this->actingAs($this->mentorUser)
            ->get(route('dudi.laporan.siswa'))
            ->assertOk()
            ->assertSee($this->siswaAktif->nama)
            ->assertSee($this->jurusan->kode)
            ->assertSee($this->periodeAktif->nama);

        $this->actingAs($this->mentorUser)->get(route('dudi.laporan.siswa.export.excel'))->assertOk();
        $this->actingAs($this->mentorUser)->get(route('dudi.laporan.siswa.export.pdf'))->assertOk();

        // 2. Laporan Absensi
        $this->actingAs($this->mentorUser)
            ->get(route('dudi.laporan.absensi'))
            ->assertOk()
            ->assertSee($this->jurusan->kode);

        $this->actingAs($this->mentorUser)->get(route('dudi.laporan.absensi.export.excel'))->assertOk();
        $this->actingAs($this->mentorUser)->get(route('dudi.laporan.absensi.export.pdf'))->assertOk();

        // 3. Laporan Aktivitas
        $this->actingAs($this->mentorUser)
            ->get(route('dudi.laporan.aktivitas', ['status' => 'menunggu_validasi']))
            ->assertOk()
            ->assertSee('Maintenance Server')
            ->assertSee('Menunggu Validasi')
            ->assertSee($this->jurusan->kode);

        $this->actingAs($this->mentorUser)->get(route('dudi.laporan.aktivitas.export.excel'))->assertOk();
        $this->actingAs($this->mentorUser)->get(route('dudi.laporan.aktivitas.export.pdf'))->assertOk();

        // 4. Laporan Penilaian (graded with 0.00 + ungraded placement "Belum Dinilai")
        $penResp = $this->actingAs($this->mentorUser)->get(route('dudi.laporan.penilaian'));
        $penResp->assertOk()
            ->assertSee($this->siswaAktif->nama)
            ->assertSee('0.00')
            ->assertSee($this->siswaBelumDinilai->nama)
            ->assertSee('Belum Dinilai')
            ->assertDontSee($this->siswaBatal->nama);

        // Filter belum_dinilai
        $this->actingAs($this->mentorUser)
            ->get(route('dudi.laporan.penilaian', ['status' => 'belum_dinilai']))
            ->assertOk()
            ->assertSee($this->siswaBelumDinilai->nama)
            ->assertDontSee($this->siswaAktif->nama);
    }

    public function test_operasional_and_account_settings_menus_and_sidebar_work_for_dudi(): void
    {
        $this->actingAs($this->mentorUser)
            ->get(route('dudi.operasional.edit'))
            ->assertOk()
            ->assertSee('Pengaturan Operasional')
            ->assertSee('Sistem Jadwal Shift')
            ->assertDontSee('@php');

        $this->actingAs($this->mentorUser)
            ->put(route('dudi.operasional.update'), [
                'jam_masuk' => '08:00',
                'batas_terlambat' => '08:15',
                'batas_sangat_terlambat' => '09:00',
                'jam_pulang' => '16:30',
                'hari_operasional' => ['senin', 'selasa', 'rabu', 'kamis', 'jumat'],
            ])
            ->assertRedirect(route('dudi.operasional.edit'))
            ->assertSessionHas('success');

        $this->actingAs($this->mentorUser)
            ->post(route('dudi.shifts.store'), [
                'nama_shift' => 'Shift Sore',
                'jam_masuk' => '15:00',
                'jam_pulang' => '23:00',
                'toleransi_menit' => 10,
                'is_overnight' => false,
            ])
            ->assertRedirect(route('dudi.operasional.edit'))
            ->assertSessionHas('success');

        $shiftSore = DudiShift::where('dudi_id', $this->dudi->id)->where('nama_shift', 'Shift Sore')->firstOrFail();

        $this->actingAs($this->mentorUser)
            ->delete(route('dudi.shifts.destroy', $shiftSore->id))
            ->assertRedirect(route('dudi.operasional.edit'));

        // Rekap Bulanan sidebar route accessible for mentor
        $this->actingAs($this->mentorUser)
            ->get(route('dudi.rekap-bulanan.index', [
                'penempatan_id' => $this->penempatanAktif->id,
                'bulan' => 10,
                'tahun' => 2026,
            ]))
            ->assertOk()
            ->assertSee($this->siswaAktif->nama);

        $this->actingAs($this->dudiUser)
            ->get(route('account.index'))
            ->assertOk()
            ->assertSee('Pengaturan Akun');
    }
}
