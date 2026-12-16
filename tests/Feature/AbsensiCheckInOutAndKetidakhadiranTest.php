<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AbsensiStatus;
use App\Enums\StatusValidasi;
use App\Enums\UserRole;
use App\Models\Absensi;
use App\Models\Dudi;
use App\Models\Guru;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\PenempatanPKL;
use App\Models\PengajuanKetidakhadiran;
use App\Models\PeriodePKL;
use App\Models\Siswa;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AbsensiCheckInOutAndKetidakhadiranTest extends TestCase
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
            'nama' => 'Pak Guru Pembimbing',
        ]);

        $this->dudiUser = User::factory()->create(['email_verified_at' => now()]);
        $this->dudiUser->assignRole(UserRole::DUDI->value);
        $this->dudi = Dudi::create([
            'user_id' => $this->dudiUser->id,
            'nama_perusahaan' => 'FT UNNES Mitra',
            'penanggung_jawab' => 'Koordinator DUDI',
            'latitude' => -6.2000000,
            'longitude' => 106.8166660,
            'radius' => 200,
            'jam_masuk' => '08:00:00',
            'batas_terlambat' => '08:15:00',
            'batas_sangat_terlambat' => '09:00:00',
            'jam_pulang' => '16:00:00',
            'toleransi_keterlambatan' => 15,
            'hari_operasional' => ['senin', 'selasa', 'rabu', 'kamis', 'jumat'],
            'status_aktif' => true,
        ]);

        $jurusan = Jurusan::create([
            'kode' => 'RPL',
            'nama' => 'Rekayasa Perangkat Lunak',
        ]);
        $kelas = Kelas::create([
            'jurusan_id' => $jurusan->id,
            'nama' => 'XII RPL 1',
            'tingkat' => 12,
            'tahun_ajaran' => '2026/2027',
        ]);

        $this->periode = PeriodePKL::create([
            'nama' => 'PKL Periode 2026',
            'tahun_ajaran' => '2026/2027',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'Aktif',
        ]);

        $this->siswaUser = User::factory()->create([
            'name' => 'Karin Siswa',
            'email_verified_at' => now(),
        ]);
        $this->siswaUser->assignRole(UserRole::SISWA->value);
        $this->siswa = Siswa::create([
            'user_id' => $this->siswaUser->id,
            'class_id' => $kelas->id,
            'nis' => '20269901',
            'nama' => 'Karin',
        ]);

        $this->penempatan = PenempatanPKL::create([
            'periode_pkl_id' => $this->periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $this->siswa->id,
            'tanggal_mulai' => '2026-12-01',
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

    public function test_siswa_can_checkout_after_dudi_approval_and_checkin_again_next_day(): void
    {
        // Day 1: 2026-12-15 07:55 Check-In
        Carbon::setTestNow('2026-12-15 07:55:00');
        try {
            $this->actingAs($this->siswaUser)
                ->post(route('siswa.absensi.check-in'), [
                    'foto_base64' => $this->makePhoto(),
                    'latitude' => -6.2000100,
                    'longitude' => 106.8166660,
                ])
                ->assertRedirect(route('siswa.absensi.index'))
                ->assertSessionHas('success');

            $absensiDay1 = Absensi::where('penempatan_pkl_id', $this->penempatan->id)
                ->whereDate('tanggal', '2026-12-15')
                ->firstOrFail();

            // DUDI approves check-in mid-day before check-out
            $this->actingAs($this->dudiUser)
                ->post(route('dudi.absensi.verify', $absensiDay1->id), [
                    'status_validasi' => 'disetujui',
                    'catatan_validasi' => 'Hadir sesuai jadwal.',
                ])
                ->assertRedirect(route('dudi.absensi.show', $absensiDay1->id));

            $this->assertSame(StatusValidasi::DISETUJUI->value, $absensiDay1->fresh()->status_validasi);

            // UI must NOT lock Check-Out when approved by DUDI
            $this->actingAs($this->siswaUser)
                ->get(route('siswa.absensi.index'))
                ->assertOk()
                ->assertDontSee('sesi hari ini telah terkunci')
                ->assertSee('Pilih Jenis Presensi');

            // Day 1: 16:05 Check-Out MUST succeed even though DUDI already approved
            Carbon::setTestNow('2026-12-15 16:05:00');
            $this->actingAs($this->siswaUser)
                ->post(route('siswa.absensi.check-out'), [
                    'foto_base64' => $this->makePhoto(),
                    'latitude' => -6.2000100,
                    'longitude' => 106.8166660,
                ])
                ->assertRedirect(route('siswa.absensi.index'))
                ->assertSessionHas('success');

            $this->assertNotNull($absensiDay1->fresh()->jam_keluar);

            // Day 2: 2026-12-16 07:50 Check-In & Check-Out MUST work seamlessly
            Carbon::setTestNow('2026-12-16 07:50:00');
            $this->actingAs($this->siswaUser)
                ->post(route('siswa.absensi.check-in'), [
                    'foto_base64' => $this->makePhoto(),
                    'latitude' => -6.2000100,
                    'longitude' => 106.8166660,
                ])
                ->assertRedirect(route('siswa.absensi.index'))
                ->assertSessionHas('success');

            Carbon::setTestNow('2026-12-16 16:05:00');
            $this->actingAs($this->siswaUser)
                ->post(route('siswa.absensi.check-out'), [
                    'foto_base64' => $this->makePhoto(),
                    'latitude' => -6.2000100,
                    'longitude' => 106.8166660,
                ])
                ->assertRedirect(route('siswa.absensi.index'))
                ->assertSessionHas('success');

            $this->assertSame(2, Absensi::where('penempatan_pkl_id', $this->penempatan->id)->count());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_ketidakhadiran_prevents_checkin_conflict_and_never_becomes_alfa_in_recaps(): void
    {
        Carbon::setTestNow('2026-12-16 08:10:00');

        try {
            // 1. Siswa mengajukan izin untuk hari ini (2026-12-16)
            $this->actingAs($this->siswaUser)
                ->post(route('siswa.ketidakhadiran.store'), [
                    'tanggal' => '2026-12-16',
                    'jenis' => 'izin',
                    'alasan' => 'Acara keluarga penting',
                ])
                ->assertRedirect(route('siswa.ketidakhadiran.index'))
                ->assertSessionHas('success');

            // Saat pengajuan masih menunggu, siswa tidak boleh Check-In di tanggal yang sama (mencegah bentrok)
            $this->actingAs($this->siswaUser)
                ->post(route('siswa.absensi.check-in'), [
                    'foto_base64' => $this->makePhoto(),
                    'latitude' => -6.2000100,
                    'longitude' => 106.8166660,
                ])
                ->assertSessionHas('error');

            $pengajuanToday = PengajuanKetidakhadiran::where('penempatan_pkl_id', $this->penempatan->id)
                ->whereDate('tanggal', '2026-12-16')
                ->firstOrFail();

            // DUDI menyetujui pengajuan izin hari ini -> tercatat di absensi sebagai izin
            $this->actingAs($this->dudiUser)
                ->post(route('dudi.ketidakhadiran.process', $pengajuanToday->id), [
                    'status' => 'disetujui',
                    'catatan' => 'Izin disetujui.',
                ])
                ->assertRedirect(route('dudi.ketidakhadiran.index'));

            $this->assertDatabaseHas('absensi', [
                'penempatan_pkl_id' => $this->penempatan->id,
                'status' => AbsensiStatus::IZIN->value,
                'status_validasi' => StatusValidasi::DISETUJUI->value,
            ]);

            // Setelah disetujui, tetap tidak bisa Check-In hari ini
            $this->actingAs($this->siswaUser)
                ->post(route('siswa.absensi.check-in'), [
                    'foto_base64' => $this->makePhoto(),
                    'latitude' => -6.2000100,
                    'longitude' => 106.8166660,
                ])
                ->assertSessionHas('error');

            // 2. Kasus izin sebelumnya (2026-12-14) yang sempat memiliki record alpha atau check-in ditolak, lalu izin disetujui
            Absensi::create([
                'penempatan_pkl_id' => $this->penempatan->id,
                'tanggal' => '2026-12-14',
                'status' => AbsensiStatus::ALPHA->value,
                'status_validasi' => StatusValidasi::DISETUJUI->value,
                'keterangan' => 'Alpha sebelum izin diproses',
            ]);
            PengajuanKetidakhadiran::create([
                'penempatan_pkl_id' => $this->penempatan->id,
                'tanggal' => '2026-12-14',
                'jenis' => 'sakit',
                'alasan' => 'Demam tinggi',
                'status' => 'disetujui',
                'validated_by' => $this->dudiUser->id,
                'validated_at' => now(),
            ]);

            // Rekap Siswa, Guru, DUDI tidak boleh membaca 2026-12-14 atau 2026-12-16 sebagai Alfa
            $guruRecapResp = $this->actingAs($this->guruUser)->get(route('guru.rekap-bulanan.index', [
                'siswa_id' => $this->siswa->id,
                'bulan' => 12,
                'tahun' => 2026,
            ]));
            $guruRecapResp->assertOk();
            $guruRekap = $guruRecapResp->viewData('rekap');
            $byDateGuru = collect($guruRekap['rekap_harian'])->keyBy('tanggal_raw');
            $this->assertSame('sakit', $byDateGuru['2026-12-14']['status_absensi_raw']);
            $this->assertSame('izin', $byDateGuru['2026-12-16']['status_absensi_raw']);

            $dudiRecapResp = $this->actingAs($this->dudiUser)->get(route('dudi.rekap-bulanan.index', [
                'siswa_id' => $this->siswa->id,
                'bulan' => 12,
                'tahun' => 2026,
            ]));
            $dudiRecapResp->assertOk();
            $dudiRekap = $dudiRecapResp->viewData('rekap');
            $byDateDudi = collect($dudiRekap['rekap_harian'])->keyBy('tanggal_raw');
            $this->assertSame('sakit', $byDateDudi['2026-12-14']['status_absensi_raw']);
            $this->assertSame('izin', $byDateDudi['2026-12-16']['status_absensi_raw']);

            // Laporan Absensi Admin juga menampilkan izin & sakit, bukan alpha pada tanggal tersebut
            $adminLaporanResp = $this->actingAs($this->adminUser)->get(route('admin.laporan.absensi', [
                'tanggal_mulai' => '2026-12-14',
                'tanggal_akhir' => '2026-12-16',
            ]));
            $adminLaporanResp->assertOk();
            $adminStats = $adminLaporanResp->viewData('stats');
            $this->assertSame(1, $adminStats['izin']);
            $this->assertSame(1, $adminStats['sakit']);
        } finally {
            Carbon::setTestNow();
        }
    }
}
