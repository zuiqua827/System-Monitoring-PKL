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
use App\Models\Guru;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\PenempatanPKL;
use App\Models\PengajuanKetidakhadiran;
use App\Models\PeriodePKL;
use App\Models\Siswa;
use App\Models\User;
use App\Services\Interfaces\RekapBulananServiceInterface;
use Carbon\Carbon;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DudiRekapBulananTest extends TestCase
{
    use RefreshDatabase;

    private User $dudiUser;
    private Dudi $dudi;
    private Guru $guru;
    private Jurusan $jurusan;
    private Kelas $kelas;
    private PeriodePKL $periode;
    private Siswa $siswa;
    private PenempatanPKL $penempatan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);

        $this->dudiUser = User::factory()->create([
            'name' => 'PT Maju Bersama',
            'email_verified_at' => now(),
        ]);
        $this->dudiUser->assignRole(UserRole::DUDI->value);
        $this->dudi = Dudi::create([
            'user_id' => $this->dudiUser->id,
            'nama_perusahaan' => 'PT Maju Bersama',
            'penanggung_jawab' => 'Hendra HRD',
            'jam_masuk' => '08:00:00',
            'batas_terlambat' => '08:15:00',
            'batas_sangat_terlambat' => '09:00:00',
            'jam_pulang' => '17:00:00',
            'toleransi_keterlambatan' => 15,
            'hari_operasional' => ['senin', 'selasa', 'rabu', 'kamis', 'jumat'],
            'status_aktif' => true,
        ]);

        $guruUser = User::factory()->create(['name' => 'Pak Slamet', 'email_verified_at' => now()]);
        $guruUser->assignRole(UserRole::GURU->value);
        $this->guru = Guru::create([
            'user_id' => $guruUser->id,
            'nip' => '198001012010011009',
            'nama' => 'Pak Slamet, S.Kom.',
        ]);

        $this->jurusan = Jurusan::create([
            'kode' => 'PPLG',
            'nama' => 'Pengembangan Perangkat Lunak dan Gim',
        ]);

        $this->kelas = Kelas::create([
            'jurusan_id' => $this->jurusan->id,
            'nama' => 'XII PPLG 2',
            'tingkat' => 12,
            'tahun_ajaran' => '2026/2027',
        ]);

        $this->periode = PeriodePKL::create([
            'nama' => 'PKL Gelombang I 2026',
            'tahun_ajaran' => '2026/2027',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'Aktif',
        ]);

        $this->siswa = $this->createSiswa('Dimas Pratama', '20260501');

        $this->penempatan = PenempatanPKL::create([
            'periode_pkl_id' => $this->periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $this->siswa->id,
            'tanggal_mulai' => '2026-12-02',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);
    }

    private function createSiswa(string $nama, string $nis): Siswa
    {
        $user = User::factory()->create([
            'name' => $nama,
            'email' => $nis . '@siswa.test',
            'email_verified_at' => now(),
        ]);
        $user->assignRole(UserRole::SISWA->value);

        return Siswa::create([
            'user_id' => $user->id,
            'class_id' => $this->kelas->id,
            'nis' => $nis,
            'nama' => $nama,
            'jenis_kelamin' => 'L',
        ]);
    }

    public function test_1_rekap_bulanan_dudi_tanggal_presensi_dan_aktivitas_menampilkan_status_dan_jam_akurat(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 8, 11, 5, 0, 'Asia/Jakarta'));

        // 02 Des (Rabu): Tanpa presensi & tanpa izin => 1 Alfa
        // 03 Des (Kamis): Izin disetujui => 1 Izin
        PengajuanKetidakhadiran::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-03',
            'jenis' => 'izin',
            'alasan' => 'Izin lomba LKS',
            'status' => 'disetujui',
        ]);

        // 04 Des (Jumat): Hadir + Aktivitas
        Absensi::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-04',
            'status' => AbsensiStatus::HADIR->value,
            'status_validasi' => StatusValidasi::DISETUJUI->value,
            'jam_masuk' => '07:50:00',
            'jam_keluar' => '17:05:00',
        ]);
        Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-04',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '12:00:00',
            'judul' => 'Membangun API Autentikasi',
            'deskripsi' => 'Menulis endpoint login dan refresh token.',
            'status' => AktivitasStatus::DISETUJUI->value,
        ]);

        // 07 Des (Senin): Terlambat + Aktivitas
        Absensi::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-07',
            'status' => AbsensiStatus::TERLAMBAT->value,
            'status_validasi' => StatusValidasi::MENUNGGU_VALIDASI->value,
            'jam_masuk' => '08:25:00',
            'jam_keluar' => '17:10:00',
        ]);
        Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-07',
            'jam_mulai' => '09:00:00',
            'jam_selesai' => '16:00:00',
            'judul' => 'Integrasi Modul Presensi',
            'deskripsi' => 'Testing webhook absensi.',
            'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
        ]);

        // 08 Des (Selasa, today): Sangat Terlambat (belum check-out)
        Absensi::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-08',
            'status' => AbsensiStatus::TERLAMBAT->value,
            'keterangan' => 'Sangat Terlambat',
            'jam_masuk' => '09:10:00',
        ]);

        $response = $this->actingAs($this->dudiUser)->get(route('dudi.rekap-bulanan.index', [
            'siswa_id' => $this->siswa->id,
            'bulan' => 12,
            'tahun' => 2026,
        ]));

        $response->assertOk();
        $response->assertSee('Desember 2026');
        $response->assertSee('Dimas Pratama');
        $response->assertSee('20260501');
        $response->assertSee('XII PPLG 2 (Pengembangan Perangkat Lunak dan Gim)');
        $response->assertSee('Pak Slamet, S.Kom.');
        $response->assertSee('PKL Gelombang I 2026');

        $rekap = $response->viewData('rekap');
        $this->assertSame(1, $rekap['summary_absensi']['hadir']);
        $this->assertSame(2, $rekap['summary_absensi']['terlambat']);
        $this->assertSame(1, $rekap['summary_absensi']['izin']);
        $this->assertSame(0, $rekap['summary_absensi']['sakit']);
        $this->assertSame(1, $rekap['summary_absensi']['alfa']);
        $this->assertSame(5, $rekap['summary_absensi']['total_hari']);
        $this->assertSame(2, $rekap['summary_aktivitas']['total']);

        $byDate = collect($rekap['rekap_harian'])->keyBy('tanggal_raw');

        // 04 Des tidak boleh terbaca Alfa!
        $this->assertSame('hadir', $byDate['2026-12-04']['status_absensi_raw']);
        $this->assertSame('07:50', $byDate['2026-12-04']['jam_masuk']);
        $this->assertSame('17:05', $byDate['2026-12-04']['jam_pulang']);
        $this->assertSame('Tepat Waktu', $byDate['2026-12-04']['status_keterlambatan']);
        $this->assertSame(1, $byDate['2026-12-04']['jumlah_aktivitas']);

        // 07 Des harus tampil Terlambat & jam lengkap
        $this->assertSame('terlambat', $byDate['2026-12-07']['status_absensi_raw']);
        $this->assertSame('08:25', $byDate['2026-12-07']['jam_masuk']);
        $this->assertSame('17:10', $byDate['2026-12-07']['jam_pulang']);
        $this->assertSame('Terlambat', $byDate['2026-12-07']['status_keterlambatan']);
        $this->assertSame(1, $byDate['2026-12-07']['jumlah_aktivitas']);

        // 08 Des harus tampil Sangat Terlambat
        $this->assertSame('Sangat Terlambat', $byDate['2026-12-08']['status_keterlambatan']);
        $this->assertSame('09:10', $byDate['2026-12-08']['jam_masuk']);
        $this->assertSame('-', $byDate['2026-12-08']['jam_pulang']);
    }

    public function test_2_safeguard_presensi_dengan_jam_masuk_atau_status_tidak_kanonik_tidak_pernah_menjadi_alfa(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 8, 11, 5, 0, 'Asia/Jakarta'));

        $this->penempatan->update([
            'tanggal_mulai' => '2026-12-04',
            'tanggal_selesai' => '2026-12-31',
        ]);

        // Bypass enum check in SQLite with raw insert to test defensive handling of non-canonical legacy rows:
        // 1) Row pada 04 Des punya jam_masuk 07:52 dengan status kosong/non-kanonik '' + ada aktivitas
        DB::table('absensi')->insert([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-04',
            'status' => '',
            'status_validasi' => 'disetujui',
            'jam_masuk' => '07:52:00',
            'jam_keluar' => '16:40:00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 2) Row pada 07 Des punya jam_masuk 09:15 dengan status alias 'Sangat_Terlambat'
        DB::table('absensi')->insert([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-07',
            'status' => 'Sangat_Terlambat',
            'status_validasi' => 'disetujui',
            'jam_masuk' => '09:15:00',
            'jam_keluar' => '17:00:00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-04',
            'judul' => 'Aktivitas 04 Des',
            'deskripsi' => 'Laporan harian 04 Des',
            'status' => AktivitasStatus::DISETUJUI->value,
        ]);
        Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-07',
            'judul' => 'Aktivitas 07 Des',
            'deskripsi' => 'Laporan harian 07 Des',
            'status' => AktivitasStatus::DISETUJUI->value,
        ]);

        $service = app(RekapBulananServiceInterface::class);
        $rekap = $service->getMonthlyRecap($this->siswa, 12, 2026, dudiId: $this->dudi->id);

        $this->assertSame(1, $rekap['summary_absensi']['hadir']);
        $this->assertSame(1, $rekap['summary_absensi']['terlambat']);
        $this->assertSame(0, $rekap['summary_absensi']['alfa']);
        $this->assertSame(2, $rekap['summary_absensi']['total_hari']);
        $this->assertSame(2, $rekap['summary_aktivitas']['total']);

        $byDate = collect($rekap['rekap_harian'])->keyBy('tanggal_raw');
        $this->assertSame('hadir', $byDate['2026-12-04']['status_absensi_raw']);
        $this->assertSame('07:52', $byDate['2026-12-04']['jam_masuk']);
        $this->assertSame('16:40', $byDate['2026-12-04']['jam_pulang']);
        $this->assertSame('Tepat Waktu', $byDate['2026-12-04']['status_keterlambatan']);

        $this->assertSame('terlambat', $byDate['2026-12-07']['status_absensi_raw']);
        $this->assertSame('09:15', $byDate['2026-12-07']['jam_masuk']);
        $this->assertSame('17:00', $byDate['2026-12-07']['jam_pulang']);
        $this->assertSame('Sangat Terlambat', $byDate['2026-12-07']['status_keterlambatan']);
    }

    public function test_3_isolasi_dudi_multi_penempatan_mencegah_kebocoran_aktivitas_dan_presensi_lintas_dudi(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 8, 11, 5, 0, 'Asia/Jakarta'));

        // DUDI Lama yang sebelumnya menempatkan siswa pada awal Desember
        $dudiLamaUser = User::factory()->create(['name' => 'PT DUDI Lama', 'email_verified_at' => now()]);
        $dudiLamaUser->assignRole(UserRole::DUDI->value);
        $dudiLama = Dudi::create([
            'user_id' => $dudiLamaUser->id,
            'nama_perusahaan' => 'PT DUDI Lama',
            'status_aktif' => true,
        ]);

        $guruLamaUser = User::factory()->create(['name' => 'Guru Lama', 'email_verified_at' => now()]);
        $guruLamaUser->assignRole(UserRole::GURU->value);
        $guruLama = Guru::create([
            'user_id' => $guruLamaUser->id,
            'nama' => 'Guru Lama',
        ]);

        $periodeLama = PeriodePKL::create([
            'nama' => 'PKL Sebelumnya 2026',
            'tahun_ajaran' => '2026/2027',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-04',
            'status' => 'Selesai',
        ]);

        $penempatanLama = PenempatanPKL::create([
            'periode_pkl_id' => $periodeLama->id,
            'guru_id' => $guruLama->id,
            'dudi_id' => $dudiLama->id,
            'siswa_id' => $this->siswa->id,
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-04',
            'status' => 'selesai',
        ]);

        Absensi::create([
            'penempatan_pkl_id' => $penempatanLama->id,
            'tanggal' => '2026-12-04',
            'status' => AbsensiStatus::HADIR->value,
            'jam_masuk' => '07:45:00',
        ]);
        Aktivitas::create([
            'penempatan_pkl_id' => $penempatanLama->id,
            'tanggal' => '2026-12-04',
            'judul' => 'Aktivitas Rahasia DUDI Lama',
            'deskripsi' => 'Hanya untuk DUDI Lama',
            'status' => AktivitasStatus::DISETUJUI->value,
        ]);

        // Siswa pindah ke DUDI ini per 07 Des 2026
        $this->penempatan->update([
            'tanggal_mulai' => '2026-12-07',
            'tanggal_selesai' => '2026-12-31',
        ]);

        Absensi::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-07',
            'status' => AbsensiStatus::HADIR->value,
            'jam_masuk' => '07:55:00',
            'jam_keluar' => '17:00:00',
        ]);
        Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-07',
            'judul' => 'Aktivitas Resmi DUDI Baru',
            'deskripsi' => 'Hanya untuk DUDI ini',
            'status' => AktivitasStatus::DISETUJUI->value,
        ]);

        // Penempatan future (pending) di DUDI Baru untuk periode berikutnya
        $periodeBerikutnya = PeriodePKL::create([
            'nama' => 'PKL Januari 2027',
            'tahun_ajaran' => '2026/2027',
            'tanggal_mulai' => '2027-01-05',
            'tanggal_selesai' => '2027-03-31',
            'status' => 'Persiapan',
        ]);
        PenempatanPKL::create([
            'periode_pkl_id' => $periodeBerikutnya->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $this->siswa->id,
            'tanggal_mulai' => null,
            'tanggal_selesai' => null,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->dudiUser)->get(route('dudi.rekap-bulanan.index', [
            'siswa_id' => $this->siswa->id,
            'bulan' => 12,
            'tahun' => 2026,
        ]));

        $response->assertOk();
        $response->assertSee('Aktivitas Resmi DUDI Baru');
        $response->assertSee('Pak Slamet, S.Kom.');
        $response->assertDontSee('Aktivitas Rahasia DUDI Lama');
        $response->assertDontSee('Guru Lama');

        $rekap = $response->viewData('rekap');
        $this->assertSame(1, $rekap['summary_absensi']['hadir']);
        $this->assertSame(0, $rekap['summary_absensi']['alfa']);
        $this->assertSame(1, $rekap['summary_aktivitas']['total']);
    }

    public function test_4_filter_tampilkan_rekap_mentor_sekunder_dan_highlight_tunggal_sidebar(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 8, 11, 5, 0, 'Asia/Jakarta'));

        // Tambahkan siswa kedua tanpa data
        $siswaKosong = $this->createSiswa('Budi Kosong', '20260502');
        PenempatanPKL::create([
            'periode_pkl_id' => $this->periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $siswaKosong->id,
            'tanggal_mulai' => '2026-12-08',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);

        // Mentor DUDI sekunder melalui pivot dudi_users
        $mentorUser = User::factory()->create(['name' => 'Mentor Sekunder', 'email_verified_at' => now()]);
        $mentorUser->assignRole(UserRole::DUDI->value);
        $this->dudi->pembimbingUsers()->attach($mentorUser->id, ['jabatan' => 'Supervisor IT']);

        // Siswa pertama memiliki data di November 2026 dan Desember 2026
        Absensi::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-11-12',
            'status' => AbsensiStatus::HADIR->value,
            'jam_masuk' => '07:50:00',
        ]);

        // Klik Tampilkan Rekap via dudi.rekap-bulanan.index untuk bulan Nov 2026
        $novResp = $this->actingAs($mentorUser)->get(route('dudi.rekap-bulanan.index', [
            'siswa_id' => $this->siswa->id,
            'bulan' => 11,
            'tahun' => 2026,
        ]));
        $novResp->assertOk();
        $novResp->assertSee('Periode: November 2026');
        $novResp->assertSee('Tampilkan Rekap');
        $novRekap = $novResp->viewData('rekap');
        $this->assertSame(1, $novRekap['summary_absensi']['hadir']);

        // Pindah ke siswa kedua (data kosong) -> profil lengkap, muncul pesan kosong
        $kosongResp = $this->actingAs($mentorUser)->get(route('dudi.rekap-bulanan.index', [
            'siswa_id' => $siswaKosong->id,
            'bulan' => 12,
            'tahun' => 2026,
        ]));
        $kosongResp->assertOk();
        $kosongResp->assertSee('Budi Kosong');
        $kosongResp->assertSee('20260502');
        $kosongResp->assertSee('Pak Slamet, S.Kom.');
        $kosongResp->assertSee('Belum ada data absensi pada periode ini.');
        $kosongResp->assertSee('Belum ada aktivitas pada periode ini.');

        // Akses via route('dudi.siswa.rekap-bulanan', $siswa) hanya mengaktifkan Rekap Bulanan, bukan Data Siswa PKL!
        $directResp = $this->actingAs($this->dudiUser)->get(route('dudi.siswa.rekap-bulanan', [
            'siswa' => $this->siswa->id,
            'bulan' => 12,
            'tahun' => 2026,
        ]));
        $directResp->assertOk();
        $html = $directResp->getContent();

        $rekapHref = preg_quote(route('dudi.rekap-bulanan.index'), '/');
        $siswaHref = preg_quote(route('dudi.siswa.index'), '/');
        $this->assertMatchesRegularExpression('/<a\s+href="' . $rekapHref . '"[^>]*sidebar-nav-item-active[^>]*>/s', $html);
        $this->assertDoesNotMatchRegularExpression('/<a\s+href="' . $siswaHref . '"[^>]*sidebar-nav-item-active[^>]*>/s', $html);

        // Siswa milik DUDI lain atau penempatan dibatalkan ditolak 403
        $otherDudiUser = User::factory()->create(['email_verified_at' => now()]);
        $otherDudiUser->assignRole(UserRole::DUDI->value);
        Dudi::create(['user_id' => $otherDudiUser->id, 'nama_perusahaan' => 'PT Kompetitor']);

        $this->actingAs($otherDudiUser)->get(route('dudi.siswa.rekap-bulanan', $this->siswa->id))->assertForbidden();

        $siswaBatal = $this->createSiswa('Siswa Batal', '20260503');
        PenempatanPKL::create([
            'periode_pkl_id' => $this->periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $siswaBatal->id,
            'status' => 'dibatalkan',
        ]);
        $this->actingAs($this->dudiUser)->get(route('dudi.siswa.rekap-bulanan', $siswaBatal->id))->assertForbidden();
    }
}
