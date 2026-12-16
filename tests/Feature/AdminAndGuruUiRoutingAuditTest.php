<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AktivitasStatus;
use App\Enums\UserRole;
use App\Models\Aktivitas;
use App\Models\Dudi;
use App\Models\Guru;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\PenempatanPKL;
use App\Models\PeriodePKL;
use App\Models\Siswa;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAndGuruUiRoutingAuditTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;
    private User $guruUser;
    private Guru $guru;
    private Dudi $dudi;
    private PeriodePKL $periode;
    private Jurusan $jurusan;
    private Kelas $kelas;
    private Siswa $siswa;
    private PenempatanPKL $penempatan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);

        $this->adminUser = User::factory()->create();
        $this->adminUser->assignRole(UserRole::SUPER_ADMIN->value);

        $this->guruUser = User::factory()->create(['name' => 'Budi Guru']);
        $this->guruUser->assignRole(UserRole::GURU->value);

        $this->guru = Guru::create([
            'user_id' => $this->guruUser->id,
            'nip' => '198001012005011001',
            'nama' => 'Budi Guru',
            'jenis_kelamin' => 'L',
            'no_hp' => '081234567890',
            'email' => $this->guruUser->email,
        ]);

        $dudiUser = User::factory()->create(['name' => 'PT Maju Jaya']);
        $dudiUser->assignRole(UserRole::DUDI->value);

        $this->dudi = Dudi::create([
            'user_id' => $dudiUser->id,
            'nama_perusahaan' => 'PT Maju Jaya',
            'bidang_usaha' => 'Teknologi Informasi',
            'alamat' => 'Jl. Sudirman No. 1',
            'no_telp' => '024123456',
            'nama_pic' => 'Pak PIC',
            'no_hp_pic' => '081234567891',
            'email' => $dudiUser->email,
            'kuota' => 5,
            'is_active' => true,
        ]);

        $this->periode = PeriodePKL::create([
            'nama' => 'Periode 2026',
            'tahun_ajaran' => '2026/2027',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-31',
            'is_active' => true,
        ]);

        $this->jurusan = Jurusan::create([
            'kode' => 'RPL',
            'nama' => 'Rekayasa Perangkat Lunak',
            'is_active' => true,
        ]);

        $this->kelas = Kelas::create([
            'jurusan_id' => $this->jurusan->id,
            'nama' => 'XII RPL 1',
            'tingkat' => 12,
            'tahun_ajaran' => '2026/2027',
        ]);

        $siswaUser = User::factory()->create(['name' => 'Andi Siswa']);
        $siswaUser->assignRole(UserRole::SISWA->value);

        $this->siswa = Siswa::create([
            'user_id' => $siswaUser->id,
            'nis' => '2024001',
            'nama' => 'Andi Siswa',
            'class_id' => $this->kelas->id,
            'jenis_kelamin' => 'L',
            'no_hp' => '081234567892',
            'email' => $siswaUser->email,
        ]);

        $this->penempatan = PenempatanPKL::create([
            'siswa_id' => $this->siswa->id,
            'dudi_id' => $this->dudi->id,
            'guru_id' => $this->guru->id,
            'periode_pkl_id' => $this->periode->id,
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);
    }

    public function test_admin_sidebar_and_core_routes_render_without_errors(): void
    {
        $routes = [
            'admin.dashboard',
            'admin.guru.index',
            'admin.siswa.index',
            'admin.dudi.index',
            'admin.jurusan.index',
            'admin.kelas.index',
            'admin.periode-pkl.index',
            'admin.penempatan-pkl.index',
            'admin.penempatan-pkl.create',
            'admin.absensi.index',
            'admin.aktivitas.index',
            'admin.penilaian.index',
            'admin.kelengkapan.index',
            'admin.laporan.index',
            'admin.whatsapp.index',
            'admin.sipintu-sync.index',
            'admin.sipintu-classroom-mapping.index',
            'account.index',
        ];

        foreach ($routes as $routeName) {
            $response = $this->actingAs($this->adminUser)->get(route($routeName));
            $response->assertOk();
        }

        $dashboard = $this->actingAs($this->adminUser)->get(route('admin.dashboard'));
        $dashboard->assertSee('Kelengkapan Data')
            ->assertSee('Laporan PKL')
            ->assertSee('WhatsApp Gateway');
    }

    public function test_admin_penempatan_has_searchable_guru_and_dudi_inputs_and_dudi_empty_colspan(): void
    {
        $createResponse = $this->actingAs($this->adminUser)->get(route('admin.penempatan-pkl.create'));
        $createResponse->assertOk()
            ->assertSee('Cari nama DUDI...')
            ->assertSee('Cari nama atau NIP guru...');

        $indexResponse = $this->actingAs($this->adminUser)->get(route('admin.penempatan-pkl.index'));
        $indexResponse->assertOk()
            ->assertSee('Filter daftar DUDI')
            ->assertSee('Filter daftar Guru');

        $emptyDudi = $this->actingAs($this->adminUser)->get(route('admin.dudi.index', ['search' => 'TIDAK_ADA_DUDI_XYZ']));
        $emptyDudi->assertOk()
            ->assertSee('colspan="8"', false);
    }

    public function test_admin_aktivitas_renders_compact_action_dropdown(): void
    {
        Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-10',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '16:00:00',
            'judul' => 'Implementasi API Monitoring',
            'deskripsi' => 'Mengerjakan endpoint monitoring.',
            'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
        ]);

        $response = $this->actingAs($this->adminUser)->get(route('admin.aktivitas.index'));
        $response->assertOk()
            ->assertSee('Implementasi API Monitoring')
            ->assertSee('Detail')
            ->assertSee('Aksi')
            ->assertSee('Setujui')
            ->assertSee('Tolak')
            ->assertSee('Edit')
            ->assertSee('Hapus');
    }

    public function test_guru_sidebar_detail_and_rekap_routes_render_cleanly_with_complete_profile_data(): void
    {
        $aktivitas = Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-10',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '16:00:00',
            'judul' => 'Testing UI Guru',
            'deskripsi' => 'Memeriksa tampilan detail aktivitas.',
            'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
        ]);

        $routes = [
            'guru.dashboard',
            'guru.absensi.index',
            'guru.penempatan-pkl.index',
            'guru.aktivitas.index',
            'guru.rekap-bulanan.index',
            'guru.penilaian.index',
            'guru.laporan.index',
            'guru.laporan.siswa',
            'guru.laporan.absensi',
            'guru.laporan.aktivitas',
            'guru.laporan.penilaian',
            'account.index',
        ];

        foreach ($routes as $routeName) {
            $this->actingAs($this->guruUser)->get(route($routeName))->assertOk();
        }

        $rekap = $this->actingAs($this->guruUser)->get(route('guru.rekap-bulanan.index', [
            'siswa_id' => $this->siswa->id,
            'bulan' => 12,
            'tahun' => 2026,
        ]));
        $rekap->assertOk()
            ->assertSee('Andi Siswa')
            ->assertSee('XII RPL 1')
            ->assertSee('PT Maju Jaya')
            ->assertSee('Periode 2026');

        $detail = $this->actingAs($this->guruUser)->get(route('guru.aktivitas.show', $aktivitas->id));
        $detail->assertOk()
            ->assertSee('Testing UI Guru')
            ->assertSee('08:00')
            ->assertSee('16:00');
    }
}
