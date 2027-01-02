<?php

declare(strict_types=1);

use App\Models\Absensi;
use App\Models\AbsensiReconciliation;
use App\Models\Aktivitas;
use App\Models\AuditLog;
use App\Models\Dudi;
use App\Models\Guru;
use App\Models\HariLibur;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\PenempatanPKL;
use App\Models\PengajuanKetidakhadiran;
use App\Models\Penilaian;
use App\Models\PeriodePKL;
use App\Models\Siswa;
use App\Models\User;
use App\Services\Interfaces\DashboardServiceInterface;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    foreach (['Super Admin', 'Guru', 'DUDI', 'Siswa'] as $roleName) {
        Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
    }

    Carbon::setTestNow(Carbon::create(2027, 1, 2, 10, 0, 0, 'Asia/Jakarta'));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function seedArchiveFixture(): array
{
    $jurusan = Jurusan::create(['kode' => 'RPL', 'nama' => 'RPL', 'is_active' => true]);
    $kelas = Kelas::create(['nama' => 'XII RPL 1', 'jurusan_id' => $jurusan->id, 'tingkat' => 12, 'tahun_ajaran' => '2026/2027']);
    $periode = PeriodePKL::create([
        'nama' => 'PKL 2026/2027',
        'tahun_ajaran' => '2026/2027',
        'tanggal_mulai' => '2026-12-01',
        'tanggal_selesai' => '2027-03-31',
        'status' => 'Aktif',
    ]);

    $adminUser = User::factory()->create();
    $adminUser->assignRole('Super Admin');

    $guruUser1 = User::factory()->create(['name' => 'Guru Satu']);
    $guruUser1->assignRole('Guru');
    $guru1 = Guru::create(['user_id' => $guruUser1->id, 'nip' => '19800101', 'nama' => 'Guru Satu']);

    $guruUser2 = User::factory()->create(['name' => 'Guru Dua']);
    $guruUser2->assignRole('Guru');
    $guru2 = Guru::create(['user_id' => $guruUser2->id, 'nip' => '19800102', 'nama' => 'Guru Dua']);

    $dudiUser1 = User::factory()->create(['name' => 'DUDI Satu']);
    $dudiUser1->assignRole('DUDI');
    $dudi1 = Dudi::create([
        'user_id' => $dudiUser1->id,
        'nama_perusahaan' => 'PT Maju Jaya',
        'alamat' => 'Semarang',
        'jam_masuk' => '08:00:00',
        'jam_pulang' => '17:00:00',
        'toleransi_keterlambatan' => 15,
    ]);

    $dudiUser2 = User::factory()->create(['name' => 'DUDI Dua']);
    $dudiUser2->assignRole('DUDI');
    $dudi2 = Dudi::create([
        'user_id' => $dudiUser2->id,
        'nama_perusahaan' => 'CV Karya Mandiri',
        'alamat' => 'Semarang',
        'jam_masuk' => '08:00:00',
        'jam_pulang' => '17:00:00',
        'toleransi_keterlambatan' => 15,
    ]);

    $siswaUser1 = User::factory()->create(['name' => 'Budi Santoso']);
    $siswaUser1->assignRole('Siswa');
    $siswa1 = Siswa::create([
        'user_id' => $siswaUser1->id,
        'class_id' => $kelas->id,
        'nis' => '10001',
        'nama' => 'Budi Santoso',
    ]);

    $siswaUser2 = User::factory()->create(['name' => 'Siti Aminah']);
    $siswaUser2->assignRole('Siswa');
    $siswa2 = Siswa::create([
        'user_id' => $siswaUser2->id,
        'class_id' => $kelas->id,
        'nis' => '10002',
        'nama' => 'Siti Aminah',
    ]);

    $penempatan1 = PenempatanPKL::create([
        'siswa_id' => $siswa1->id,
        'dudi_id' => $dudi1->id,
        'guru_id' => $guru1->id,
        'periode_pkl_id' => $periode->id,
        'tanggal_mulai' => '2026-12-01',
        'tanggal_selesai' => '2027-03-31',
        'status' => 'aktif',
    ]);

    $penempatan2 = PenempatanPKL::create([
        'siswa_id' => $siswa2->id,
        'dudi_id' => $dudi2->id,
        'guru_id' => $guru2->id,
        'periode_pkl_id' => $periode->id,
        'tanggal_mulai' => '2026-12-01',
        'tanggal_selesai' => '2027-03-31',
        'status' => 'aktif',
    ]);

    // December 2026 attendance & activity for penempatan1
    Absensi::create([
        'penempatan_pkl_id' => $penempatan1->id,
        'tanggal' => '2026-12-15',
        'jam_masuk' => '2026-12-15 08:25:00',
        'jam_keluar' => '2026-12-15 17:00:00',
        'status' => 'terlambat',
        'status_validasi' => 'disetujui',
    ]);
    Absensi::create([
        'penempatan_pkl_id' => $penempatan1->id,
        'tanggal' => '2026-12-16',
        'status' => 'alpha',
        'status_validasi' => 'menunggu',
    ]);
    PengajuanKetidakhadiran::create([
        'penempatan_pkl_id' => $penempatan1->id,
        'tanggal' => '2026-12-17',
        'jenis' => 'izin',
        'alasan' => 'Keperluan keluarga',
        'status' => 'disetujui',
    ]);
    Aktivitas::create([
        'penempatan_pkl_id' => $penempatan1->id,
        'tanggal' => '2026-12-15',
        'judul' => 'Implementasi Modul Arsip',
        'deskripsi' => 'Membuat query arsip bulanan.',
        'foto_kegiatan' => 'aktivitas/dec-15.jpg',
        'status' => 'disetujui',
    ]);

    // January 2027 (active month) activity for penempatan1
    Aktivitas::create([
        'penempatan_pkl_id' => $penempatan1->id,
        'tanggal' => '2027-01-02',
        'judul' => 'Aktivitas Januari',
        'deskripsi' => 'Kegiatan di bulan aktif.',
        'status' => 'menunggu_validasi',
    ]);

    // Valid final grade preserved across month transition
    $penilaian1 = Penilaian::create([
        'penempatan_pkl_id' => $penempatan1->id,
        'dinilai_oleh' => $dudiUser1->id,
        'nilai_kehadiran' => 92,
        'nilai_kerjasama' => 90,
        'nilai_komunikasi' => 88,
        'nilai_problem_solving' => 89,
        'nilai_inisiatif' => 90,
        'nilai_teknis' => 91,
        'nilai_akhir' => 90.2,
        'predikat' => 'A',
        'status' => 'final',
    ]);

    return compact(
        'adminUser',
        'guruUser1',
        'guruUser2',
        'dudiUser1',
        'dudiUser2',
        'siswaUser1',
        'siswaUser2',
        'dudi1',
        'dudi2',
        'penempatan1',
        'penempatan2',
        'penilaian1',
    );
}

