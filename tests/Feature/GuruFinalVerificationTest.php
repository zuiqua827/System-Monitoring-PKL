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
use App\Models\Penilaian;
use App\Models\PeriodePKL;
use App\Models\Siswa;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuruFinalVerificationTest extends TestCase
{
    use RefreshDatabase;

    private User $guruUser;
    private Guru $guru;
    private User $guruKosongUser;
    private Guru $guruKosong;
    private User $dudiUser;
    private Dudi $dudi;
    private Jurusan $jurusan;
    private Kelas $kelas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);

        $this->guruUser = User::factory()->create([
            'name' => 'Guru Verifikasi',
            'email' => 'guru.verifikasi@example.com',
            'email_verified_at' => now(),
        ]);
        $this->guruUser->assignRole(UserRole::GURU->value);
        $this->guru = Guru::create([
            'user_id' => $this->guruUser->id,
            'nip' => '198201012010011010',
            'nama' => 'Guru Verifikasi',
            'jenis_kelamin' => 'L',
        ]);

        $this->guruKosongUser = User::factory()->create([
            'name' => 'Guru Tanpa Bimbingan',
            'email' => 'guru.kosong@example.com',
            'email_verified_at' => now(),
        ]);
        $this->guruKosongUser->assignRole(UserRole::GURU->value);
        $this->guruKosong = Guru::create([
            'user_id' => $this->guruKosongUser->id,
            'nip' => '198301012011011020',
            'nama' => 'Guru Tanpa Bimbingan',
            'jenis_kelamin' => 'P',
        ]);

        $this->dudiUser = User::factory()->create([
            'name' => 'PT Teknologi Harapan',
            'email_verified_at' => now(),
        ]);
        $this->dudiUser->assignRole(UserRole::DUDI->value);
        $this->dudi = Dudi::create([
            'user_id' => $this->dudiUser->id,
            'nama_perusahaan' => 'PT Teknologi Harapan',
            'penanggung_jawab' => 'Ibu Ratna',
            'bidang_usaha' => 'Software',
            'alamat' => 'Jl. Sudirman No. 12',
            'jam_masuk' => '08:00:00',
            'jam_pulang' => '17:00:00',
            'toleransi_keterlambatan' => 15,
            'hari_operasional' => ['senin', 'selasa', 'rabu', 'kamis', 'jumat'],
            'status_aktif' => true,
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

    public function test_1_rekap_bulanan_berbagai_bulan_tahun_siswa_ada_maupun_kosong_dan_tampilkan_rekap(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 8, 10, 0, 0, 'Asia/Jakarta'));

        $periodeLintasTahun = PeriodePKL::create([
            'nama' => 'PKL Lintas Tahun 2025-2026',
            'tahun_ajaran' => '2025/2026',
            'tanggal_mulai' => '2025-11-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'Aktif',
        ]);

        $siswaAdaData = $this->createSiswa('Nadia Berdata', '20261001');
        $penempatanAda = PenempatanPKL::create([
            'periode_pkl_id' => $periodeLintasTahun->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $siswaAdaData->id,
            'tanggal_mulai' => '2025-11-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);

        $siswaKosong = $this->createSiswa('Raka Belum Ada Data', '20261002');
        PenempatanPKL::create([
            'periode_pkl_id' => $periodeLintasTahun->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $siswaKosong->id,
            'tanggal_mulai' => '2026-12-08',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);

        // Data November 2025
        Absensi::create([
            'penempatan_pkl_id' => $penempatanAda->id,
            'tanggal' => '2025-11-10',
            'status' => AbsensiStatus::HADIR->value,
            'jam_masuk' => '07:45:00',
            'jam_keluar' => '16:00:00',
        ]);
        Aktivitas::create([
            'penempatan_pkl_id' => $penempatanAda->id,
            'tanggal' => '2025-11-10',
            'judul' => 'Crimping Kabel LAN Nov 2025',
            'deskripsi' => 'Pemasangan konektor RJ45.',
            'status' => AktivitasStatus::DISETUJUI->value,
        ]);

        // Data Februari 2026
        Absensi::create([
            'penempatan_pkl_id' => $penempatanAda->id,
            'tanggal' => '2026-02-02',
            'status' => AbsensiStatus::TERLAMBAT->value,
            'jam_masuk' => '08:20:00',
        ]);
        Aktivitas::create([
            'penempatan_pkl_id' => $penempatanAda->id,
            'tanggal' => '2026-02-02',
            'judul' => 'Konfigurasi Mikrotik Feb 2026',
            'deskripsi' => 'Setting DHCP server.',
            'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
        ]);

        // Data Desember 2026
        Absensi::create([
            'penempatan_pkl_id' => $penempatanAda->id,
            'tanggal' => '2026-12-08',
            'status' => AbsensiStatus::HADIR->value,
            'jam_masuk' => '07:50:00',
        ]);
        Aktivitas::create([
            'penempatan_pkl_id' => $penempatanAda->id,
            'tanggal' => '2026-12-08',
            'judul' => 'Audit Keamanan Jaringan Des 2026',
            'deskripsi' => 'Pengecekan firewall.',
            'status' => AktivitasStatus::DISETUJUI->value,
        ]);

        // 1a. Halaman awal Rekap Bulanan memiliki form Tampilkan Rekap & daftar siswa bimbingan
        $initialResp = $this->actingAs($this->guruUser)->get(route('guru.rekap-bulanan.index'));
        $initialResp->assertOk();
        $initialResp->assertSee('Tampilkan Rekap');
        $initialResp->assertSee('Nadia Berdata');
        $initialResp->assertSee('Raka Belum Ada Data');

        // 1b. Klik "Tampilkan Rekap" untuk November 2025 (tahun berbeda)
        $novResp = $this->actingAs($this->guruUser)->get(route('guru.rekap-bulanan.index', [
            'siswa_id' => $siswaAdaData->id,
            'bulan' => 11,
            'tahun' => 2025,
        ]));
        $novResp->assertOk();
        $novResp->assertSee('Periode: November 2025');
        $novResp->assertSee('Crimping Kabel LAN Nov 2025');
        $novResp->assertDontSee('Konfigurasi Mikrotik Feb 2026');
        $novResp->assertDontSee('Audit Keamanan Jaringan Des 2026');
        $novResp->assertDontSee('Belum ada data absensi pada periode ini.');
        $novRekap = $novResp->viewData('rekap');
        $this->assertSame(1, $novRekap['summary_absensi']['hadir']);
        $this->assertSame(1, $novRekap['summary_aktivitas']['total']);

        // 1c. Klik "Tampilkan Rekap" untuk Februari 2026
        $febResp = $this->actingAs($this->guruUser)->get(route('guru.rekap-bulanan.index', [
            'siswa_id' => $siswaAdaData->id,
            'bulan' => 2,
            'tahun' => 2026,
        ]));
        $febResp->assertOk();
        $febResp->assertSee('Periode: Februari 2026');
        $febResp->assertSee('Konfigurasi Mikrotik Feb 2026');
        $febRekap = $febResp->viewData('rekap');
        $this->assertSame(1, $febRekap['summary_absensi']['terlambat']);
        $this->assertSame(1, $febRekap['summary_aktivitas']['total']);

        // 1d. Klik "Tampilkan Rekap" untuk Januari 2027 (bulan di masa depan / kosong pada Nadia)
        $futureEmptyResp = $this->actingAs($this->guruUser)->get(route('guru.rekap-bulanan.index', [
            'siswa_id' => $siswaAdaData->id,
            'bulan' => 1,
            'tahun' => 2027,
        ]));
        $futureEmptyResp->assertOk();
        $futureEmptyResp->assertSee('Periode: Januari 2027');
        $futureEmptyResp->assertSee('Belum ada data absensi pada periode ini.');
        $futureEmptyResp->assertSee('Belum ada aktivitas pada periode ini.');
        $futureEmptyResp->assertSee('Belum ada data kegiatan atau kehadiran pada periode ini.');

        // 1e. Klik "Tampilkan Rekap" pindah ke Siswa Bimbingan dengan data kosong pada Desember 2026
        $siswaKosongResp = $this->actingAs($this->guruUser)->get(route('guru.rekap-bulanan.index', [
            'siswa_id' => $siswaKosong->id,
            'bulan' => 12,
            'tahun' => 2026,
        ]));
        $siswaKosongResp->assertOk();
        $siswaKosongResp->assertSee('Raka Belum Ada Data');
        $siswaKosongResp->assertSee('20261002');
        $siswaKosongResp->assertSee('XII TJKT 1 (Teknik Jaringan Komputer dan Telekomunikasi)');
        $siswaKosongResp->assertSee('PT Teknologi Harapan');
        $siswaKosongResp->assertSee('PKL Lintas Tahun 2025-2026');
        $siswaKosongResp->assertSee('Belum ada data absensi pada periode ini.');
        $siswaKosongResp->assertSee('Belum ada aktivitas pada periode ini.');

        // 1f. Guru tanpa siswa bimbingan sama sekali tetap aman (empty state)
        $noStudentResp = $this->actingAs($this->guruKosongUser)->get(route('guru.rekap-bulanan.index'));
        $noStudentResp->assertOk();
        $noStudentResp->assertSee('Belum ada siswa bimbingan');

        // 1g. Parameter bulan/tahun di luar batas aman fallback ke bulan/tahun aktif (Desember 2026)
        $invalidParamResp = $this->actingAs($this->guruUser)->get(route('guru.rekap-bulanan.index', [
            'siswa_id' => $siswaAdaData->id,
            'bulan' => 99,
            'tahun' => 1800,
        ]));
        $invalidParamResp->assertOk();
        $invalidParamResp->assertSee('Periode: Desember 2026');
    }

    public function test_2_penilaian_dan_laporan_penilaian_kondisi_kosong_dan_berisi_data(): void
    {
        // 2a. Kondisi kosong sepenuhnya (Guru belum memiliki siswa bimbingan)
        $emptyMenuResp = $this->actingAs($this->guruKosongUser)->get(route('guru.penilaian.index'));
        $emptyMenuResp->assertOk();
        $emptyMenuResp->assertSee('Belum ada siswa bimbingan untuk ditampilkan pada menu penilaian.');

        $emptyReportResp = $this->actingAs($this->guruKosongUser)->get(route('guru.laporan.penilaian'));
        $emptyReportResp->assertOk();
        $emptyReportResp->assertSee('0 / 0');
        $emptyReportResp->assertSee('Data laporan penilaian tidak ditemukan.');

        // Setup data: 1 siswa Belum Dinilai, 1 siswa Draft, 1 siswa Final
        $periode = PeriodePKL::create([
            'nama' => 'PKL Semester Genap 2026',
            'tahun_ajaran' => '2026/2027',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'Aktif',
        ]);

        $siswaBelum = $this->createSiswa('Tono Belum Dinilai', '20262001');
        PenempatanPKL::create([
            'periode_pkl_id' => $periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $siswaBelum->id,
            'status' => 'aktif',
        ]);

        $siswaDraft = $this->createSiswa('Sinta Draft Nilai', '20262002');
        $placeDraft = PenempatanPKL::create([
            'periode_pkl_id' => $periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $siswaDraft->id,
            'status' => 'aktif',
        ]);
        Penilaian::create([
            'penempatan_pkl_id' => $placeDraft->id,
            'dinilai_oleh' => $this->dudiUser->id,
            'nilai_kehadiran' => 82,
            'nilai_kerjasama' => 80,
            'nilai_komunikasi' => 80,
            'nilai_problem_solving' => 80,
            'nilai_teknis' => 80,
            'nilai_inisiatif' => 80,
            'nilai_akhir' => 80.57,
            'predikat' => 'B',
            'status' => 'draft',
            'tanggal_penilaian' => '2026-12-06',
        ]);

        $siswaFinal = $this->createSiswa('Dian Final Nilai', '20262003');
        $placeFinal = PenempatanPKL::create([
            'periode_pkl_id' => $periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $siswaFinal->id,
            'status' => 'aktif',
        ]);
        $nilaiFinal = Penilaian::create([
            'penempatan_pkl_id' => $placeFinal->id,
            'dinilai_oleh' => $this->dudiUser->id,
            'nilai_kehadiran' => 95,
            'nilai_kerjasama' => 94,
            'nilai_komunikasi' => 93,
            'nilai_problem_solving' => 92,
            'nilai_teknis' => 94,
            'nilai_inisiatif' => 95,
            'nilai_akhir' => 94.00,
            'predikat' => 'A+',
            'status' => 'final',
            'tanggal_penilaian' => '2026-12-07',
        ]);

        // 2b. Menu Penilaian menampilkan seluruh siswa + link aksi tepat
        $menuResp = $this->actingAs($this->guruUser)->get(route('guru.penilaian.index'));
        $menuResp->assertOk();
        $menuResp->assertSee('Tono Belum Dinilai');
        $menuResp->assertSee('Belum Dinilai');
        $menuResp->assertSee('Menunggu Penilaian DUDI');
        $menuResp->assertSee('Sinta Draft Nilai');
        $menuResp->assertSee('80.57');
        $menuResp->assertSee('Dian Final Nilai');
        $menuResp->assertSee('94.00');
        $menuResp->assertSee('Buka Laporan Hasil Penilaian');
        $menuResp->assertSee(route('guru.penilaian.print', $nilaiFinal->id));

        // 2c. Hasil Penilaian di Laporan PKL konsisten & lengkap
        $laporanResp = $this->actingAs($this->guruUser)->get(route('guru.laporan.penilaian'));
        $laporanResp->assertOk();
        $laporanResp->assertSee('Tono Belum Dinilai');
        $laporanResp->assertSee('Sinta Draft Nilai');
        $laporanResp->assertSee('Dian Final Nilai');
        $laporanResp->assertSee('XII TJKT 1 - TJKT');
        $laporanResp->assertSee('3 / 2');
        $laporanResp->assertSee('Predikat A+');

        // 2d. Pencarian filter tanpa hasil menampilkan pesan kosong yang tepat pada kedua halaman
        $menuFilterEmpty = $this->actingAs($this->guruUser)->get(route('guru.penilaian.index', ['search' => 'ZZZ_TIDAK_ADA']));
        $menuFilterEmpty->assertOk();
        $menuFilterEmpty->assertSee('Tidak ada data penilaian yang sesuai dengan filter yang dipilih.');

        $laporanFilterEmpty = $this->actingAs($this->guruUser)->get(route('guru.laporan.penilaian', ['search' => 'ZZZ_TIDAK_ADA']));
        $laporanFilterEmpty->assertOk();
        $laporanFilterEmpty->assertSee('Data laporan penilaian tidak ditemukan.');
    }

    public function test_3_seluruh_menu_sidebar_guru_dan_tombol_tampilkan_laporan_dengan_data_kosong_dan_ada(): void
    {
        // A. Kondisi data kosong pada seluruh 8 menu sidebar Guru & Laporan PKL
        $emptyMenuRoutes = [
            route('guru.dashboard'),
            route('guru.absensi.index'),
            route('guru.penempatan-pkl.index'),
            route('guru.aktivitas.index'),
            route('guru.rekap-bulanan.index'),
            route('guru.penilaian.index'),
            route('guru.laporan.index'),
            route('account.index'),
        ];

        foreach ($emptyMenuRoutes as $url) {
            $this->actingAs($this->guruKosongUser)->get($url)->assertOk();
        }

        // Hub Laporan PKL memuat 4 tombol "Tampilkan Laporan" ke route yang benar
        $hubEmptyResp = $this->actingAs($this->guruKosongUser)->get(route('guru.laporan.index'));
        $hubEmptyResp->assertOk();
        $hubEmptyHtml = $hubEmptyResp->getContent();

        $tampilkanLaporanTargets = [
            route('guru.laporan.siswa'),
            route('guru.laporan.absensi'),
            route('guru.laporan.aktivitas'),
            route('guru.laporan.penilaian'),
        ];

        foreach ($tampilkanLaporanTargets as $targetUrl) {
            $pattern = '/<a\s+href="' . preg_quote($targetUrl, '/') . '"[^>]*>\s*Tampilkan Laporan\s*<\/a>/s';
            $this->assertMatchesRegularExpression($pattern, $hubEmptyHtml);

            // Follow target saat data kosong -> harus 200 OK
            $this->actingAs($this->guruKosongUser)->get($targetUrl)->assertOk();
        }

        // Ekspor saat data kosong tidak boleh 500 -> harus redirect dengan pesan error
        $this->actingAs($this->guruKosongUser)->get(route('guru.laporan.siswa.export.excel'))->assertRedirect()->assertSessionHas('error');
        $this->actingAs($this->guruKosongUser)->get(route('guru.laporan.siswa.export.pdf'))->assertRedirect()->assertSessionHas('error');
        $this->actingAs($this->guruKosongUser)->get(route('guru.laporan.absensi.export.excel'))->assertRedirect()->assertSessionHas('error');
        $this->actingAs($this->guruKosongUser)->get(route('guru.laporan.absensi.export.pdf'))->assertRedirect()->assertSessionHas('error');
        $this->actingAs($this->guruKosongUser)->get(route('guru.laporan.aktivitas.export.excel'))->assertRedirect()->assertSessionHas('error');
        $this->actingAs($this->guruKosongUser)->get(route('guru.laporan.aktivitas.export.pdf'))->assertRedirect()->assertSessionHas('error');

        // B. Kondisi berisi data lengkap (termasuk tanggal penempatan null -> fallback PeriodePKL)
        $periode = PeriodePKL::create([
            'nama' => 'PKL Periode Fallback Tanggal',
            'tahun_ajaran' => '2026/2027',
            'tanggal_mulai' => '2026-08-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'Aktif',
        ]);

        $siswa = $this->createSiswa('Bagas Verifikasi', '20263001');
        $penempatan = PenempatanPKL::create([
            'periode_pkl_id' => $periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $siswa->id,
            'tanggal_mulai' => null,
            'tanggal_selesai' => null,
            'status' => 'aktif',
        ]);

        Absensi::create([
            'penempatan_pkl_id' => $penempatan->id,
            'tanggal' => now()->toDateString(),
            'jam_masuk' => '07:50:00',
            'jam_keluar' => '16:30:00',
            'status' => AbsensiStatus::HADIR->value,
            'status_validasi' => StatusValidasi::DISETUJUI->value,
        ]);

        Aktivitas::create([
            'penempatan_pkl_id' => $penempatan->id,
            'tanggal' => now()->toDateString(),
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '15:00:00',
            'judul' => 'Pemeliharaan Server Ubuntu',
            'deskripsi' => 'Monitoring service dan backup harian.',
            'status' => AktivitasStatus::DISETUJUI->value,
        ]);

        Penilaian::create([
            'penempatan_pkl_id' => $penempatan->id,
            'dinilai_oleh' => $this->dudiUser->id,
            'nilai_kehadiran' => 90,
            'nilai_kerjasama' => 90,
            'nilai_komunikasi' => 90,
            'nilai_problem_solving' => 90,
            'nilai_teknis' => 90,
            'nilai_inisiatif' => 90,
            'nilai_akhir' => 90.00,
            'predikat' => 'A',
            'status' => 'final',
            'tanggal_penilaian' => now()->toDateString(),
        ]);

        // Klik semua 4 tombol "Tampilkan Laporan" ketika ada data
        $siswaRep = $this->actingAs($this->guruUser)->get(route('guru.laporan.siswa'));
        $siswaRep->assertOk();
        $siswaRep->assertSee('Bagas Verifikasi');
        $siswaRep->assertSee('TJKT');
        $siswaRep->assertSee('01 Aug 2026 - 31 Dec 2026');

        $absensiRep = $this->actingAs($this->guruUser)->get(route('guru.laporan.absensi'));
        $absensiRep->assertOk();
        $absensiRep->assertSee('Bagas Verifikasi');
        $absensiRep->assertSee('07:50');
        $absensiRep->assertSee('16:30');

        $aktivitasRep = $this->actingAs($this->guruUser)->get(route('guru.laporan.aktivitas'));
        $aktivitasRep->assertOk();
        $aktivitasRep->assertSee('Pemeliharaan Server Ubuntu');
        $aktivitasRep->assertSee('08:00 - 15:00');
        $aktivitasRep->assertSee('Disetujui');

        $penilaianRep = $this->actingAs($this->guruUser)->get(route('guru.laporan.penilaian'));
        $penilaianRep->assertOk();
        $penilaianRep->assertSee('Bagas Verifikasi');
        $penilaianRep->assertSee('90.00');

        // Ekspor Excel & PDF dengan data lengkap (memastikan Jurusan & fallback tanggal tidak error)
        $excelSiswa = $this->actingAs($this->guruUser)->get(route('guru.laporan.siswa.export.excel'));
        $excelSiswa->assertOk();
        $this->assertNotEmpty($excelSiswa->streamedContent());

        $pdfSiswa = $this->actingAs($this->guruUser)->get(route('guru.laporan.siswa.export.pdf'));
        $pdfSiswa->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfSiswa->headers->get('content-type'));

        $this->actingAs($this->guruUser)->get(route('guru.laporan.absensi.export.excel'))->assertOk();
        $this->actingAs($this->guruUser)->get(route('guru.laporan.absensi.export.pdf'))->assertOk();
        $this->actingAs($this->guruUser)->get(route('guru.laporan.aktivitas.export.excel'))->assertOk();
        $this->actingAs($this->guruUser)->get(route('guru.laporan.aktivitas.export.pdf'))->assertOk();
    }
}
