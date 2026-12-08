<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Dudi;
use App\Models\Guru;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\PenempatanPKL;
use App\Models\Penilaian;
use App\Models\PeriodePKL;
use App\Models\Siswa;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuruPenilaianTest extends TestCase
{
    use RefreshDatabase;

    private User $guruUserA;
    private Guru $guruA;
    private User $guruUserB;
    private Guru $guruB;
    private User $dudiUser;
    private Dudi $dudi;
    private Jurusan $jurusan;
    private Kelas $kelas;
    private PeriodePKL $periodeAktif;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);

        $this->guruUserA = User::factory()->create(['name' => 'Guru A', 'email_verified_at' => now()]);
        $this->guruUserA->assignRole(UserRole::GURU->value);
        $this->guruA = Guru::factory()->create(['user_id' => $this->guruUserA->id, 'nama' => 'Guru Pembimbing A']);

        $this->guruUserB = User::factory()->create(['name' => 'Guru B', 'email_verified_at' => now()]);
        $this->guruUserB->assignRole(UserRole::GURU->value);
        $this->guruB = Guru::factory()->create(['user_id' => $this->guruUserB->id, 'nama' => 'Guru Pembimbing B']);

        $this->dudiUser = User::factory()->create(['name' => 'Mentor DUDI', 'email_verified_at' => now()]);
        $this->dudiUser->assignRole(UserRole::DUDI->value);
        $this->dudi = Dudi::factory()->create([
            'user_id' => $this->dudiUser->id,
            'nama_perusahaan' => 'PT Nusantara Tech',
            'status_aktif' => true,
        ]);

        $this->jurusan = Jurusan::factory()->create([
            'kode' => 'RPL',
            'nama' => 'Rekayasa Perangkat Lunak',
        ]);
        $this->kelas = Kelas::factory()->create([
            'jurusan_id' => $this->jurusan->id,
            'nama' => 'XII RPL 1',
        ]);

        $this->periodeAktif = PeriodePKL::factory()->create([
            'nama' => 'PKL Ganjil 2026',
            'tanggal_mulai' => '2026-10-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'Aktif',
        ]);
    }

    public function test_guru_penilaian_index_dan_laporan_menampilkan_belum_dinilai_draft_final_tanpa_dibatalkan(): void
    {
        // 1. Siswa Final (A+)
        $siswaFinal = Siswa::factory()->create(['nama' => 'Budi Santoso', 'nis' => '1001', 'class_id' => $this->kelas->id]);
        $placeFinal = PenempatanPKL::factory()->create([
            'periode_pkl_id' => $this->periodeAktif->id,
            'guru_id' => $this->guruA->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $siswaFinal->id,
            'status' => 'aktif',
        ]);
        Penilaian::create([
            'penempatan_pkl_id' => $placeFinal->id,
            'dinilai_oleh' => $this->dudiUser->id,
            'nilai_kehadiran' => 100,
            'nilai_kerjasama' => 96,
            'nilai_komunikasi' => 95,
            'nilai_problem_solving' => 95,
            'nilai_teknis' => 96,
            'nilai_inisiatif' => 95,
            'nilai_akhir' => 96.71,
            'predikat' => 'A+',
            'status' => 'final',
            'tanggal_penilaian' => '2026-12-07',
        ]);

        // 2. Siswa Draft
        $siswaDraft = Siswa::factory()->create(['nama' => 'Citra Ayu', 'nis' => '1002', 'class_id' => $this->kelas->id]);
        $placeDraft = PenempatanPKL::factory()->create([
            'periode_pkl_id' => $this->periodeAktif->id,
            'guru_id' => $this->guruA->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $siswaDraft->id,
            'status' => 'aktif',
        ]);
        Penilaian::create([
            'penempatan_pkl_id' => $placeDraft->id,
            'dinilai_oleh' => $this->dudiUser->id,
            'nilai_kehadiran' => 85,
            'nilai_kerjasama' => 80,
            'nilai_komunikasi' => 80,
            'nilai_problem_solving' => 80,
            'nilai_teknis' => 80,
            'nilai_inisiatif' => 80,
            'nilai_akhir' => 81.43,
            'predikat' => 'B',
            'status' => 'draft',
            'tanggal_penilaian' => '2026-12-06',
        ]);

        // 3. Siswa Belum Dinilai
        $siswaBelum = Siswa::factory()->create(['nama' => 'Dina Lestari', 'nis' => '1003', 'class_id' => $this->kelas->id]);
        PenempatanPKL::factory()->create([
            'periode_pkl_id' => $this->periodeAktif->id,
            'guru_id' => $this->guruA->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $siswaBelum->id,
            'status' => 'aktif',
        ]);

        // 4. Siswa Dibatalkan (tidak boleh muncul)
        $siswaBatal = Siswa::factory()->create(['nama' => 'Eko Dibatalkan', 'nis' => '1004', 'class_id' => $this->kelas->id]);
        $placeBatal = PenempatanPKL::factory()->create([
            'periode_pkl_id' => $this->periodeAktif->id,
            'guru_id' => $this->guruA->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $siswaBatal->id,
            'status' => 'dibatalkan',
        ]);
        Penilaian::create([
            'penempatan_pkl_id' => $placeBatal->id,
            'nilai_akhir' => 92.00,
            'predikat' => 'A',
            'status' => 'final',
        ]);

        // 5. Siswa Guru B (tidak boleh muncul)
        $siswaLain = Siswa::factory()->create(['nama' => 'Fajar Guru Lain', 'nis' => '1005', 'class_id' => $this->kelas->id]);
        PenempatanPKL::factory()->create([
            'periode_pkl_id' => $this->periodeAktif->id,
            'guru_id' => $this->guruB->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $siswaLain->id,
            'status' => 'aktif',
        ]);

        // Cek Menu Penilaian Guru
        $indexResp = $this->actingAs($this->guruUserA)->get(route('guru.penilaian.index'));
        $indexResp->assertOk();
        $indexResp->assertSee('Budi Santoso');
        $indexResp->assertSee('Citra Ayu');
        $indexResp->assertSee('Dina Lestari');
        $indexResp->assertSee('Belum Dinilai');
        $indexResp->assertSee('Menunggu Penilaian DUDI');
        $indexResp->assertSee('96.71');
        $indexResp->assertSee('A+');
        $indexResp->assertDontSee('Eko Dibatalkan');
        $indexResp->assertDontSee('Fajar Guru Lain');

        // Cek Laporan Hasil Penilaian Guru
        $laporanResp = $this->actingAs($this->guruUserA)->get(route('guru.laporan.penilaian'));
        $laporanResp->assertOk();
        $laporanResp->assertSee('Budi Santoso');
        $laporanResp->assertSee('Citra Ayu');
        $laporanResp->assertSee('Dina Lestari');
        $laporanResp->assertSee('XII RPL 1 - RPL');
        $laporanResp->assertSee('A+');
        $laporanResp->assertSee('3 / 2'); // 3 Siswa / 2 Sudah Dinilai
        $laporanResp->assertDontSee('Eko Dibatalkan');
        $laporanResp->assertDontSee('Fajar Guru Lain');

        $stats = $laporanResp->viewData('stats');
        $this->assertSame(3, $stats['total_siswa']);
        $this->assertSame(2, $stats['total_penilaian']);
        $this->assertSame(1, $stats['final']);
        $this->assertSame(1, $stats['draft']);
        $this->assertSame(1, $stats['belum_dinilai']);
        $this->assertSame(1, $stats['predikat_a']); // A+ wajib terhitung ke predikat_a
        $this->assertSame(1, $stats['predikat_b']);

        // Cek Dashboard Guru (A+ tampil dengan badge emerald, bukan merah)
        $dashResp = $this->actingAs($this->guruUserA)->get(route('guru.dashboard'));
        $dashResp->assertOk();
        $dashResp->assertSee('Budi Santoso');
        $dashResp->assertSee('96.71');
        $dashResp->assertSee('A+');
        $dashResp->assertSee('bg-emerald-100 text-emerald-800');
    }

    public function test_guru_filter_pencarian_status_periode_jurusan_dan_per_page_clamping(): void
    {
        $siswaA = Siswa::factory()->create(['nama' => 'Andi Permana', 'nis' => '2001', 'class_id' => $this->kelas->id]);
        PenempatanPKL::factory()->create([
            'periode_pkl_id' => $this->periodeAktif->id,
            'guru_id' => $this->guruA->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $siswaA->id,
            'status' => 'aktif',
        ]);

        $siswaB = Siswa::factory()->create(['nama' => 'Zaki Pratama', 'nis' => '2002', 'class_id' => $this->kelas->id]);
        $placeB = PenempatanPKL::factory()->create([
            'periode_pkl_id' => $this->periodeAktif->id,
            'guru_id' => $this->guruA->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $siswaB->id,
            'status' => 'aktif',
        ]);
        Penilaian::create([
            'penempatan_pkl_id' => $placeB->id,
            'nilai_kehadiran' => 0,
            'nilai_kerjasama' => 0,
            'nilai_komunikasi' => 0,
            'nilai_problem_solving' => 0,
            'nilai_teknis' => 0,
            'nilai_inisiatif' => 0,
            'nilai_akhir' => 0.00,
            'predikat' => 'D',
            'status' => 'final',
            'tanggal_penilaian' => '2026-12-05',
        ]);

        // Filter belum_dinilai di menu Penilaian
        $this->actingAs($this->guruUserA)
            ->get(route('guru.penilaian.index', ['status' => 'belum_dinilai']))
            ->assertOk()
            ->assertSee('Andi Permana')
            ->assertDontSee('Zaki Pratama');

        // Filter search + status final + per_page=0 (clamped) di Laporan Hasil Penilaian + nilai 0.00 tampil bukan '-'
        $laporanResp = $this->actingAs($this->guruUserA)->get(route('guru.laporan.penilaian', [
            'search' => '2002',
            'status' => 'final',
            'jurusan_id' => $this->jurusan->id,
            'kelas_id' => $this->kelas->id,
            'periode_id' => $this->periodeAktif->id,
            'per_page' => 0,
        ]));
        $laporanResp->assertOk();
        $laporanResp->assertSee('Zaki Pratama');
        $laporanResp->assertSee('0.00');
        $laporanResp->assertDontSee('Andi Permana');
    }

    public function test_detail_draft_kosong_aman_dari_null_pointer_dan_pdf_hanya_diizinkan_saat_final(): void
    {
        $siswa = Siswa::factory()->create(['nama' => 'Gina Draft', 'nis' => '3001', 'class_id' => $this->kelas->id]);
        $place = PenempatanPKL::factory()->create([
            'periode_pkl_id' => $this->periodeAktif->id,
            'guru_id' => $this->guruA->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $siswa->id,
            'status' => 'aktif',
        ]);
        $draftKosong = Penilaian::create([
            'penempatan_pkl_id' => $place->id,
            'dinilai_oleh' => null,
            'nilai_kehadiran' => null,
            'nilai_kerjasama' => null,
            'nilai_komunikasi' => null,
            'nilai_problem_solving' => null,
            'nilai_teknis' => null,
            'nilai_inisiatif' => null,
            'nilai_akhir' => null,
            'predikat' => null,
            'status' => 'draft',
            'tanggal_penilaian' => null,
            'catatan' => null,
        ]);

        // Detail draft kosong tetap tampil tanpa error, badge aspek kosong netral (bukan merah), dan pesan deskripsi informatif
        $showResp = $this->actingAs($this->guruUserA)->get(route('guru.penilaian.show', $draftKosong->id));
        $showResp->assertOk();
        $showResp->assertSee('Gina Draft');
        $showResp->assertSee('Draft');
        $showResp->assertSee('Deskripsi nilai akhir akan tersedia setelah seluruh aspek penilaian lengkap.');
        $showResp->assertSee('Belum ada catatan dari DUDI.');
        $showResp->assertDontSee('bg-red-100 text-red-800');

        // Saat status draft, download/print PDF wajib ditolak (403)
        $this->actingAs($this->guruUserA)->get(route('guru.penilaian.pdf', $draftKosong->id))->assertForbidden();
        $this->actingAs($this->guruUserA)->get(route('guru.penilaian.print', $draftKosong->id))->assertForbidden();

        // Finalisasi -> PDF diizinkan untuk Guru pembimbing
        $draftKosong->update([
            'nilai_kehadiran' => 95,
            'nilai_kerjasama' => 95,
            'nilai_komunikasi' => 95,
            'nilai_problem_solving' => 95,
            'nilai_teknis' => 95,
            'nilai_inisiatif' => 95,
            'nilai_akhir' => 95.00,
            'predikat' => 'A+',
            'status' => 'final',
        ]);

        $pdfResp = $this->actingAs($this->guruUserA)->get(route('guru.penilaian.print', $draftKosong->id));
        $pdfResp->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResp->headers->get('content-type'));
    }

    public function test_isolasi_otorisasi_antar_guru_siswa_dan_penempatan_dibatalkan(): void
    {
        $siswaA = Siswa::factory()->create(['nama' => 'Hendra A', 'class_id' => $this->kelas->id]);
        $placeA = PenempatanPKL::factory()->create([
            'periode_pkl_id' => $this->periodeAktif->id,
            'guru_id' => $this->guruA->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $siswaA->id,
            'status' => 'aktif',
        ]);
        $penilaianA = Penilaian::factory()->create([
            'penempatan_pkl_id' => $placeA->id,
            'status' => 'final',
        ]);

        // Guru B ditolak mengakses show, pdf, print, dan AJAX score milik Guru A
        $this->actingAs($this->guruUserB)->get(route('guru.penilaian.show', $penilaianA->id))->assertForbidden();
        $this->actingAs($this->guruUserB)->get(route('guru.penilaian.pdf', $penilaianA->id))->assertForbidden();
        $this->actingAs($this->guruUserB)->get(route('guru.penilaian.print', $penilaianA->id))->assertForbidden();
        $this->actingAs($this->guruUserB)->getJson(route('penilaian.ajax.attendance', $placeA->id))->assertForbidden();

        // Siswa ditolak mengakses seluruh route Penilaian Guru & Laporan Penilaian Guru
        $siswaUser = User::factory()->create(['email_verified_at' => now()]);
        $siswaUser->assignRole(UserRole::SISWA->value);
        $this->actingAs($siswaUser)->get(route('guru.penilaian.index'))->assertForbidden();
        $this->actingAs($siswaUser)->get(route('guru.penilaian.show', $penilaianA->id))->assertForbidden();
        $this->actingAs($siswaUser)->get(route('guru.laporan.penilaian'))->assertForbidden();

        // Penempatan dibatalkan -> Guru A juga ditolak (403, bukan 200 atau 500)
        $placeA->update(['status' => 'dibatalkan']);
        $this->actingAs($this->guruUserA)->get(route('guru.penilaian.show', $penilaianA->id))->assertForbidden();
        $this->actingAs($this->guruUserA)->get(route('guru.penilaian.pdf', $penilaianA->id))->assertForbidden();
        $this->actingAs($this->guruUserA)->getJson(route('penilaian.ajax.attendance', $placeA->id))->assertForbidden();
    }
}