test('dashboard utama hanya menghitung periode bulan aktif tanpa menghapus data atau nilai valid', function (): void {
    $fx = seedArchiveFixture();
    $dashboardService = app(DashboardServiceInterface::class);

    // Active month is January 2027: only 1 menunggu_validasi activity in Jan 2027
    $adminMonitoring = $dashboardService->getSuperAdminMonitoring();
    expect($adminMonitoring['aktivitas_menunggu_validasi'])->toBe(1);

    // Siswa dashboard shows Jan 2027 activity count (1), NOT Dec 2026 + Jan 2027 (2),
    // while keeping valid Penilaian intact
    $siswaStats = $dashboardService->getSiswaStats($fx['penempatan1']->siswa_id);
    expect($siswaStats['totalAktivitas'])->toBe(1);
    expect((float) $siswaStats['penempatan']->penilaian->nilai_akhir)->toBe(90.2);

    // December 2026 records remain untouched in database
    expect(Absensi::where('penempatan_pkl_id', $fx['penempatan1']->id)->whereMonth('tanggal', 12)->count())->toBe(2);
});

test('halaman arsip dan detail arsip menampilkan filter bulan tahun siswa dudi serta data lengkap Desember 2026', function (): void {
    $fx = seedArchiveFixture();

    $response = $this->actingAs($fx['adminUser'])
        ->get(route('admin.arsip-bulanan.index', [
            'bulan' => 12,
            'tahun' => 2026,
            'dudi_id' => $fx['dudi1']->id,
            'search' => 'Budi',
        ]));

    $response->assertOk()
        ->assertSee('Arsip Periode Desember 2026')
        ->assertSee('Budi Santoso')
        ->assertSee('PT Maju Jaya')
        ->assertDontSee('Siti Aminah');

    $detailResponse = $this->actingAs($fx['adminUser'])
        ->get(route('admin.arsip-bulanan.show', [
            'penempatan' => $fx['penempatan1']->id,
            'bulan' => 12,
            'tahun' => 2026,
        ]));

    $detailResponse->assertOk()
        ->assertSee('Budi Santoso')
        ->assertSee('Implementasi Modul Arsip')
        ->assertSee('Keperluan keluarga')
        ->assertSee('90.2');
});

