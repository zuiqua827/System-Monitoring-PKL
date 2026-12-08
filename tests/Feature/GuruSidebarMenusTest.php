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

class GuruSidebarMenusTest extends TestCase
{
    use RefreshDatabase;

    private User $guruUser;
    private Guru $guru;
    private User $otherGuruUser;
    private Guru $otherGuru;
    private Dudi $dudi;
    private PeriodePKL $periode;
    private Jurusan $jurusan;
    private Kelas $kelas;
    private Siswa $siswaAktif;
    private Siswa $siswaBatal;
    private Siswa $siswaOtherGuru;
    private PenempatanPKL $penempatanAktif;
    private PenempatanPKL $penempatanBatal;
    private PenempatanPKL $penempatanSoftDeleted;
    private PenempatanPKL $penempatanOtherGuru;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);

        $this->guruUser = User::factory()->create([
            'name' => 'Budi Pembimbing',
            'email' => 'guru.budi@example.com',
            'email_verified_at' => now(),
        ]);
        $this->guruUser->assignRole(UserRole::GURU->value);
        $this->guru = Guru::create([
            'user_id' => $this->guruUser->id,
            'nip' => '198501012010011001',
            'nama' => 'Budi Pembimbing',
            'jenis_kelamin' => 'L',
            'no_hp' => '081234567890',
        ]);

        $this->otherGuruUser = User::factory()->create([
            'name' => 'Andi Pembimbing Lain',
            'email' => 'guru.andi@example.com',
            'email_verified_at' => now(),
        ]);
        $this->otherGuruUser->assignRole(UserRole::GURU->value);
        $this->otherGuru = Guru::create([
            'user_id' => $this->otherGuruUser->id,
            'nip' => '198602022011011002',
            'nama' => 'Andi Pembimbing Lain',
            'jenis_kelamin' => 'L',
        ]);

        $dudiUser = User::factory()->create([
            'name' => 'PT Maju Bersama',
            'email_verified_at' => now(),
        ]);
        $dudiUser->assignRole(UserRole::DUDI->value);
        $this->dudi = Dudi::create([
            'user_id' => $dudiUser->id,
            'nama_perusahaan' => 'PT Maju Bersama',
            'penanggung_jawab' => 'Siti HRD',
            'bidang_usaha' => 'Teknologi Informasi',
            'alamat' => 'Jl. Merdeka No. 10',
            'latitude' => -6.2000000,
            'longitude' => 106.8166660,
            'radius' => 100,
            'jam_masuk' => '08:00:00',
            'jam_pulang' => '17:00:00',
            'toleransi_keterlambatan' => 15,
            'status_aktif' => true,
        ]);

        $this->periode = PeriodePKL::create([
            'nama' => 'Periode Genap 2026',
            'tahun_ajaran' => '2025/2026',
            'tanggal_mulai' => now()->subDays(30)->toDateString(),
            'tanggal_selesai' => now()->addDays(60)->toDateString(),
            'status' => 'Aktif',
        ]);

        $this->jurusan = Jurusan::create([
            'kode' => 'RPL',
            'nama' => 'Rekayasa Perangkat Lunak',
        ]);

        $this->kelas = Kelas::create([
            'jurusan_id' => $this->jurusan->id,
            'nama' => 'XII RPL 1',
            'tingkat' => 12,
            'tahun_ajaran' => '2025/2026',
        ]);

        $this->siswaAktif = $this->createSiswa('Rina Siswa Aktif', '20260101');
        $this->siswaBatal = $this->createSiswa('Bima Siswa Batal', '20260102');
        $this->siswaOtherGuru = $this->createSiswa('Sari Siswa Guru Lain', '20260103');
        $siswaDeleted = $this->createSiswa('Dodi Siswa Terhapus', '20260104');

        $this->penempatanAktif = PenempatanPKL::create([
            'periode_pkl_id' => $this->periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $this->siswaAktif->id,
            'tanggal_mulai' => now()->subDays(20)->toDateString(),
            'tanggal_selesai' => now()->addDays(40)->toDateString(),
            'status' => 'aktif',
            'mode_kerja' => 'WFO',
            'validasi_lokasi' => true,
        ]);

        $this->penempatanBatal = PenempatanPKL::create([
            'periode_pkl_id' => $this->periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $this->siswaBatal->id,
            'tanggal_mulai' => now()->subDays(20)->toDateString(),
            'tanggal_selesai' => now()->addDays(40)->toDateString(),
            'status' => 'dibatalkan',
            'mode_kerja' => 'WFO',
            'validasi_lokasi' => true,
        ]);

        $this->penempatanSoftDeleted = PenempatanPKL::create([
            'periode_pkl_id' => $this->periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $siswaDeleted->id,
            'tanggal_mulai' => now()->subDays(20)->toDateString(),
            'tanggal_selesai' => now()->addDays(40)->toDateString(),
            'status' => 'aktif',
            'mode_kerja' => 'WFO',
            'validasi_lokasi' => true,
        ]);
        $this->penempatanSoftDeleted->delete();

        $this->penempatanOtherGuru = PenempatanPKL::create([
            'periode_pkl_id' => $this->periode->id,
            'guru_id' => $this->otherGuru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $this->siswaOtherGuru->id,
            'tanggal_mulai' => now()->subDays(20)->toDateString(),
            'tanggal_selesai' => now()->addDays(40)->toDateString(),
            'status' => 'aktif',
            'mode_kerja' => 'WFO',
            'validasi_lokasi' => true,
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

    public function test_all_8_guru_sidebar_menus_render_and_highlight_active_item(): void
    {
        $today = Carbon::now(config('app.attendance_timezone', config('app.timezone', 'Asia/Jakarta')))->toDateString();

        $absensi = Absensi::create([
            'penempatan_pkl_id' => $this->penempatanAktif->id,
            'tanggal' => $today,
            'jam_masuk' => '07:50:00',
            'status' => AbsensiStatus::HADIR->value,
            'status_validasi' => StatusValidasi::MENUNGGU_VALIDASI->value,
        ]);

        $aktivitas = Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatanAktif->id,
            'tanggal' => $today,
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '12:00:00',
            'judul' => 'Membangun modul API',
            'deskripsi' => 'Menulis endpoint REST API.',
            'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
        ]);

        $penilaian = Penilaian::factory()->create([
            'penempatan_pkl_id' => $this->penempatanAktif->id,
            'status' => 'final',
        ]);

        $menuUrls = [
            ['url' => route('guru.dashboard'), 'href' => route('guru.dashboard'), 'label' => 'Dashboard'],
            ['url' => route('guru.absensi.index'), 'href' => route('guru.absensi.index'), 'label' => 'Absensi Siswa'],
            ['url' => route('guru.absensi.show', $absensi->id), 'href' => route('guru.absensi.index'), 'label' => 'Absensi Siswa'],
            ['url' => route('guru.penempatan-pkl.index'), 'href' => route('guru.penempatan-pkl.index'), 'label' => 'Lokasi WFO/WFH'],
            ['url' => route('guru.penempatan-pkl.location.edit', $this->penempatanAktif->id), 'href' => route('guru.penempatan-pkl.index'), 'label' => 'Lokasi WFO/WFH'],
            ['url' => route('guru.aktivitas.index'), 'href' => route('guru.aktivitas.index'), 'label' => 'Aktivitas Siswa'],
            ['url' => route('guru.aktivitas.show', $aktivitas->id), 'href' => route('guru.aktivitas.index'), 'label' => 'Aktivitas Siswa'],
            ['url' => route('guru.rekap-bulanan.index'), 'href' => route('guru.rekap-bulanan.index'), 'label' => 'Rekap Bulanan'],
            ['url' => route('guru.penilaian.index'), 'href' => route('guru.penilaian.index'), 'label' => 'Penilaian'],
            ['url' => route('guru.penilaian.show', $penilaian->id), 'href' => route('guru.penilaian.index'), 'label' => 'Penilaian'],
            ['url' => route('guru.laporan.index'), 'href' => route('guru.laporan.index'), 'label' => 'Laporan PKL'],
            ['url' => route('guru.laporan.siswa'), 'href' => route('guru.laporan.index'), 'label' => 'Laporan PKL'],
            ['url' => route('guru.laporan.absensi'), 'href' => route('guru.laporan.index'), 'label' => 'Laporan PKL'],
            ['url' => route('guru.laporan.aktivitas'), 'href' => route('guru.laporan.index'), 'label' => 'Laporan PKL'],
            ['url' => route('guru.laporan.penilaian'), 'href' => route('guru.laporan.index'), 'label' => 'Laporan PKL'],
            ['url' => route('account.index'), 'href' => route('account.index'), 'label' => 'Pengaturan Akun'],
        ];

        $allLabels = [
            'Dashboard',
            'Absensi Siswa',
            'Lokasi WFO/WFH',
            'Aktivitas Siswa',
            'Rekap Bulanan',
            'Penilaian',
            'Laporan PKL',
            'Pengaturan Akun',
        ];

        foreach ($menuUrls as $case) {
            $response = $this->actingAs($this->guruUser)->get($case['url']);
            $response->assertOk();

            $html = $response->getContent();
            foreach ($allLabels as $sidebarLabel) {
                $this->assertStringContainsString($sidebarLabel, $html);
            }

            $escapedHref = preg_quote($case['href'], '/');
            $pattern = '/<a\s+href="' . $escapedHref . '"[^>]*sidebar-nav-item-active[^>]*>/s';
            $this->assertMatchesRegularExpression(
                $pattern,
                $html,
                "Expected sidebar link [{$case['label']}] ({$case['href']}) to be active on URL [{$case['url']}]."
            );
        }
    }

    public function test_guru_dashboard_counts_valid_today_attendance_and_excludes_alpha_ditolak_and_dibatalkan(): void
    {
        $tz = config('app.attendance_timezone', config('app.timezone', 'Asia/Jakarta'));
        $today = Carbon::now($tz)->toDateString();
        $yesterday = Carbon::now($tz)->subDay()->toDateString();

        // 1 valid attendance today on active placement (should be counted)
        Absensi::create([
            'penempatan_pkl_id' => $this->penempatanAktif->id,
            'tanggal' => $today,
            'jam_masuk' => '07:55:00',
            'status' => AbsensiStatus::HADIR->value,
            'status_validasi' => StatusValidasi::DISETUJUI->value,
        ]);

        // Rejected attendance on another active placement for same guru (must NOT count in today attendance)
        $siswa2 = $this->createSiswa('Siswa Ditolak', '20260110');
        $penempatan2 = PenempatanPKL::create([
            'periode_pkl_id' => $this->periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $siswa2->id,
            'tanggal_mulai' => now()->subDays(20)->toDateString(),
            'tanggal_selesai' => now()->addDays(40)->toDateString(),
            'status' => 'aktif',
        ]);
        Absensi::create([
            'penempatan_pkl_id' => $penempatan2->id,
            'tanggal' => $today,
            'jam_masuk' => '07:59:00',
            'status' => AbsensiStatus::HADIR->value,
            'status_validasi' => StatusValidasi::DITOLAK->value,
        ]);

        // Alpha attendance today on a 3rd active student (must NOT count in Absensi Hari Ini)
        $siswa3 = $this->createSiswa('Siswa Alpha', '20260111');
        $penempatan3 = PenempatanPKL::create([
            'periode_pkl_id' => $this->periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $siswa3->id,
            'tanggal_mulai' => now()->subDays(20)->toDateString(),
            'tanggal_selesai' => now()->addDays(40)->toDateString(),
            'status' => 'aktif',
        ]);
        Absensi::create([
            'penempatan_pkl_id' => $penempatan3->id,
            'tanggal' => $today,
            'status' => AbsensiStatus::ALPHA->value,
            'status_validasi' => StatusValidasi::DISETUJUI->value,
        ]);

        // Canceled placement attendance & aktivitas (must NOT count)
        Absensi::create([
            'penempatan_pkl_id' => $this->penempatanBatal->id,
            'tanggal' => $today,
            'jam_masuk' => '07:45:00',
            'status' => AbsensiStatus::HADIR->value,
            'status_validasi' => StatusValidasi::DISETUJUI->value,
        ]);
        Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatanBatal->id,
            'tanggal' => $today,
            'judul' => 'Aktivitas Batal',
            'deskripsi' => 'Tidak boleh dihitung',
            'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
        ]);

        // Pending activity on active placement + yesterday valid attendance
        Absensi::create([
            'penempatan_pkl_id' => $this->penempatanAktif->id,
            'tanggal' => $yesterday,
            'jam_masuk' => '08:00:00',
            'status' => AbsensiStatus::HADIR->value,
            'status_validasi' => StatusValidasi::DISETUJUI->value,
        ]);
        Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatanAktif->id,
            'tanggal' => $today,
            'judul' => 'Aktivitas Aktif Pending',
            'deskripsi' => 'Harus dihitung 1',
            'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
        ]);

        $response = $this->actingAs($this->guruUser)->get(route('guru.dashboard'));

        $response->assertOk();
        $response->assertViewHas('stats', function (array $stats): bool {
            return $stats['absensi_hari_ini'] === 1
                && $stats['aktivitas_menunggu_validasi'] === 1;
        });
        $response->assertViewHas('charts', function (array $charts): bool {
            $statusMap = $charts['status_aktivitas'];

            return ($statusMap['Menunggu'] ?? 0) === 1;
        });
        $response->assertSee('lg:grid-cols-2');
    }

    public function test_guru_absensi_siswa_filters_authorizes_and_syncs_validation(): void
    {
        $tz = config('app.attendance_timezone', config('app.timezone', 'Asia/Jakarta'));
        $today = Carbon::now($tz)->toDateString();

        $absensiAktif = Absensi::create([
            'penempatan_pkl_id' => $this->penempatanAktif->id,
            'tanggal' => $today,
            'jam_masuk' => '08:10:00',
            'status' => AbsensiStatus::TERLAMBAT->value,
            'status_validasi' => StatusValidasi::MENUNGGU_VALIDASI->value,
        ]);
        $absensiBatal = Absensi::create([
            'penempatan_pkl_id' => $this->penempatanBatal->id,
            'tanggal' => $today,
            'jam_masuk' => '07:50:00',
            'status' => AbsensiStatus::HADIR->value,
        ]);
        $absensiOtherGuru = Absensi::create([
            'penempatan_pkl_id' => $this->penempatanOtherGuru->id,
            'tanggal' => $today,
            'jam_masuk' => '07:50:00',
            'status' => AbsensiStatus::HADIR->value,
        ]);

        $indexResponse = $this->actingAs($this->guruUser)->get(route('guru.absensi.index', [
            'search' => 'Rina',
            'status' => 'terlambat',
            'tanggal' => $today,
            'periode_id' => $this->periode->id,
        ]));
        $indexResponse->assertOk();
        $indexResponse->assertSee('Rina Siswa Aktif');
        $indexResponse->assertDontSee('Bima Siswa Batal');
        $indexResponse->assertDontSee('Sari Siswa Guru Lain');

        $this->actingAs($this->guruUser)->get(route('guru.absensi.show', $absensiAktif->id))->assertOk();
        $this->actingAs($this->guruUser)->get(route('guru.absensi.show', $absensiBatal->id))->assertForbidden();
        $this->actingAs($this->guruUser)->get(route('guru.absensi.show', $absensiOtherGuru->id))->assertForbidden();

        $verifyResponse = $this->actingAs($this->guruUser)
            ->post(route('guru.absensi.verify', $absensiAktif->id), [
                'status' => AbsensiStatus::HADIR->value,
                'keterangan' => 'Toleransi kendala transportasi',
            ]);

        $verifyResponse->assertRedirect();
        $verifyResponse->assertSessionHas('success');

        $absensiAktif->refresh();
        $this->assertSame(AbsensiStatus::HADIR->value, $absensiAktif->status);
        $this->assertSame(StatusValidasi::DISETUJUI->value, $absensiAktif->status_validasi);
        $this->assertSame($this->guruUser->id, $absensiAktif->validated_by);
        $this->assertNotNull($absensiAktif->validated_at);

        $this->actingAs($this->guruUser)
            ->post(route('guru.absensi.verify', $absensiBatal->id), [
                'status' => AbsensiStatus::HADIR->value,
            ])
            ->assertForbidden();
    }

    public function test_guru_lokasi_wfo_wfh_filters_excludes_deleted_and_dibatalkan_and_updates_mode(): void
    {
        $indexResponse = $this->actingAs($this->guruUser)->get(route('guru.penempatan-pkl.index'));
        $indexResponse->assertOk();
        $indexResponse->assertSee('Rina Siswa Aktif');
        $indexResponse->assertDontSee('Dodi Siswa Terhapus');
        $indexResponse->assertDontSee('Bima Siswa Batal');
        $indexResponse->assertDontSee('Sari Siswa Guru Lain');

        $searchResponse = $this->actingAs($this->guruUser)->get(route('guru.penempatan-pkl.index', [
            'search' => '20260101',
            'status' => 'aktif',
        ]));
        $searchResponse->assertOk();
        $searchResponse->assertSee('Rina Siswa Aktif');

        $this->actingAs($this->guruUser)
            ->get(route('guru.penempatan-pkl.location.edit', $this->penempatanAktif->id))
            ->assertOk();
        $this->actingAs($this->guruUser)
            ->get(route('guru.penempatan-pkl.location.edit', $this->penempatanBatal->id))
            ->assertForbidden();
        $this->actingAs($this->guruUser)
            ->get(route('guru.penempatan-pkl.location.edit', $this->penempatanOtherGuru->id))
            ->assertForbidden();

        $updateResponse = $this->actingAs($this->guruUser)
            ->put(route('guru.penempatan-pkl.location.update', $this->penempatanAktif->id), [
                'mode_kerja' => 'WFH',
                'validasi_lokasi' => '1',
                'wfh_latitude' => -6.2100000,
                'wfh_longitude' => 106.8200000,
                'wfh_radius' => 150,
                'wfh_alamat' => 'Rumah Siswa Jl. Melati 5',
                'reason' => 'Siswa bekerja remote selama pemeliharaan server',
            ]);

        $updateResponse->assertRedirect();
        $updateResponse->assertSessionHas('success');

        $this->penempatanAktif->refresh();
        $this->assertSame('WFH', $this->penempatanAktif->mode_kerja);
        $this->assertTrue((bool) $this->penempatanAktif->validasi_lokasi);
        $this->assertSame(150, (int) $this->penempatanAktif->wfh_radius);
        $this->assertSame('Rumah Siswa Jl. Melati 5', $this->penempatanAktif->wfh_alamat);

        $this->actingAs($this->guruUser)
            ->put(route('guru.penempatan-pkl.location.update', $this->penempatanBatal->id), [
                'mode_kerja' => 'WFO',
                'validasi_lokasi' => '1',
                'reason' => 'Test blocked update',
            ])
            ->assertForbidden();
    }

    public function test_guru_aktivitas_siswa_lists_filters_and_authorizes(): void
    {
        $today = now()->toDateString();

        $aktAktif = Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatanAktif->id,
            'tanggal' => $today,
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '16:00:00',
            'judul' => 'Integrasi Payment Gateway',
            'deskripsi' => 'Testing webhook sandbox.',
            'status' => AktivitasStatus::DISETUJUI->value,
            'approved_by' => $this->guruUser->id,
            'approved_at' => now(),
        ]);

        $aktBatal = Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatanBatal->id,
            'tanggal' => $today,
            'judul' => 'Aktivitas Penempatan Batal',
            'deskripsi' => 'Harus terfilter.',
            'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
        ]);

        $aktOther = Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatanOtherGuru->id,
            'tanggal' => $today,
            'judul' => 'Aktivitas Guru Lain',
            'deskripsi' => 'Tidak boleh muncul.',
            'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
        ]);

        $indexResponse = $this->actingAs($this->guruUser)->get(route('guru.aktivitas.index', [
            'search' => 'Payment',
            'status' => 'disetujui',
            'periode_id' => $this->periode->id,
        ]));
        $indexResponse->assertOk();
        $indexResponse->assertSee('Integrasi Payment Gateway');
        $indexResponse->assertDontSee('Aktivitas Penempatan Batal');
        $indexResponse->assertDontSee('Aktivitas Guru Lain');

        $showResponse = $this->actingAs($this->guruUser)->get(route('guru.aktivitas.show', $aktAktif->id));
        $showResponse->assertOk();
        $showResponse->assertSee('Integrasi Payment Gateway');

        $this->actingAs($this->guruUser)->get(route('guru.aktivitas.show', $aktBatal->id))->assertForbidden();
        $this->actingAs($this->guruUser)->get(route('guru.aktivitas.show', $aktOther->id))->assertForbidden();
    }

    public function test_guru_laporan_pkl_all_4_tampilkan_laporan_views_and_exports_work(): void
    {
        $today = now()->toDateString();

        Absensi::create([
            'penempatan_pkl_id' => $this->penempatanAktif->id,
            'tanggal' => $today,
            'jam_masuk' => '07:55:00',
            'jam_pulang' => '17:00:00',
            'status' => AbsensiStatus::HADIR->value,
            'status_validasi' => StatusValidasi::DISETUJUI->value,
        ]);

        Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatanAktif->id,
            'tanggal' => $today,
            'jam_mulai' => '09:00:00',
            'jam_selesai' => '11:30:00',
            'judul' => 'Membuat Laporan Keuangan PKL',
            'deskripsi' => 'Menyusun neraca sederhana.',
            'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
        ]);

        Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatanBatal->id,
            'tanggal' => $today,
            'jam_mulai' => '09:00:00',
            'jam_selesai' => '11:30:00',
            'judul' => 'Jurnal Batal Terlarang',
            'deskripsi' => 'Tidak boleh tampil.',
            'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
        ]);

        Penilaian::factory()->create([
            'penempatan_pkl_id' => $this->penempatanAktif->id,
            'status' => 'final',
            'nilai_akhir' => 90,
            'predikat' => 'A',
        ]);

        // 1. Hub page
        $hub = $this->actingAs($this->guruUser)->get(route('guru.laporan.index'));
        $hub->assertOk();
        $hub->assertSee('Tampilkan Laporan');

        // 2. Siswa Bimbingan (+ periodePKL, jurusan->kode, per_page clamping, & exports)
        $siswaReport = $this->actingAs($this->guruUser)->get(route('guru.laporan.siswa', [
            'per_page' => 0,
            'periode_id' => $this->periode->id,
        ]));
        $siswaReport->assertOk();
        $siswaReport->assertSee('Rina Siswa Aktif');
        $siswaReport->assertSee('Periode Genap 2026');
        $siswaReport->assertSee('RPL');
        $siswaReport->assertDontSee('Sari Siswa Guru Lain');

        $this->actingAs($this->guruUser)->get(route('guru.laporan.siswa.export.excel'))->assertOk();
        $this->actingAs($this->guruUser)->get(route('guru.laporan.siswa.export.pdf'))->assertOk();

        // 3. Kehadiran Siswa (+ per_page clamping & exports)
        $absensiReport = $this->actingAs($this->guruUser)->get(route('guru.laporan.absensi', [
            'per_page' => 0,
            'status' => AbsensiStatus::HADIR->value,
        ]));
        $absensiReport->assertOk();
        $absensiReport->assertSee('Rina Siswa Aktif');
        $absensiReport->assertSee('RPL');

        $this->actingAs($this->guruUser)->get(route('guru.laporan.absensi.export.excel'))->assertOk();
        $this->actingAs($this->guruUser)->get(route('guru.laporan.absensi.export.pdf'))->assertOk();

        // 4. Jurnal & Aktivitas (canonical + legacy alias status filters & exports)
        $aktCanonical = $this->actingAs($this->guruUser)->get(route('guru.laporan.aktivitas', [
            'status' => 'menunggu_validasi',
            'per_page' => 0,
        ]));
        $aktCanonical->assertOk();
        $aktCanonical->assertSee('Membuat Laporan Keuangan PKL');
        $aktCanonical->assertSee('Menunggu Validasi');
        $aktCanonical->assertDontSee('Jurnal Batal Terlarang');

        $aktAlias = $this->actingAs($this->guruUser)->get(route('guru.laporan.aktivitas', [
            'status' => 'pending',
        ]));
        $aktAlias->assertOk();
        $aktAlias->assertSee('Membuat Laporan Keuangan PKL');

        $this->actingAs($this->guruUser)->get(route('guru.laporan.aktivitas.export.excel', [
            'status' => 'pending',
        ]))->assertOk();
        $this->actingAs($this->guruUser)->get(route('guru.laporan.aktivitas.export.pdf', [
            'status' => 'pending',
        ]))->assertOk();

        // 5. Hasil Penilaian
        $penilaianReport = $this->actingAs($this->guruUser)->get(route('guru.laporan.penilaian'));
        $penilaianReport->assertOk();
        $penilaianReport->assertSee('Rina Siswa Aktif');
        $penilaianReport->assertSee('90');
    }

    public function test_guru_pengaturan_akun_loads_and_updates_profile_info(): void
    {
        $index = $this->actingAs($this->guruUser)->get(route('account.index'));
        $index->assertOk();
        $index->assertSee('Budi Pembimbing');
        $index->assertSee('198501012010011001');

        $update = $this->actingAs($this->guruUser)->patch(route('account.update-info'), [
            'name' => 'Budi Pembimbing M.Pd.',
            'phone' => '089876543210',
            'department' => 'Rekayasa Perangkat Lunak',
            'address' => 'Jl. Pendidikan No. 99',
            'gender' => 'L',
            'birth_date' => '1985-01-01',
        ]);

        $update->assertRedirect();
        $update->assertSessionHas('success');

        $this->guruUser->refresh();
        $this->assertSame('Budi Pembimbing M.Pd.', $this->guruUser->name);
        $this->assertSame('089876543210', $this->guruUser->phone);
        $this->assertSame('Rekayasa Perangkat Lunak', $this->guruUser->department);
        $this->assertSame('Jl. Pendidikan No. 99', $this->guruUser->address);
    }
}
