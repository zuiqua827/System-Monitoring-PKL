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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DudiWeeklyAktivitasValidationTest extends TestCase
{
    use RefreshDatabase;

    private User $dudiUser;
    private Dudi $dudi;
    private User $otherDudiUser;
    private Dudi $otherDudi;
    private Guru $guru;
    private Kelas $kelas;
    private PeriodePKL $periode;

    /** @var list<PenempatanPKL> */
    private array $penempatans = [];
    private PenempatanPKL $penempatanOtherDudi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);

        $this->dudiUser = User::factory()->create(['email_verified_at' => now()]);
        $this->dudiUser->assignRole(UserRole::DUDI->value);
        $this->dudi = Dudi::create([
            'user_id' => $this->dudiUser->id,
            'nama_perusahaan' => 'PT Mitra Utama',
            'jam_masuk' => '08:00:00',
            'jam_pulang' => '17:00:00',
            'status_aktif' => true,
        ]);

        $this->otherDudiUser = User::factory()->create(['email_verified_at' => now()]);
        $this->otherDudiUser->assignRole(UserRole::DUDI->value);
        $this->otherDudi = Dudi::create([
            'user_id' => $this->otherDudiUser->id,
            'nama_perusahaan' => 'PT Mitra Lain',
            'jam_masuk' => '08:00:00',
            'jam_pulang' => '17:00:00',
            'status_aktif' => true,
        ]);

        $guruUser = User::factory()->create(['email_verified_at' => now()]);
        $guruUser->assignRole(UserRole::GURU->value);
        $this->guru = Guru::create([
            'user_id' => $guruUser->id,
            'nip' => '198501012010011001',
            'nama' => 'Pak Guru',
        ]);

        $jurusan = Jurusan::create(['kode' => 'RPL', 'nama' => 'Rekayasa Perangkat Lunak']);
        $this->kelas = Kelas::create([
            'jurusan_id' => $jurusan->id,
            'nama' => 'XII RPL 1',
            'tingkat' => 12,
            'tahun_ajaran' => '2026/2027',
        ]);
        $this->periode = PeriodePKL::create([
            'nama' => 'PKL 2026',
            'tahun_ajaran' => '2026/2027',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'Aktif',
        ]);

        for ($i = 1; $i <= 5; $i++) {
            $u = User::factory()->create(['name' => "Siswa {$i}", 'email_verified_at' => now()]);
            $u->assignRole(UserRole::SISWA->value);
            $s = Siswa::create([
                'user_id' => $u->id,
                'class_id' => $this->kelas->id,
                'nis' => '202600' . $i,
                'nama' => "Siswa {$i}",
            ]);
            $this->penempatans[] = PenempatanPKL::create([
                'periode_pkl_id' => $this->periode->id,
                'guru_id' => $this->guru->id,
                'dudi_id' => $this->dudi->id,
                'siswa_id' => $s->id,
                'tanggal_mulai' => '2026-12-01',
                'tanggal_selesai' => '2026-12-31',
                'status' => 'aktif',
            ]);
        }

        $otherSiswaUser = User::factory()->create(['name' => 'Siswa Luar', 'email_verified_at' => now()]);
        $otherSiswaUser->assignRole(UserRole::SISWA->value);
        $otherSiswa = Siswa::create([
            'user_id' => $otherSiswaUser->id,
            'class_id' => $this->kelas->id,
            'nis' => '2026999',
            'nama' => 'Siswa Luar',
        ]);
        $this->penempatanOtherDudi = PenempatanPKL::create([
            'periode_pkl_id' => $this->periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->otherDudi->id,
            'siswa_id' => $otherSiswa->id,
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);
    }

    public function test_weekly_recap_groups_multiple_students_without_n_plus_one_queries(): void
    {
        // 5 students x 2 activities = 10 activities in week 2026-12-14..2026-12-20
        foreach ($this->penempatans as $idx => $penempatan) {
            Aktivitas::create([
                'penempatan_pkl_id' => $penempatan->id,
                'tanggal' => '2026-12-15',
                'jam_mulai' => '08:00:00',
                'jam_selesai' => '12:00:00',
                'judul' => "Kegiatan Pagi S{$idx}",
                'deskripsi' => 'Implementasi modul',
                'foto_kegiatan' => 'aktivitas/foto_demo.jpg',
                'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
            ]);
            Aktivitas::create([
                'penempatan_pkl_id' => $penempatan->id,
                'tanggal' => '2026-12-16',
                'jam_mulai' => '13:00:00',
                'jam_selesai' => '17:00:00',
                'judul' => "Kegiatan Siang S{$idx}",
                'deskripsi' => 'Pengujian integrasi',
                'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
            ]);
        }

        // Other DUDI activity must NOT appear
        Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatanOtherDudi->id,
            'tanggal' => '2026-12-15',
            'judul' => 'Rahasia DUDI Lain',
            'deskripsi' => 'Tidak boleh tampil',
            'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
        ]);

        // Index tab displays tab link
        $this->actingAs($this->dudiUser)
            ->get(route('dudi.aktivitas.index'))
            ->assertOk()
            ->assertSee('Validasi Massal & Rekap Mingguan', false);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $resp = $this->actingAs($this->dudiUser)->get(route('dudi.aktivitas.weekly', [
            'minggu' => '2026-W51',
        ]));

        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $resp->assertOk()
            ->assertSee('Siswa 1')
            ->assertSee('Siswa 5')
            ->assertSee('Validasi Semua Kegiatan Minggu Ini')
            ->assertSee('foto_demo.jpg')
            ->assertSee('Detail')
            ->assertDontSee('Rahasia DUDI Lain');

        $weeklyData = $resp->viewData('weeklyData');
        $this->assertSame(10, $weeklyData['summary']['total']);
        $this->assertSame(5, $weeklyData['summary']['total_siswa']);

        // Eager loading must keep query count low regardless of 10+ activities across 5 students
        $this->assertLessThan(20, $queryCount, "Expected eager-loaded weekly recap queries < 20, got {$queryCount}");
    }

    public function test_bulk_verify_selected_approve_reject_and_validate_whole_week_respect_dudi_authorization(): void
    {
        Notification::fake();

        $a1 = Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatans[0]->id,
            'tanggal' => '2026-12-15',
            'judul' => 'Tugas Siswa 1',
            'deskripsi' => 'Detail 1',
            'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
        ]);
        $a2 = Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatans[1]->id,
            'tanggal' => '2026-12-16',
            'judul' => 'Tugas Siswa 2',
            'deskripsi' => 'Detail 2',
            'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
        ]);
        $a3NextWeek = Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatans[2]->id,
            'tanggal' => '2026-12-22',
            'judul' => 'Tugas Minggu Depan',
            'deskripsi' => 'Detail 3',
            'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
        ]);
        $otherDudiAktivitas = Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatanOtherDudi->id,
            'tanggal' => '2026-12-15',
            'judul' => 'Tugas DUDI Lain',
            'deskripsi' => 'Detail 4',
            'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
        ]);

        // 1. Cross-DUDI bulk-verify must fail with 403
        $this->actingAs($this->dudiUser)
            ->post(route('dudi.aktivitas.bulk-verify'), [
                '_redirect' => 'weekly',
                'minggu' => '2026-W51',
                'ids' => [$a1->id, $otherDudiAktivitas->id],
                'status' => 'disetujui',
            ])
            ->assertForbidden();

        $this->assertSame(AktivitasStatus::MENUNGGU_VALIDASI->value, $otherDudiAktivitas->fresh()->status);

        // 2. Bulk reject without catatan_reviewer fails validation
        $this->actingAs($this->dudiUser)
            ->post(route('dudi.aktivitas.bulk-verify'), [
                '_redirect' => 'weekly',
                'minggu' => '2026-W51',
                'ids' => [$a1->id],
                'status' => 'ditolak',
                'catatan_reviewer' => '',
            ])
            ->assertSessionHasErrors(['catatan_reviewer']);

        // 3. Bulk reject with catatan updates status, riwayat_penolakan, and notifies student
        $this->actingAs($this->dudiUser)
            ->post(route('dudi.aktivitas.bulk-verify'), [
                '_redirect' => 'weekly',
                'minggu' => '2026-W51',
                'ids' => [$a1->id],
                'status' => 'ditolak',
                'catatan_reviewer' => 'Foto belum jelas',
            ])
            ->assertRedirect(route('dudi.aktivitas.weekly', ['minggu' => '2026-W51']))
            ->assertSessionHas('success', '1 aktivitas berhasil ditolak.');

        $a1->refresh();
        $this->assertSame(AktivitasStatus::DITOLAK->value, $a1->status);
        $this->assertSame('Foto belum jelas', $a1->rejected_reason);
        $this->assertNotEmpty($a1->riwayat_penolakan);

        // 4. Quick button "Validasi Semua Kegiatan Minggu Ini" only approves pending activities in week 2026-W51 for this DUDI
        $this->actingAs($this->dudiUser)
            ->post(route('dudi.aktivitas.bulk-verify-week'), [
                'week_start' => '2026-12-14',
                'week_end' => '2026-12-20',
                'minggu' => '2026-W51',
                'status' => 'disetujui',
            ])
            ->assertRedirect(route('dudi.aktivitas.weekly', ['minggu' => '2026-W51']))
            ->assertSessionHas('success', '1 aktivitas minggu ini berhasil disetujui.');

        $this->assertSame(AktivitasStatus::DISETUJUI->value, $a2->fresh()->status);
        $this->assertSame($this->dudiUser->id, $a2->fresh()->approved_by);
        // Next week and other DUDI remain untouched
        $this->assertSame(AktivitasStatus::MENUNGGU_VALIDASI->value, $a3NextWeek->fresh()->status);
        $this->assertSame(AktivitasStatus::MENUNGGU_VALIDASI->value, $otherDudiAktivitas->fresh()->status);
    }
}
