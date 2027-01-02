<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Absensi;
use App\Models\AuditLog;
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

class MultiDudiCalendarIsolationTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;
    private User $dudiUserA;
    private User $dudiUserB;
    private Dudi $dudiA;
    private Dudi $dudiB;
    private PenempatanPKL $penempatanA;
    private PenempatanPKL $penempatanB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);

        $this->adminUser = User::factory()->create();
        $this->adminUser->assignRole(UserRole::SUPER_ADMIN->value);

        $this->dudiUserA = User::factory()->create(['name' => 'Admin DUDI A']);
        $this->dudiUserA->assignRole(UserRole::DUDI->value);
        $this->dudiA = Dudi::create([
            'user_id' => $this->dudiUserA->id,
            'nama_perusahaan' => 'PT Alpha (Senin-Jumat)',
            'jam_masuk' => '08:00:00',
            'jam_pulang' => '16:00:00',
            'status_aktif' => true,
        ]);

        $this->dudiUserB = User::factory()->create(['name' => 'Admin DUDI B']);
        $this->dudiUserB->assignRole(UserRole::DUDI->value);
        $this->dudiB = Dudi::create([
            'user_id' => $this->dudiUserB->id,
            'nama_perusahaan' => 'PT Beta (Senin-Sabtu)',
            'jam_masuk' => '07:30:00',
            'jam_pulang' => '15:30:00',
            'status_aktif' => true,
        ]);

        // DUDI A: Mon-Fri operational, Sat-Sun off
        $schedA = [];
        foreach (DudiOperationalHour::DAY_SLUGS as $day => $slug) {
            $off = in_array($day, [Carbon::SATURDAY, Carbon::SUNDAY], true);
            $schedA[$day] = ['is_libur' => $off, 'jam_masuk' => $off ? null : '08:00', 'jam_pulang' => $off ? null : '16:00', 'toleransi_menit' => 15];
        }
        $this->dudiA->syncDailyOperationalHours($schedA, true);

        // DUDI B: Mon-Sat operational, Sun off
        $schedB = [];
        foreach (DudiOperationalHour::DAY_SLUGS as $day => $slug) {
            $off = $day === Carbon::SUNDAY;
            $schedB[$day] = ['is_libur' => $off, 'jam_masuk' => $off ? null : '07:30', 'jam_pulang' => $off ? null : '15:30', 'toleransi_menit' => 15];
        }
        $this->dudiB->syncDailyOperationalHours($schedB, true);

        $guruUser = User::factory()->create();
        $guruUser->assignRole(UserRole::GURU->value);
        $guru = Guru::create(['user_id' => $guruUser->id, 'nip' => '198001012005011001', 'nama' => 'Guru Pembimbing']);

        $jurusan = Jurusan::create(['kode' => 'RPL', 'nama' => 'RPL', 'is_active' => true]);
        $kelas = Kelas::create(['jurusan_id' => $jurusan->id, 'nama' => 'XII RPL 1', 'tingkat' => 12, 'tahun_ajaran' => '2026/2027']);
        $periode = PeriodePKL::create([
            'nama' => 'Periode 2026/2027',
            'tahun_ajaran' => '2026/2027',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2027-01-31',
            'status' => 'Aktif',
        ]);

        $siswaUserA = User::factory()->create();
        $siswaUserA->assignRole(UserRole::SISWA->value);
        $siswaA = Siswa::create(['user_id' => $siswaUserA->id, 'class_id' => $kelas->id, 'nis' => '2026201', 'nama' => 'Siswa A']);

        $siswaUserB = User::factory()->create();
        $siswaUserB->assignRole(UserRole::SISWA->value);
        $siswaB = Siswa::create(['user_id' => $siswaUserB->id, 'class_id' => $kelas->id, 'nis' => '2026202', 'nama' => 'Siswa B']);

        $this->penempatanA = PenempatanPKL::create([
            'siswa_id' => $siswaA->id,
            'dudi_id' => $this->dudiA->id,
            'guru_id' => $guru->id,
            'periode_pkl_id' => $periode->id,
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2027-01-31',
            'status' => 'aktif',
        ]);

        $this->penempatanB = PenempatanPKL::create([
            'siswa_id' => $siswaB->id,
            'dudi_id' => $this->dudiB->id,
            'guru_id' => $guru->id,
            'periode_pkl_id' => $periode->id,
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2027-01-31',
            'status' => 'aktif',
        ]);
    }

    public function test_rbac_separates_admin_general_calendar_from_dudi_operational_calendar(): void
    {
        // DUDI cannot access Admin general calendar
        $this->actingAs($this->dudiUserA)->get(route('admin.hari-libur.index'))->assertForbidden();
        $this->actingAs($this->dudiUserA)->post(route('admin.hari-libur.store'), [
            'tanggal' => '2026-12-25',
            'nama' => 'Natal',
            'kategori' => 'nasional',
        ])->assertForbidden();

        // Admin can view general calendar + monitor all DUDI schedules & audit logs
        $this->actingAs($this->adminUser)
            ->get(route('admin.hari-libur.index'))
            ->assertOk()
            ->assertSee('PT Alpha (Senin-Jumat)')
            ->assertSee('PT Beta (Senin-Sabtu)');
    }

    public function test_multi_dudi_effective_calendar_and_strict_isolation_on_schedule_change(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 19, 10, 0, 0, 'Asia/Jakarta')); // Saturday

        try {
            // Admin adds general holiday for Friday 2026-12-25
            $this->actingAs($this->adminUser)
                ->post(route('admin.hari-libur.store'), [
                    'tanggal' => '2026-12-25',
                    'nama' => 'Hari Raya Natal',
                    'kategori' => 'nasional',
                    'keterangan' => 'SKB 3 Menteri',
                ])
                ->assertRedirect(route('admin.hari-libur.index'));

            // DUDI A flips Saturday from libur -> masuk with reason, must NOT affect DUDI B
            $newSchedA = [];
            foreach (DudiOperationalHour::DAY_SLUGS as $day => $slug) {
                $off = $day === Carbon::SUNDAY;
                $newSchedA[$day] = ['is_libur' => $off, 'jam_masuk' => $off ? null : '08:00', 'jam_pulang' => $off ? null : '16:00', 'toleransi_menit' => 15];
            }

            $this->actingAs($this->dudiUserA)
                ->put(route('dudi.operasional.update'), [
                    '_daily_only' => '1',
                    'daily_hours' => $newSchedA,
                    'alasan_perubahan' => 'Masuk Sabtu mulai 19 Des',
                ])
                ->assertRedirect(route('dudi.operasional.edit'));

            // Verify AuditLog captured reason & DUDI A only
            $audit = AuditLog::where('action', 'update_operational_schedule')
                ->where('record_id', $this->dudiA->id)
                ->latest('id')
                ->firstOrFail();
            $this->assertSame('Masuk Sabtu mulai 19 Des', $audit->new_values['sabtu']['alasan'] ?? null);

            // DUDI B hours remain untouched (07:30)
            $satB = DudiOperationalHour::where('dudi_id', $this->dudiB->id)->where('day_of_week', Carbon::SATURDAY)->firstOrFail();
            $this->assertSame('07:30:00', $satB->jam_masuk);
            $this->assertNull($satB->effective_from);

            /** @var AbsensiServiceInterface $absensiService */
            $absensiService = app(AbsensiServiceInterface::class);
            $calA = $absensiService->resolveStudentCalendarForRange($this->penempatanA, '2026-12-12', '2026-12-26');
            $calB = $absensiService->resolveStudentCalendarForRange($this->penempatanB, '2026-12-12', '2026-12-26');

            // Past Saturday Dec 12: DUDI A = belum_berlaku (no retroactive alfa!), DUDI B = hari_masuk
            $this->assertSame('belum_berlaku', $calA['2026-12-12']['status']);
            $this->assertSame('hari_masuk', $calB['2026-12-12']['status']);

            // Today Saturday Dec 19: both effective, but ongoing day is NOT marked Alfa!
            $this->assertSame('hari_masuk', $calA['2026-12-19']['status']);
            $this->assertSame('hari_masuk', $calB['2026-12-19']['status']);

            // Dec 25: libur_umum for both DUDIs
            $this->assertSame('libur_umum', $calA['2026-12-25']['status']);
            $this->assertSame('libur_umum', $calB['2026-12-25']['status']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_admin_holiday_store_corrects_auto_alpha_preserves_real_checkin_and_recalculates_score(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 20, 10, 0, 0, 'Asia/Jakarta'));

        try {
            // Real check-in on Dec 17 (must be preserved)
            $realCheckIn = Absensi::create([
                'penempatan_pkl_id' => $this->penempatanA->id,
                'tanggal' => '2026-12-17',
                'jam_masuk' => '07:55:00',
                'status' => 'hadir',
                'status_validasi' => 'disetujui',
            ]);

            // Auto-alpha on Dec 18
            $autoAlpha = Absensi::create([
                'penempatan_pkl_id' => $this->penempatanA->id,
                'tanggal' => '2026-12-18',
                'status' => 'alpha',
                'status_validasi' => 'disetujui',
            ]);

            $beforeScore = app(\App\Services\Interfaces\PenilaianServiceInterface::class)->calculateKehadiranScore($this->penempatanA->id);

            $penilaian = Penilaian::create([
                'penempatan_pkl_id' => $this->penempatanA->id,
                'dinilai_oleh' => $this->dudiUserA->id,
                'nilai_kehadiran' => $beforeScore,
                'nilai_kerjasama' => 85,
                'nilai_komunikasi' => 85,
                'nilai_problem_solving' => 85,
                'nilai_teknis' => 85,
                'nilai_inisiatif' => 85,
                'nilai_akhir' => 75.00,
                'predikat' => 'C',
                'status' => 'draft',
            ]);

            // Admin declares Dec 18 as school holiday
            $this->actingAs($this->adminUser)
                ->post(route('admin.hari-libur.store'), [
                    'tanggal' => '2026-12-18',
                    'nama' => 'Rapat Evaluasi Sekolah',
                    'kategori' => 'sekolah',
                    'keterangan' => 'Libur kegiatan sekolah',
                ])
                ->assertRedirect(route('admin.hari-libur.index'));

            // Auto-alpha soft-deleted, real check-in preserved, audit log recorded, penilaian recalculated higher
            $this->assertSoftDeleted('absensi', ['id' => $autoAlpha->id]);
            $this->assertNotNull(Absensi::find($realCheckIn->id));
            $this->assertDatabaseHas('audit_logs', ['action' => 'update_hari_libur', 'table_name' => 'hari_libur']);
            $this->assertGreaterThan($beforeScore, (int) $penilaian->fresh()->nilai_kehadiran);
        } finally {
            Carbon::setTestNow();
        }
    }
}
