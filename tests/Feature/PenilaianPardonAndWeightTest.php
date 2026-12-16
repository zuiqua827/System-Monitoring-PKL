<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AbsensiStatus;
use App\Enums\StatusValidasi;
use App\Enums\UserRole;
use App\Models\Absensi;
use App\Models\Dudi;
use App\Models\DudiOperationalHour;
use App\Models\Guru;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\PenempatanPKL;
use App\Models\Penilaian;
use App\Models\PeriodePKL;
use App\Models\Siswa;
use App\Models\User;
use App\Services\Interfaces\PenilaianServiceInterface;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PenilaianPardonAndWeightTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;
    private User $guruUser;
    private Guru $guru;
    private User $dudiUser;
    private Dudi $dudi;
    private User $siswaUser;
    private Siswa $siswa;
    private PeriodePKL $periode;
    private PenempatanPKL $penempatan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        Storage::fake('local');
        Storage::fake('public');

        $this->adminUser = User::factory()->create(['email_verified_at' => now()]);
        $this->adminUser->assignRole(UserRole::SUPER_ADMIN->value);

        $this->guruUser = User::factory()->create(['email_verified_at' => now()]);
        $this->guruUser->assignRole(UserRole::GURU->value);
        $this->guru = Guru::create([
            'user_id' => $this->guruUser->id,
            'nip' => '198501012010011001',
            'nama' => 'Pak Guru',
        ]);

        $this->dudiUser = User::factory()->create(['email_verified_at' => now()]);
        $this->dudiUser->assignRole(UserRole::DUDI->value);
        $this->dudi = Dudi::create([
            'user_id' => $this->dudiUser->id,
            'nama_perusahaan' => 'PT Mitra Evaluasi',
            'latitude' => -6.2000000,
            'longitude' => 106.8166660,
            'radius' => 200,
            'jam_masuk' => '08:00:00',
            'batas_terlambat' => '08:15:00',
            'batas_sangat_terlambat' => '09:00:00',
            'jam_pulang' => '17:00:00',
            'toleransi_keterlambatan' => 15,
            'hari_operasional' => ['senin', 'selasa', 'rabu', 'kamis', 'jumat'],
            'status_aktif' => true,
        ]);

        $jurusan = Jurusan::create(['kode' => 'RPL', 'nama' => 'Rekayasa Perangkat Lunak']);
        $kelas = Kelas::create([
            'jurusan_id' => $jurusan->id,
            'nama' => 'XII RPL 1',
            'tingkat' => 12,
            'tahun_ajaran' => '2026/2027',
        ]);

        $this->periode = PeriodePKL::create([
            'nama' => 'PKL 2026',
            'tahun_ajaran' => '2026/2027',
            'tanggal_mulai' => '2026-12-07',
            'tanggal_selesai' => '2026-12-31',
            'tanggal_efektif_penilaian' => '2026-12-14',
            'status' => 'Aktif',
        ]);

        $this->siswaUser = User::factory()->create(['email_verified_at' => now()]);
        $this->siswaUser->assignRole(UserRole::SISWA->value);
        $this->siswa = Siswa::create([
            'user_id' => $this->siswaUser->id,
            'class_id' => $kelas->id,
            'nis' => '20267701',
            'nama' => 'Raka Siswa',
        ]);

        $this->penempatan = PenempatanPKL::create([
            'periode_pkl_id' => $this->periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $this->siswa->id,
            'tanggal_mulai' => '2026-12-07',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
            'mode_kerja' => 'WFO',
            'validasi_lokasi' => true,
        ]);
    }

    private function makePhoto(): string
    {
        $img = imagecreatetruecolor(80, 80);
        ob_start();
        imagejpeg($img, null, 80);
        $bytes = ob_get_clean();
        imagedestroy($img);

        return 'data:image/jpeg;base64,' . base64_encode((string) $bytes);
    }

    public function test_pardon_command_is_idempotent_and_only_clears_lateness_before_cutoff(): void
    {
        $lateBefore = Absensi::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-10',
            'jam_masuk' => '08:30:00',
            'status' => AbsensiStatus::TERLAMBAT->value,
            'status_validasi' => StatusValidasi::DISETUJUI->value,
        ]);
        $veryLateBefore = Absensi::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-11',
            'jam_masuk' => '09:15:00',
            'status' => AbsensiStatus::TERLAMBAT->value,
            'keterangan' => 'Sangat Terlambat',
            'status_validasi' => StatusValidasi::DISETUJUI->value,
        ]);
        $izinBefore = Absensi::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-09',
            'status' => AbsensiStatus::IZIN->value,
            'status_validasi' => StatusValidasi::DISETUJUI->value,
        ]);
        $alphaBefore = Absensi::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-08',
            'status' => AbsensiStatus::ALPHA->value,
            'status_validasi' => StatusValidasi::DISETUJUI->value,
        ]);
        $lateOnCutoff = Absensi::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-14',
            'jam_masuk' => '08:25:00',
            'status' => AbsensiStatus::TERLAMBAT->value,
            'status_validasi' => StatusValidasi::DISETUJUI->value,
        ]);

        // Run #1
        $this->artisan('attendance:pardon-before', ['date' => '2026-12-14'])
            ->expectsOutputToContain('2 record keterlambatan sebelum 2026-12-14 berhasil diubah')
            ->assertSuccessful();

        $this->assertSame(AbsensiStatus::HADIR->value, $lateBefore->fresh()->status);
        $this->assertSame(AbsensiStatus::HADIR->value, $veryLateBefore->fresh()->status);
        $this->assertSame('Tepat Waktu (Pemutihan Masa Perbaikan)', $veryLateBefore->fresh()->keterangan);
        // Untouched: izin, alpha, and >= 2026-12-14
        $this->assertSame(AbsensiStatus::IZIN->value, $izinBefore->fresh()->status);
        $this->assertSame(AbsensiStatus::ALPHA->value, $alphaBefore->fresh()->status);
        $this->assertSame(AbsensiStatus::TERLAMBAT->value, $lateOnCutoff->fresh()->status);

        // Run #2 (idempotent)
        $this->artisan('attendance:pardon-before', ['date' => '2026-12-14'])
            ->expectsOutputToContain('Tidak ada record keterlambatan sebelum 2026-12-14 yang perlu diputihkan')
            ->assertSuccessful();
    }

    public function test_unconfigured_dudi_after_effective_date_records_tepat_waktu_instead_of_terlambat(): void
    {
        // Simulate DUDI with null jam_masuk & jam_pulang (unconfigured) using a Dudi model without daily hours
        $unconfiguredDudi = Dudi::create([
            'nama_perusahaan' => 'PT Belum Setting Jam',
            'latitude' => -6.2000000,
            'longitude' => 106.8166660,
            'radius' => 200,
            'status_aktif' => true,
        ]);
        // Force null jam_masuk/jam_pulang via query builder to simulate legacy unconfigured row
        \Illuminate\Support\Facades\DB::table('dudi')
            ->where('id', $unconfiguredDudi->id)
            ->update(['jam_masuk' => null, 'jam_pulang' => null]);

        $this->penempatan->update(['dudi_id' => $unconfiguredDudi->id]);

        Carbon::setTestNow(Carbon::create(2026, 12, 14, 9, 45, 0, 'Asia/Jakarta'));
        try {
            $this->actingAs($this->siswaUser)
                ->post(route('siswa.absensi.check-in'), [
                    'foto_base64' => $this->makePhoto(),
                    'latitude' => -6.2000100,
                    'longitude' => 106.8166660,
                ])
                ->assertRedirect(route('siswa.absensi.index'));

            $absensi = Absensi::where('penempatan_pkl_id', $this->penempatan->id)
                ->whereDate('tanggal', '2026-12-14')
                ->firstOrFail();

            $this->assertSame(AbsensiStatus::HADIR->value, $absensi->status);
            $this->assertStringContainsString('Jadwal operasional DUDI belum diatur', (string) $absensi->keterangan);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_attendance_weights_recalculate_action_and_cross_role_sync(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 16, 10, 0, 0, 'Asia/Jakarta'));

        try {
            // Operational days from 2026-12-07..2026-12-16 (Mon..Fri = 8 days: Dec 7,8,9,10,11,14,15,16)
            // Dec 07: Hadir (1.00)
            // Dec 08: Terlambat before cutoff (0.90 before pardon -> 1.00 after pardon!)
            // Dec 09: Sakit (0.85)
            // Dec 10: Izin (0.70)
            // Dec 11: Alpha (0.00)
            // Dec 14: Hadir (1.00)
            // Dec 15: Terlambat after cutoff (0.90)
            // Dec 16 (today): Hadir (1.00)
            Absensi::create(['penempatan_pkl_id' => $this->penempatan->id, 'tanggal' => '2026-12-07', 'jam_masuk' => '07:55:00', 'status' => 'hadir', 'status_validasi' => 'disetujui']);
            Absensi::create(['penempatan_pkl_id' => $this->penempatan->id, 'tanggal' => '2026-12-08', 'jam_masuk' => '08:25:00', 'status' => 'terlambat', 'status_validasi' => 'disetujui']);
            Absensi::create(['penempatan_pkl_id' => $this->penempatan->id, 'tanggal' => '2026-12-09', 'status' => 'sakit', 'status_validasi' => 'disetujui']);
            Absensi::create(['penempatan_pkl_id' => $this->penempatan->id, 'tanggal' => '2026-12-10', 'status' => 'izin', 'status_validasi' => 'disetujui']);
            Absensi::create(['penempatan_pkl_id' => $this->penempatan->id, 'tanggal' => '2026-12-11', 'status' => 'alpha', 'status_validasi' => 'disetujui']);
            Absensi::create(['penempatan_pkl_id' => $this->penempatan->id, 'tanggal' => '2026-12-14', 'jam_masuk' => '07:58:00', 'status' => 'hadir', 'status_validasi' => 'disetujui']);
            Absensi::create(['penempatan_pkl_id' => $this->penempatan->id, 'tanggal' => '2026-12-15', 'jam_masuk' => '08:20:00', 'status' => 'terlambat', 'status_validasi' => 'disetujui']);
            Absensi::create(['penempatan_pkl_id' => $this->penempatan->id, 'tanggal' => '2026-12-16', 'jam_masuk' => '07:50:00', 'status' => 'hadir', 'status_validasi' => 'disetujui']);

            /** @var PenilaianServiceInterface $service */
            $service = app(PenilaianServiceInterface::class);

            // Before pardon: (3*1.00 + 2*0.90 + 0.85 + 0.70 + 0.0) / 8 * 100 = 6.35 / 8 * 100 = 79.375 -> 79
            $beforeScore = $service->calculateKehadiranScore($this->penempatan->id);
            $this->assertSame(79, $beforeScore);

            $penilaian = Penilaian::create([
                'penempatan_pkl_id' => $this->penempatan->id,
                'dinilai_oleh' => $this->dudiUser->id,
                'nilai_kehadiran' => $beforeScore,
                'nilai_kerjasama' => 88,
                'nilai_komunikasi' => 86,
                'nilai_problem_solving' => 84,
                'nilai_teknis' => 90,
                'nilai_inisiatif' => 86,
                'nilai_akhir' => $service->calculateNilaiAkhir($beforeScore, 88, 86, 84, 90, 86),
                'predikat' => 'B',
                'status' => 'final',
                'tanggal_penilaian' => '2026-12-16',
            ]);

            // Run pardon before 2026-12-14 -> Dec 08 becomes hadir (1.00)
            $this->artisan('attendance:pardon-before', ['date' => '2026-12-14'])->assertSuccessful();

            // After pardon: (4*1.00 + 1*0.90 + 0.85 + 0.70 + 0.0) / 8 * 100 = 6.45 / 8 * 100 = 80.625 -> 81
            // Recalculate via DUDI button
            $this->actingAs($this->dudiUser)
                ->post(route('dudi.penilaian.recalculate'))
                ->assertRedirect(route('dudi.penilaian.index'))
                ->assertSessionHas('success');

            $penilaian->refresh();
            $this->assertSame(81, (int) $penilaian->nilai_kehadiran);
            // (81*4 + 88*2 + 86*2 + 84*2 + 90*2 + 86*2) / 14 = 1192 / 14 = 85.14
            $this->assertSame('85.14', number_format((float) $penilaian->nilai_akhir, 2));

            // Also verify Guru & Admin recalculate endpoints work cleanly
            $this->actingAs($this->guruUser)->post(route('guru.penilaian.recalculate'))->assertRedirect(route('guru.penilaian.index'));
            $this->actingAs($this->adminUser)->post(route('admin.penilaian.recalculate'))->assertRedirect(route('admin.penilaian.index'));

            // Synchronized across Siswa, Guru, DUDI, and Admin views
            $this->actingAs($this->siswaUser)->get(route('siswa.penilaian.show', $penilaian->id))->assertOk()->assertSee('85.14');
            $this->actingAs($this->guruUser)->get(route('guru.penilaian.show', $penilaian->id))->assertOk()->assertSee('85.14');
            $this->actingAs($this->dudiUser)->get(route('dudi.penilaian.show', $penilaian->id))->assertOk()->assertSee('85.14');
            $this->actingAs($this->adminUser)->get(route('admin.penilaian.show', $penilaian->id))->assertOk()->assertSee('85.14');
        } finally {
            Carbon::setTestNow();
        }
    }
}