test('data Desember 2026 di arsip tetap dapat diaudit dan dikoreksi melalui alur rekonsiliasi dengan riwayat terjaga', function (): void {
    $fx = seedArchiveFixture();

    HariLibur::create([
        'nama' => 'Libur Khusus Desember',
        'tanggal' => '2026-12-16',
        'keterangan' => 'Libur Khusus Desember',
        'kategori' => 'libur_sekolah',
        'created_by' => $fx['adminUser']->id,
    ]);

    // DUDI submits correction for Dec 16, 2026
    $this->actingAs($fx['dudiUser1'])
        ->post(route('dudi.rekonsiliasi.submit'), [
            'penempatan_pkl_id' => $fx['penempatan1']->id,
            'tanggal' => '2026-12-16',
            'bulan' => 12,
            'tahun' => 2026,
            'proposed_action' => 'tandai_libur_dikecualikan',
            'alasan' => 'Konfirmasi dari arsip Desember 2026 bahwa 16 Des adalah hari libur.',
        ])
        ->assertRedirect();

    $recon = AbsensiReconciliation::where('penempatan_pkl_id', $fx['penempatan1']->id)
        ->whereDate('tanggal', '2026-12-16')
        ->firstOrFail();

    // Guru validates proposal
    $this->actingAs($fx['guruUser1'])
        ->post(route('guru.rekonsiliasi.validate', $recon->id), [
            'decision' => 'approve',
            'catatan_approval' => 'Terverifikasi sesuai arsip Desember 2026.',
        ])
        ->assertRedirect();

    // Archive detail reflects verified reconciliation and audit history
    $this->actingAs($fx['guruUser1'])
        ->get(route('guru.arsip-bulanan.show', [
            'penempatan' => $fx['penempatan1']->id,
            'bulan' => 12,
            'tahun' => 2026,
        ]))
        ->assertOk()
        ->assertSee('Konfirmasi dari arsip Desember 2026 bahwa 16 Des adalah hari libur.')
        ->assertSee('Terverifikasi');

    expect(AuditLog::where('table_name', 'absensi_reconciliations')->where('record_id', $recon->id)->count())
        ->toBeGreaterThanOrEqual(1);
});

test('RBAC ketat membatasi akses arsip per role dan menolak akses lintas kepemilikan dengan 403', function (): void {
    $fx = seedArchiveFixture();

    // Guru 1 index only shows Guru 1's student, not Guru 2's student
    $this->actingAs($fx['guruUser1'])
        ->get(route('guru.arsip-bulanan.index', ['bulan' => 12, 'tahun' => 2026]))
        ->assertOk()
        ->assertSee('Budi Santoso')
        ->assertDontSee('Siti Aminah');

    // DUDI 1 index only shows DUDI 1's student, not DUDI 2's student
    $this->actingAs($fx['dudiUser1'])
        ->get(route('dudi.arsip-bulanan.index', ['bulan' => 12, 'tahun' => 2026]))
        ->assertOk()
        ->assertSee('Budi Santoso')
        ->assertDontSee('Siti Aminah');

    // Siswa 1 index only shows Siswa 1's own archive
    $this->actingAs($fx['siswaUser1'])
        ->get(route('siswa.arsip-bulanan.index', ['bulan' => 12, 'tahun' => 2026]))
        ->assertOk()
        ->assertSee('Budi Santoso')
        ->assertDontSee('Siti Aminah');

    // Guru 1 cannot access penempatan 2 (Guru 2's student)
    $this->actingAs($fx['guruUser1'])
        ->get(route('guru.arsip-bulanan.show', ['penempatan' => $fx['penempatan2']->id, 'bulan' => 12, 'tahun' => 2026]))
        ->assertForbidden();

    // DUDI 1 cannot access penempatan 2 (DUDI 2's student)
    $this->actingAs($fx['dudiUser1'])
        ->get(route('dudi.arsip-bulanan.show', ['penempatan' => $fx['penempatan2']->id, 'bulan' => 12, 'tahun' => 2026]))
        ->assertForbidden();

    // Siswa 1 cannot access penempatan 2 (Siswa 2)
    $this->actingAs($fx['siswaUser1'])
        ->get(route('siswa.arsip-bulanan.show', ['penempatan' => $fx['penempatan2']->id, 'bulan' => 12, 'tahun' => 2026]))
        ->assertForbidden();

    // Siswa 1 can access own placement archive, and cannot access admin archive route
    $this->actingAs($fx['siswaUser1'])
        ->get(route('siswa.arsip-bulanan.show', ['penempatan' => $fx['penempatan1']->id, 'bulan' => 12, 'tahun' => 2026]))
        ->assertOk()
        ->assertSee('Budi Santoso');

    $this->actingAs($fx['siswaUser1'])
        ->get(route('admin.arsip-bulanan.index'))
        ->assertForbidden();
});
