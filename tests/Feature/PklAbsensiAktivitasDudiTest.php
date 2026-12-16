<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\ValidasiStatus;
use App\Models\Absensi;
use App\Models\Aktivitas;
use App\Models\Dudi;
use App\Models\Guru;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\PenempatanPKL;
use App\Models\PeriodePKL;
use App\Models\PengajuanKetidakhadiran;
use App\Models\Siswa;
use App\Models\User;
use App\Notifications\PklEventNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PklAbsensiAktivitasDudiTest extends TestCase
{
    use RefreshDatabase;

    private User $guruUser;
    private Guru $guru;
    private User $dudiAUser;
    private Dudi $dudiA;
    private User $dudiBUser;
    private Dudi $dudiB;
    private PeriodePKL $periode;
    private User $siswaPplgUser;
    private Siswa $siswaPplg;
    private PenempatanPKL $penempatanA;
    private User $siswaOtherUser;
    private Siswa $siswaOther;
    private PenempatanPKL $penempatanB;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);

        $this->guruUser = User::factory()->create(['name' => 'Guru Pembimbing']);
        $this->guruUser->assignRole(UserRole::GURU->value);
        $this->guru = Guru::create([
            'user_id' => $this->guruUser->id,
            'nama' => 'Guru Pembimbing',
            'nip' => '198001012010011001',
        ]);

        // DUDI A dengan koordinat GPS
        $this->dudiAUser = User::factory()->create(['name' => 'PT Digital Nusantara']);
        $this->dudiAUser->assignRole(UserRole::DUDI->value);
        $this->dudiA = Dudi::create([
            'user_id' => $this->dudiAUser->id,
            'nama_perusahaan' => 'PT Digital Nusantara',
            'latitude' => -6.20000000,
            'longitude' => 106.81666600,
            'jam_masuk' => '08:00:00',
            'jam_pulang' => '17:00:00',
            'toleransi_keterlambatan' => 15,
            'status_aktif' => true,
        ]);

        // DUDI B dengan koordinat GPS berbeda
        $this->dudiBUser = User::factory()->create(['name' => 'CV Karya Mandiri']);
        $this->dudiBUser->assignRole(UserRole::DUDI->value);
        $this->dudiB = Dudi::create([
            'user_id' => $this->dudiBUser->id,
            'nama_perusahaan' => 'CV Karya Mandiri',
            'latitude' => -7.25044500,
            'longitude' => 112.76884500,
            'jam_masuk' => '08:00:00',
            'jam_pulang' => '17:00:00',
            'toleransi_keterlambatan' => 15,
            'status_aktif' => true,
        ]);

        $this->periode = PeriodePKL::create([
            'nama' => 'Periode Test 2026',
            'tahun_ajaran' => '2026/2027',
            'semester' => 'ganjil',
            'tanggal_mulai' => now()->subDays(10)->toDateString(),
            'tanggal_selesai' => now()->addMonths(3)->toDateString(),
            'status' => 'aktif',
        ]);

        $jurusanPplg = Jurusan::firstOrCreate(
            ['kode' => 'PPLG'],
            ['nama' => 'Pengembangan Perangkat Lunak dan Gim']
        );
        $kelasPplg = Kelas::firstOrCreate(
            ['nama' => 'XII PPLG 1'],
            ['jurusan_id' => $jurusanPplg->id, 'tingkat' => 12]
        );

        $jurusanLain = Jurusan::firstOrCreate(
            ['kode' => 'AKL'],
            ['nama' => 'Akuntansi dan Keuangan Lembaga']
        );
        $kelasLain = Kelas::firstOrCreate(
            ['nama' => 'XII AKL 1'],
            ['jurusan_id' => $jurusanLain->id, 'tingkat' => 12]
        );

        $this->siswaPplgUser = User::factory()->create(['name' => 'Siswa PPLG']);
        $this->siswaPplgUser->assignRole(UserRole::SISWA->value);
        $this->siswaPplg = Siswa::create([
            'user_id' => $this->siswaPplgUser->id,
            'kelas_id' => $kelasPplg->id,
            'nis' => '2026001',
            'nama' => 'Siswa PPLG',
            'jenis_kelamin' => 'L',
        ]);

        $this->penempatanA = PenempatanPKL::create([
            'periode_pkl_id' => $this->periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudiA->id,
            'siswa_id' => $this->siswaPplg->id,
            'tanggal_mulai' => now()->subDays(5)->toDateString(),
            'tanggal_selesai' => now()->addMonths(2)->toDateString(),
            'status' => 'aktif',
        ]);

        $this->siswaOtherUser = User::factory()->create(['name' => 'Siswa AKL']);
        $this->siswaOtherUser->assignRole(UserRole::SISWA->value);
        $this->siswaOther = Siswa::create([
            'user_id' => $this->siswaOtherUser->id,
            'kelas_id' => $kelasLain->id,
            'nis' => '2026002',
            'nama' => 'Siswa AKL',
            'jenis_kelamin' => 'P',
        ]);

        $this->penempatanB = PenempatanPKL::create([
            'periode_pkl_id' => $this->periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudiB->id,
            'siswa_id' => $this->siswaOther->id,
            'tanggal_mulai' => now()->subDays(5)->toDateString(),
            'tanggal_selesai' => now()->addMonths(2)->toDateString(),
            'status' => 'aktif',
        ]);
    }

    private function makeCameraBase64(): string
    {
        $img = imagecreatetruecolor(100, 100);
        ob_start();
        imagejpeg($img, null, 85);
        $bytes = ob_get_clean();
        imagedestroy($img);

        return 'data:image/jpeg;base64,' . base64_encode((string) $bytes);
    }

    public function test_siswa_cannot_check_in_without_photo(): void
    {
        $response = $this->actingAs($this->siswaPplgUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('siswa.absensi.check-in'), [
                'latitude' => -6.20000000,
                'longitude' => 106.81666600,
            ]);

        $response->assertSessionHasErrors(['foto_base64']);
        $this->assertDatabaseCount('absensi', 0);
    }

    public function test_gallery_upload_is_rejected_when_camera_only_and_flagged_when_allowed(): void
    {
        // Default allow_gallery_upload = false -> gallery upload prohibited
        config(['pkl.absensi.allow_gallery_upload' => false]);
        $this->actingAs($this->siswaPplgUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('siswa.absensi.check-in'), [
                'foto_masuk' => UploadedFile::fake()->image('galeri.jpg'),
                'latitude' => -6.20000000,
                'longitude' => 106.81666600,
            ])
            ->assertSessionHasErrors(['foto_masuk']);

        // When gallery upload is allowed -> accepted but flagged suspicious if no EXIF
        config(['pkl.absensi.allow_gallery_upload' => true]);
        $this->actingAs($this->siswaPplgUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('siswa.absensi.check-in'), [
                'foto_masuk' => UploadedFile::fake()->image('galeri.jpg'),
                'latitude' => -6.20000000,
                'longitude' => 106.81666600,
            ])
            ->assertRedirect(route('siswa.absensi.index'));

        $absensi = Absensi::where('penempatan_pkl_id', $this->penempatanA->id)->first();
        $this->assertNotNull($absensi);
        $this->assertTrue($absensi->foto_mencurigakan);
        $this->assertNotNull($absensi->catatan_keamanan);
    }

    public function test_siswa_cannot_check_in_without_gps_when_dudi_has_coordinates(): void
    {
        $response = $this->actingAs($this->siswaPplgUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('siswa.absensi.check-in'), [
                'foto_base64' => $this->makeCameraBase64(),
            ]);

        $response->assertSessionHas('error');
        $this->assertDatabaseCount('absensi', 0);
    }

    public function test_siswa_cannot_check_in_outside_radius_and_flags_recorded_when_not_enforced(): void
    {
        $this->actingAs($this->siswaPplgUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('siswa.absensi.check-in'), [
                'foto_base64' => $this->makeCameraBase64(),
                // ~1.1 km away
                'latitude' => -6.21000000,
                'longitude' => 106.81666600,
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('absensi', 0);

        // When enforce_radius = false, check-in succeeds with di_luar_radius = true
        config(['pkl.absensi.enforce_radius' => false]);
        $this->actingAs($this->siswaPplgUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('siswa.absensi.check-in'), [
                'foto_base64' => $this->makeCameraBase64(),
                'latitude' => -6.21000000,
                'longitude' => 106.81666600,
            ])
            ->assertRedirect(route('siswa.absensi.index'));

        $absensi = Absensi::where('penempatan_pkl_id', $this->penempatanA->id)->first();
        $this->assertNotNull($absensi);
        $this->assertTrue($absensi->di_luar_radius);
        $this->assertFalse($absensi->lokasi_valid);
    }

    public function test_siswa_pplg_and_non_pplg_can_check_in_and_check_out_with_camera_and_private_photo_policy(): void
    {
        $cameraPhoto = $this->makeCameraBase64();

        // Attempt to spoof tanggal & jam_masuk from client must be ignored (server time used)
        $this->actingAs($this->siswaPplgUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('siswa.absensi.check-in'), [
                'tanggal' => '2020-01-01',
                'jam_masuk' => '05:00:00',
                'foto_base64' => $cameraPhoto,
                'latitude' => -6.20005000,
                'longitude' => 106.81666600,
                'accuracy' => 12,
            ])
            ->assertRedirect(route('siswa.absensi.index'))
            ->assertSessionHas('success');

        $absensi = Absensi::where('penempatan_pkl_id', $this->penempatanA->id)->first();
        $this->assertNotNull($absensi);
        $this->assertSame(now('Asia/Jakarta')->toDateString(), $absensi->tanggal->toDateString());
        $this->assertNotNull($absensi->jam_masuk);
        $this->assertNotNull($absensi->foto_masuk);
        $this->assertTrue($absensi->lokasi_valid);
        $this->assertFalse($absensi->di_luar_radius);
        $this->assertFalse($absensi->gps_tidak_tersedia);
        $this->assertFalse($absensi->foto_mencurigakan);
        $this->assertSame(ValidasiStatus::MENUNGGU_VALIDASI->value, $absensi->status_validasi);

        // Photo stored on private (local) disk, not public
        Storage::disk('local')->assertExists($absensi->foto_masuk);
        Storage::disk('public')->assertMissing($absensi->foto_masuk);

        // Authorized users (own siswa & own DUDI) can view photo; another DUDI gets 403
        $this->actingAs($this->siswaPplgUser)
            ->get(route('absensi.foto', [$absensi->id, 'masuk']))
            ->assertOk();

        $this->actingAs($this->dudiAUser)
            ->get(route('absensi.foto', [$absensi->id, 'masuk']))
            ->assertOk();

        $this->actingAs($this->dudiBUser)
            ->get(route('absensi.foto', [$absensi->id, 'masuk']))
            ->assertForbidden();

        // Check out outside radius must fail
        $this->actingAs($this->siswaPplgUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('siswa.absensi.check-out'), [
                'foto_base64' => $cameraPhoto,
                'latitude' => -6.22000000,
                'longitude' => 106.81666600,
            ])
            ->assertSessionHas('error');

        $absensi->refresh();
        $this->assertNull($absensi->jam_keluar);

        // Check out inside radius succeeds
        $this->actingAs($this->siswaPplgUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('siswa.absensi.check-out'), [
                'foto_base64' => $cameraPhoto,
                'latitude' => -6.20001000,
                'longitude' => 106.81666600,
            ])
            ->assertRedirect(route('siswa.absensi.index'))
            ->assertSessionHas('success');

        $absensi->refresh();
        $this->assertNotNull($absensi->jam_keluar);
        $this->assertNotNull($absensi->foto_pulang);
        Storage::disk('local')->assertExists($absensi->foto_pulang);

        // Non-PPLG student can also check in at their DUDI
        $this->actingAs($this->siswaOtherUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('siswa.absensi.check-in'), [
                'foto_base64' => $cameraPhoto,
                'latitude' => -7.25044500,
                'longitude' => 112.76884500,
            ])
            ->assertRedirect(route('siswa.absensi.index'))
            ->assertSessionHas('success');
    }

    public function test_siswa_must_check_in_before_filling_aktivitas_and_can_submit(): void
    {
        // When max_backdate_days = 0, create() redirects if not checked in today
        config(['pkl.aktivitas.max_backdate_days' => 0]);
        $this->actingAs($this->siswaPplgUser)
            ->get(route('siswa.aktivitas.create'))
            ->assertRedirect(route('siswa.absensi.index'))
            ->assertSessionHas('error');

        // Restore default H-2 tolerance
        config(['pkl.aktivitas.max_backdate_days' => 2]);

        // Check in for today and H-1
        Absensi::create([
            'penempatan_pkl_id' => $this->penempatanA->id,
            'tanggal' => now('Asia/Jakarta')->toDateString(),
            'jam_masuk' => '07:55:00',
            'status' => 'hadir',
            'status_validasi' => ValidasiStatus::MENUNGGU_VALIDASI->value,
        ]);

        $yesterday = now('Asia/Jakarta')->subDay()->toDateString();
        Absensi::create([
            'penempatan_pkl_id' => $this->penempatanA->id,
            'tanggal' => $yesterday,
            'jam_masuk' => '07:58:00',
            'status' => 'hadir',
            'status_validasi' => ValidasiStatus::MENUNGGU_VALIDASI->value,
        ]);

        // Store & submit directly for today
        $this->actingAs($this->siswaPplgUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('siswa.aktivitas.store'), [
                'penempatan_pkl_id' => $this->penempatanA->id,
                'tanggal' => now('Asia/Jakarta')->toDateString(),
                'jam_mulai' => '08:00',
                'jam_selesai' => '12:00',
                'judul' => 'Membuat modul API',
                'deskripsi' => 'Implementasi endpoint REST API.',
                'action' => 'submit',
            ])
            ->assertRedirect(route('siswa.aktivitas.index'))
            ->assertSessionHas('success');

        $aktivitas = Aktivitas::where('penempatan_pkl_id', $this->penempatanA->id)->first();
        $this->assertNotNull($aktivitas);
        $this->assertSame('menunggu_validasi', $aktivitas->status);
        $this->assertFalse($aktivitas->terlambat_diisi);

        // H-1 without alasan_terlambat must fail validation
        $this->actingAs($this->siswaPplgUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('siswa.aktivitas.store'), [
                'penempatan_pkl_id' => $this->penempatanA->id,
                'tanggal' => $yesterday,
                'judul' => 'Kegiatan Kemarin',
            ])
            ->assertSessionHasErrors(['alasan_terlambat']);

        // H-3 (exceeds H-2) must fail validation
        $this->actingAs($this->siswaPplgUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('siswa.aktivitas.store'), [
                'penempatan_pkl_id' => $this->penempatanA->id,
                'tanggal' => now('Asia/Jakarta')->subDays(3)->toDateString(),
                'judul' => 'Kegiatan Terlalu Lama',
                'alasan_terlambat' => 'Lupa',
            ])
            ->assertSessionHasErrors(['tanggal']);

        // H-1 with alasan_terlambat succeeds & marks terlambat_diisi = true
        $this->actingAs($this->siswaPplgUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('siswa.aktivitas.store'), [
                'penempatan_pkl_id' => $this->penempatanA->id,
                'tanggal' => $yesterday,
                'judul' => 'Kegiatan Kemarin',
                'alasan_terlambat' => 'Kemarin koneksi internet di kantor terputus',
                'action' => 'submit',
            ])
            ->assertRedirect(route('siswa.aktivitas.index'));

        $lateAktivitas = Aktivitas::where('penempatan_pkl_id', $this->penempatanA->id)
            ->where('judul', 'Kegiatan Kemarin')
            ->first();
        $this->assertNotNull($lateAktivitas);
        $this->assertTrue($lateAktivitas->terlambat_diisi);
        $this->assertSame('Kemarin koneksi internet di kantor terputus', $lateAktivitas->alasan_terlambat);
    }

    public function test_rejected_aktivitas_and_absensi_can_be_revised_and_resubmitted_preserving_history(): void
    {
        $absensi = Absensi::create([
            'penempatan_pkl_id' => $this->penempatanA->id,
            'tanggal' => now('Asia/Jakarta')->toDateString(),
            'jam_masuk' => '07:50:00',
            'status' => 'hadir',
            'status_validasi' => ValidasiStatus::MENUNGGU_VALIDASI->value,
        ]);

        $aktivitas = Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatanA->id,
            'tanggal' => now('Asia/Jakarta')->toDateString(),
            'judul' => 'Laporan Awal',
            'deskripsi' => 'Kurang detail',
            'status' => 'menunggu_validasi',
        ]);

        // DUDI rejects both
        $this->actingAs($this->dudiAUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('dudi.absensi.verify', $absensi->id), [
                'status_validasi' => 'ditolak',
                'catatan_validasi' => 'Foto tidak terlihat jelas',
            ])
            ->assertRedirect(route('dudi.absensi.show', $absensi->id));

        $this->actingAs($this->dudiAUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->put(route('dudi.aktivitas.update', $aktivitas->id), [
                'status' => 'ditolak',
                'catatan_reviewer' => 'Tambahkan detail hasil kerja',
            ])
            ->assertRedirect(route('dudi.aktivitas.show', $aktivitas->id));

        // Siswa revises & resubmits aktivitas
        $this->actingAs($this->siswaPplgUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->put(route('siswa.aktivitas.update', $aktivitas->id), [
                'judul' => 'Laporan Revisi',
                'deskripsi' => 'Sudah dilengkapi detail dan hasil kerja',
                'action' => 'submit',
            ])
            ->assertRedirect(route('siswa.aktivitas.index'));

        $aktivitas->refresh();
        $this->assertSame('menunggu_validasi', $aktivitas->status);
        $this->assertSame('Laporan Revisi', $aktivitas->judul);
        $this->assertNotEmpty($aktivitas->riwayat_penolakan);
        $this->assertSame('Tambahkan detail hasil kerja', $aktivitas->riwayat_penolakan[0]['catatan']);

        // Siswa revises & resubmits rejected absensi
        $this->actingAs($this->siswaPplgUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('siswa.absensi.resubmit', $absensi->id), [
                'foto_base64' => $this->makeCameraBase64(),
                'latitude' => -6.20001000,
                'longitude' => 106.81666600,
            ])
            ->assertRedirect(route('siswa.absensi.show', $absensi->id));

        $absensi->refresh();
        $this->assertSame('menunggu_validasi', $absensi->status_validasi);
        $this->assertNotEmpty($absensi->riwayat_penolakan);
        $this->assertSame('Foto tidak terlihat jelas', $absensi->riwayat_penolakan[0]['catatan']);
    }

    public function test_dudi_can_validate_own_students_absensi_and_aktivitas_with_isolation(): void
    {
        $absensiA = Absensi::create([
            'penempatan_pkl_id' => $this->penempatanA->id,
            'tanggal' => now()->toDateString(),
            'jam_masuk' => '07:50:00',
            'status' => 'hadir',
            'status_validasi' => ValidasiStatus::MENUNGGU_VALIDASI->value,
        ]);

        $absensiB = Absensi::create([
            'penempatan_pkl_id' => $this->penempatanB->id,
            'tanggal' => now()->toDateString(),
            'jam_masuk' => '07:55:00',
            'status' => 'hadir',
            'status_validasi' => ValidasiStatus::MENUNGGU_VALIDASI->value,
        ]);

        $aktivitasA = Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatanA->id,
            'tanggal' => now()->toDateString(),
            'judul' => 'Coding Laravel',
            'deskripsi' => 'Mengerjakan CRUD',
            'status' => 'menunggu_validasi',
        ]);

        $aktivitasB = Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatanB->id,
            'tanggal' => now()->toDateString(),
            'judul' => 'Pembukuan',
            'deskripsi' => 'Input jurnal keuangan',
            'status' => 'menunggu_validasi',
        ]);

        // DUDI A cannot view or verify DUDI B's absensi/aktivitas
        $this->actingAs($this->dudiAUser)
            ->get(route('dudi.absensi.show', $absensiB->id))
            ->assertForbidden();

        $this->actingAs($this->dudiAUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('dudi.absensi.verify', $absensiB->id), [
                'status_validasi' => 'disetujui',
            ])
            ->assertForbidden();

        $this->actingAs($this->dudiAUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->put(route('dudi.aktivitas.update', $aktivitasB->id), [
                'status' => 'disetujui',
            ])
            ->assertForbidden();

        // DUDI A approves own student's absensi
        $this->actingAs($this->dudiAUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('dudi.absensi.verify', $absensiA->id), [
                'status_validasi' => 'disetujui',
                'catatan_validasi' => 'Hadir tepat waktu.',
            ])
            ->assertRedirect(route('dudi.absensi.show', $absensiA->id));

        $absensiA->refresh();
        $this->assertSame('disetujui', $absensiA->status_validasi);
        $this->assertSame($this->dudiAUser->id, $absensiA->validated_by);
        $this->assertSame('Hadir tepat waktu.', $absensiA->catatan_validasi);

        // DUDI A approves own student's aktivitas
        $this->actingAs($this->dudiAUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->put(route('dudi.aktivitas.update', $aktivitasA->id), [
                'status' => 'disetujui',
                'catatan_reviewer' => 'Pekerjaan rapi.',
            ])
            ->assertRedirect(route('dudi.aktivitas.show', $aktivitasA->id));

        $aktivitasA->refresh();
        $this->assertSame('disetujui', $aktivitasA->status);
        $this->assertSame($this->dudiAUser->id, $aktivitasA->approved_by);
        $this->assertNotNull($aktivitasA->approved_at);
        $this->assertSame('Pekerjaan rapi.', $aktivitasA->catatan_reviewer);

        // Bulk verify by DUDI A passing DUDI B's ID must be forbidden by per-item policy
        $this->actingAs($this->dudiAUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('dudi.absensi.bulk-verify'), [
                'ids' => [$absensiA->id, $absensiB->id],
                'status_validasi' => 'ditolak',
                'catatan_validasi' => 'Foto buram',
            ])
            ->assertForbidden();

        $absensiB->refresh();
        $this->assertSame('menunggu_validasi', $absensiB->status_validasi);

        // Bulk verify own item succeeds
        $this->actingAs($this->dudiAUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('dudi.absensi.bulk-verify'), [
                'ids' => [$absensiA->id],
                'status_validasi' => 'disetujui',
            ])
            ->assertRedirect(route('dudi.absensi.index'));

        $absensiA->refresh();
        $this->assertSame('disetujui', $absensiA->status_validasi);

        // Approved absensi does NOT block student from completing Check-Out
        $this->actingAs($this->siswaPplgUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('siswa.absensi.check-out'), [
                'foto_base64' => $this->makeCameraBase64(),
                'latitude' => -6.20000000,
                'longitude' => 106.81666600,
            ])
            ->assertRedirect(route('siswa.absensi.index'))
            ->assertSessionHas('success');

        $absensiA->refresh();
        $this->assertNotNull($absensiA->jam_keluar);

        // Guru correction creates an audit_logs entry
        $this->actingAs($this->guruUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('guru.absensi.verify', $absensiA->id), [
                'status' => 'terlambat',
                'keterangan' => 'Koreksi jam masuk oleh guru',
            ])
            ->assertRedirect(route('guru.absensi.index'));

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->guruUser->id,
            'action' => 'absensi.guru_verify',
            'table_name' => 'absensi',
            'record_id' => $absensiA->id,
        ]);
    }

    public function test_daily_scheduler_marks_alpha_closes_hanging_checkout_and_skips_holidays(): void
    {
        $yesterday = now('Asia/Jakarta')->subDay();
        // Ensure yesterday is a weekday (Mon-Fri) for alpha test; if weekend, pick last Friday
        while ($yesterday->isWeekend()) {
            $yesterday = $yesterday->subDay();
        }
        $targetDate = $yesterday->toDateString();

        // Penempatan A has hanging check-in (no check-out); Penempatan B has no attendance
        $hanging = Absensi::create([
            'penempatan_pkl_id' => $this->penempatanA->id,
            'tanggal' => $targetDate,
            'jam_masuk' => '08:00:00',
            'jam_keluar' => null,
            'status' => 'hadir',
            'status_validasi' => ValidasiStatus::MENUNGGU_VALIDASI->value,
        ]);

        // Run on a holiday -> skips alpha, still closes hanging checkout
        \App\Models\HariLibur::create([
            'tanggal' => $targetDate,
            'nama' => 'Hari Libur Nasional Test',
        ]);

        $this->artisan('absensi:mark-alfa', ['--date' => $targetDate])->assertExitCode(0);

        $hanging->refresh();
        $this->assertTrue($hanging->lupa_checkout);
        $this->assertNull($hanging->jam_keluar);
        $this->assertDatabaseMissing('absensi', [
            'penempatan_pkl_id' => $this->penempatanB->id,
            'tanggal' => $targetDate,
            'status' => 'alpha',
        ]);

        // Remove holiday -> marks alpha for Penempatan B
        \App\Models\HariLibur::whereDate('tanggal', $targetDate)->delete();
        $this->artisan('absensi:mark-alfa', ['--date' => $targetDate])->assertExitCode(0);

        $this->assertDatabaseHas('absensi', [
            'penempatan_pkl_id' => $this->penempatanB->id,
            'status' => 'alpha',
        ]);
    }

    public function test_escalation_command_supports_guru_notification_and_auto_approve_modes(): void
    {
        $oldDate = now('Asia/Jakarta')->subDays(5)->toDateString();

        $absensiEscalate = Absensi::create([
            'penempatan_pkl_id' => $this->penempatanA->id,
            'tanggal' => $oldDate,
            'jam_masuk' => '08:00:00',
            'status' => 'hadir',
            'status_validasi' => ValidasiStatus::MENUNGGU_VALIDASI->value,
        ]);

        config(['pkl.eskalasi.pending_days_threshold' => 3, 'pkl.eskalasi.mode' => 'escalate_to_guru']);
        $this->artisan('pkl:escalate-pending-validations')->assertExitCode(0);

        $absensiEscalate->refresh();
        $this->assertNotNull($absensiEscalate->dieskalasi_pada);
        $this->assertFalse($absensiEscalate->auto_approved);
        $this->assertDatabaseHas('notifikasi', [
            'user_id' => $this->guruUser->id,
            'tipe' => 'warning',
        ]);

        // Mode auto_approve on another pending record
        $absensiAuto = Absensi::create([
            'penempatan_pkl_id' => $this->penempatanB->id,
            'tanggal' => $oldDate,
            'jam_masuk' => '08:00:00',
            'status' => 'hadir',
            'status_validasi' => ValidasiStatus::MENUNGGU_VALIDASI->value,
        ]);

        config(['pkl.eskalasi.mode' => 'auto_approve']);
        $this->artisan('pkl:escalate-pending-validations')->assertExitCode(0);

        $absensiAuto->refresh();
        $this->assertSame('disetujui', $absensiAuto->status_validasi);
        $this->assertTrue($absensiAuto->auto_approved);
    }

    public function test_rekap_only_counts_validated_attendance_and_multi_mentor_dudi_and_ended_period(): void
    {
        // Pick a concluded past operational day within penempatanA (start = today - 5d)
        $targetDate = now('Asia/Jakarta')->subDay();
        while ($targetDate->isWeekend()) {
            $targetDate = $targetDate->subDay();
        }
        $targetDateStr = $targetDate->toDateString();

        // Count baseline alfa before inserting attendance for $targetDateStr
        $absensiService = app(\App\Services\Interfaces\AbsensiServiceInterface::class);
        $baselineRekap = $absensiService->calculateAttendance($this->penempatanA->id);
        $baselineAlfaCount = $baselineRekap['summary']['alfa'];

        $pending = Absensi::create([
            'penempatan_pkl_id' => $this->penempatanA->id,
            'tanggal' => $targetDateStr,
            'jam_masuk' => '07:50:00',
            'status' => 'hadir',
            'status_validasi' => ValidasiStatus::MENUNGGU_VALIDASI->value,
        ]);

        // 1. Default mode (only_validated = false): pending check-in IS counted as Hadir and NEVER as Bolos
        $rekapService = app(\App\Services\RekapAbsensiService::class);
        $rekapDefault = $rekapService->getRekap($this->penempatanA->id);
        $this->assertSame(1, $rekapDefault['hadir_tepat_waktu']);
        $this->assertSame($baselineAlfaCount - 1, $rekapDefault['alfa']);

        // 2. Strict mode (only_validated = true): pending excluded from Hadir until DUDI approves,
        //    and STILL must NOT revert into Bolos/Alfa
        config(['pkl.rekap.only_validated' => true]);
        $rekapPending = $rekapService->getRekap($this->penempatanA->id);
        $this->assertSame(0, $rekapPending['hadir_tepat_waktu']);
        $this->assertSame($baselineAlfaCount - 1, $rekapPending['alfa']);

        // Second mentor attached to DUDI A via dudi_users can verify A's attendance
        $mentor2 = User::factory()->create(['name' => 'Pembimbing 2 DUDI A']);
        $mentor2->assignRole(UserRole::DUDI->value);
        $this->dudiA->pembimbingUsers()->attach($mentor2->id, ['jabatan' => 'Tech Lead']);

        $this->actingAs($mentor2)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('dudi.absensi.verify', $pending->id), [
                'status_validasi' => 'disetujui',
            ])
            ->assertRedirect(route('dudi.absensi.show', $pending->id));

        $rekapApproved = $rekapService->getRekap($this->penempatanA->id);
        $this->assertSame(1, $rekapApproved['hadir_tepat_waktu']);
        config(['pkl.rekap.only_validated' => false]);

        // Ended period blocks check-in
        $this->periode->update(['status' => 'selesai']);
        $this->actingAs($this->siswaOtherUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('siswa.absensi.check-in'), [
                'foto_base64' => $this->makeCameraBase64(),
                'latitude' => -7.25044500,
                'longitude' => 112.76884500,
            ])
            ->assertSessionHas('error');
    }

    public function test_dudi_endpoints_prevent_cross_dudi_idor(): void
    {
        $absensiB = Absensi::create([
            'penempatan_pkl_id' => $this->penempatanB->id,
            'tanggal' => now('Asia/Jakarta')->toDateString(),
            'jam_masuk' => '08:00:00',
            'status' => 'hadir',
            'status_validasi' => ValidasiStatus::MENUNGGU_VALIDASI->value,
        ]);

        $aktivitasB = Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatanB->id,
            'tanggal' => now('Asia/Jakarta')->toDateString(),
            'judul' => 'Aktivitas B',
            'deskripsi' => 'Detail B',
            'status' => 'menunggu_validasi',
        ]);

        $ketidakhadiranB = PengajuanKetidakhadiran::create([
            'penempatan_pkl_id' => $this->penempatanB->id,
            'tanggal' => now('Asia/Jakarta')->toDateString(),
            'jenis' => 'izin',
            'alasan' => 'Keperluan keluarga',
            'status' => 'menunggu',
        ]);

        $this->actingAs($this->dudiAUser)->get(route('dudi.absensi.show', $absensiB->id))->assertForbidden();
        $this->actingAs($this->dudiAUser)->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('dudi.absensi.verify', $absensiB->id), ['status_validasi' => 'disetujui'])->assertForbidden();

        $this->actingAs($this->dudiAUser)->get(route('dudi.aktivitas.show', $aktivitasB->id))->assertForbidden();
        $this->actingAs($this->dudiAUser)->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->put(route('dudi.aktivitas.update', $aktivitasB->id), ['status' => 'disetujui'])->assertForbidden();

        $this->actingAs($this->dudiAUser)->get(route('dudi.siswa.show', $this->penempatanB->id))->assertForbidden();

        $this->actingAs($this->dudiAUser)->get(route('dudi.ketidakhadiran.show', $ketidakhadiranB->id))->assertForbidden();
        $this->actingAs($this->dudiAUser)->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('dudi.ketidakhadiran.process', $ketidakhadiranB->id), ['status' => 'disetujui'])->assertForbidden();
    }

    public function test_notifications_sent_on_rejection_pending_validation_and_reminders(): void
    {
        Notification::fake();

        // 1. Check-in notifies DUDI mentors (in-app + mail)
        $this->actingAs($this->siswaPplgUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('siswa.absensi.check-in'), [
                'foto_base64' => $this->makeCameraBase64(),
                'latitude' => -6.20001000,
                'longitude' => 106.81666600,
            ])
            ->assertRedirect(route('siswa.absensi.index'));

        $this->assertDatabaseHas('notifikasi', [
            'user_id' => $this->dudiAUser->id,
            'judul' => 'Kehadiran Menunggu Validasi',
        ]);
        Notification::assertSentTo($this->dudiAUser, PklEventNotification::class);

        // 2. DUDI rejects absensi -> notifies siswa
        $absensiA = Absensi::where('penempatan_pkl_id', $this->penempatanA->id)->firstOrFail();
        $this->actingAs($this->dudiAUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('dudi.absensi.verify', $absensiA->id), [
                'status_validasi' => 'ditolak',
                'catatan_validasi' => 'Foto buram',
            ]);

        $this->assertDatabaseHas('notifikasi', [
            'user_id' => $this->siswaPplgUser->id,
            'judul' => 'Kehadiran Ditolak DUDI',
        ]);
        Notification::assertSentTo($this->siswaPplgUser, PklEventNotification::class);

        // 3. Reminder command: siswaPplg (checked in, no aktivitas) gets aktivitas reminder;
        // siswaOther (not checked in) gets absensi reminder (if today is operational)
        if (!now('Asia/Jakarta')->isWeekend()) {
            $this->artisan('pkl:send-siswa-reminders')->assertExitCode(0);

            $this->assertDatabaseHas('notifikasi', [
                'user_id' => $this->siswaPplgUser->id,
                'judul' => 'Pengingat Pengisian Kegiatan PKL',
            ]);
            $this->assertDatabaseHas('notifikasi', [
                'user_id' => $this->siswaOtherUser->id,
                'judul' => 'Pengingat Presensi PKL',
            ]);
        }
    }

    public function test_admin_dudi_form_rejects_empty_or_zero_coordinates(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::SUPER_ADMIN->value);

        // Empty coordinates
        $this->actingAs($admin)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('admin.dudi.store'), [
                'email' => 'dudi.nocoord@example.com',
                'nama_perusahaan' => 'PT Tanpa Koordinat',
                'penanggung_jawab' => 'Budi',
                'no_telepon' => '08123456789',
                'alamat' => 'Jl. Merdeka No. 1',
                'status_aktif' => 1,
            ])
            ->assertSessionHasErrors(['latitude', 'longitude']);

        // 0.0 coordinates
        $this->actingAs($admin)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('admin.dudi.store'), [
                'email' => 'dudi.zero@example.com',
                'nama_perusahaan' => 'PT Nol Koordinat',
                'penanggung_jawab' => 'Budi',
                'no_telepon' => '08123456789',
                'alamat' => 'Jl. Merdeka No. 1',
                'latitude' => 0.0,
                'longitude' => 0.0,
                'status_aktif' => 1,
            ])
            ->assertSessionHasErrors(['latitude', 'longitude']);
    }

    public function test_bulk_csv_import_and_data_completeness_check(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::SUPER_ADMIN->value);

        $tmpDir = sys_get_temp_dir();
        $siswaCsv = $tmpDir . '/test_import_siswa_' . uniqid() . '.csv';
        file_put_contents($siswaCsv, implode("\n", [
            'nis,nama,kelas,jurusan_kode,jenis_kelamin',
            '2026901,Andi Wijaya,XII PPLG 2,PPLG,L',
            ',Tanpa NIS,XII PPLG 2,PPLG,L',
        ]));

        $dudiCsv = $tmpDir . '/test_import_dudi_' . uniqid() . '.csv';
        file_put_contents($dudiCsv, implode("\n", [
            'nama_perusahaan,email,penanggung_jawab,no_telepon,alamat,latitude,longitude,jam_masuk,jam_pulang',
            'PT Maju Jaya,hr@majujaya.test,Siti,0811111111,Jl. Sudirman,-6.21,106.82,08:00:00,17:00:00',
            'PT Koordinat Nol,hr@nol.test,Ani,0822222222,Jl. Thamrin,0.0,0.0,08:00:00,17:00:00',
        ]));

        $penempatanCsv = $tmpDir . '/test_import_penempatan_' . uniqid() . '.csv';
        file_put_contents($penempatanCsv, implode("\n", [
            'nis_siswa,email_dudi,nip_guru',
            '2026901,hr@majujaya.test,' . $this->guru->nip,
            '9999999,hr@majujaya.test,' . $this->guru->nip,
        ]));

        try {
            $importer = app(\App\Services\MasterDataImportService::class);

            $resSiswa = $importer->importSiswa($siswaCsv);
            $this->assertSame(1, $resSiswa['imported']);
            $this->assertCount(1, $resSiswa['failed']);

            $resDudi = $importer->importDudi($dudiCsv);
            $this->assertSame(1, $resDudi['imported']);
            $this->assertCount(1, $resDudi['failed']);

            $resPenempatan = $importer->importPenempatan($penempatanCsv);
            $this->assertSame(1, $resPenempatan['imported']);
            $this->assertCount(1, $resPenempatan['failed']);

            // Data completeness page & command work
            $this->artisan('pkl:check-data-completeness')->assertExitCode(0);
            $this->actingAs($admin)
                ->get(route('admin.kelengkapan.index'))
                ->assertOk();
        } finally {
            @unlink($siswaCsv);
            @unlink($dudiCsv);
            @unlink($penempatanCsv);
        }
    }

    public function test_duplicate_check_in_and_check_out_rejected_and_role_policies_enforced(): void
    {
        $photo = $this->makeCameraBase64();

        // First check-in succeeds
        $this->actingAs($this->siswaPplgUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('siswa.absensi.check-in'), [
                'foto_base64' => $photo,
                'latitude' => -6.20001000,
                'longitude' => 106.81666600,
            ])
            ->assertRedirect(route('siswa.absensi.index'));

        // Second check-in on same day must be rejected
        $this->actingAs($this->siswaPplgUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('siswa.absensi.check-in'), [
                'foto_base64' => $photo,
                'latitude' => -6.20001000,
                'longitude' => 106.81666600,
            ])
            ->assertSessionHas('error');

        $this->assertSame(1, Absensi::where('penempatan_pkl_id', $this->penempatanA->id)->count());

        // First check-out succeeds
        $this->actingAs($this->siswaPplgUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('siswa.absensi.check-out'), [
                'foto_base64' => $photo,
                'latitude' => -6.20001000,
                'longitude' => 106.81666600,
            ])
            ->assertRedirect(route('siswa.absensi.index'));

        // Second check-out on same day must be rejected
        $this->actingAs($this->siswaPplgUser)
            ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('siswa.absensi.check-out'), [
                'foto_base64' => $photo,
                'latitude' => -6.20001000,
                'longitude' => 106.81666600,
            ])
            ->assertSessionHas('error');

        // Role isolation: Siswa cannot access DUDI or Admin routes
        $this->actingAs($this->siswaPplgUser)->get(route('dudi.absensi.index'))->assertForbidden();
        $this->actingAs($this->siswaPplgUser)->get(route('admin.kelengkapan.index'))->assertForbidden();

        // Role isolation: Guru cannot access DUDI routes
        $this->actingAs($this->guruUser)->get(route('dudi.absensi.index'))->assertForbidden();

        // Role isolation: DUDI cannot access Siswa or Admin routes
        $this->actingAs($this->dudiAUser)->get(route('siswa.absensi.index'))->assertForbidden();
        $this->actingAs($this->dudiAUser)->get(route('admin.kelengkapan.index'))->assertForbidden();
    }

    public function test_dudi_can_export_per_student_absensi_and_aktivitas_pdf_and_excel(): void
    {
        Absensi::create([
            'penempatan_pkl_id' => $this->penempatanA->id,
            'tanggal' => now('Asia/Jakarta')->toDateString(),
            'jam_masuk' => '07:50:00',
            'status' => 'hadir',
            'status_validasi' => ValidasiStatus::DISETUJUI->value,
        ]);

        Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatanA->id,
            'tanggal' => now('Asia/Jakarta')->toDateString(),
            'judul' => 'Membuat Unit Test',
            'deskripsi' => 'Menulis feature test Laravel',
            'status' => 'disetujui',
        ]);

        $this->actingAs($this->dudiAUser)
            ->get(route('dudi.laporan.absensi.export.excel', ['siswa_id' => $this->siswaPplg->id]))
            ->assertOk();

        $this->actingAs($this->dudiAUser)
            ->get(route('dudi.laporan.absensi.export.pdf', ['siswa_id' => $this->siswaPplg->id]))
            ->assertOk();

        $this->actingAs($this->dudiAUser)
            ->get(route('dudi.laporan.aktivitas.export.excel', ['siswa_id' => $this->siswaPplg->id]))
            ->assertOk();

        $this->actingAs($this->dudiAUser)
            ->get(route('dudi.laporan.aktivitas.export.pdf', ['siswa_id' => $this->siswaPplg->id]))
            ->assertOk();
    }
}
