<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Absensi;
use App\Models\Aktivitas;
use App\Models\Dudi;
use App\Models\Guru;
use App\Models\PenempatanPKL;
use App\Models\PeriodePKL;
use App\Models\Siswa;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AktivitasUploadTest extends TestCase
{
    use RefreshDatabase;

    private User $siswaUser;
    private PenempatanPKL $penempatan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        Storage::fake('public');
        Carbon::setTestNow('2026-12-05 10:00:00');

        $guruUser = User::factory()->create(['email_verified_at' => now()]);
        $guruUser->assignRole(UserRole::GURU->value);
        $guru = Guru::factory()->create(['user_id' => $guruUser->id]);

        $dudiUser = User::factory()->create(['email_verified_at' => now()]);
        $dudiUser->assignRole(UserRole::DUDI->value);
        $dudi = Dudi::factory()->create(['user_id' => $dudiUser->id, 'status_aktif' => true]);

        $periode = PeriodePKL::factory()->create([
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);

        $this->siswaUser = User::factory()->create(['email_verified_at' => now()]);
        $this->siswaUser->assignRole(UserRole::SISWA->value);
        $siswa = Siswa::factory()->create(['user_id' => $this->siswaUser->id]);

        $this->penempatan = PenempatanPKL::factory()->create([
            'periode_pkl_id' => $periode->id,
            'guru_id' => $guru->id,
            'dudi_id' => $dudi->id,
            'siswa_id' => $siswa->id,
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);

        // Siswa already checked in today so aktivitas can be submitted
        Absensi::factory()->create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-05',
            'jam_masuk' => '07:55:00',
            'status' => 'hadir',
        ]);
    }

    public function test_siswa_can_upload_jpeg_or_webp_activity_photo_up_to_8mb_and_view_compression_ui(): void
    {
        $this->actingAs($this->siswaUser)
            ->get(route('siswa.aktivitas.create'))
            ->assertOk()
            ->assertSee('compressImageFile')
            ->assertSee('Mengunggah...')
            ->assertSee('Pilih File Gambar');

        $photo = UploadedFile::fake()->image('kegiatan.jpg', 1200, 900)->size(3500); // 3.5 MB (> old 2 MB limit, <= 8 MB)

        $this->actingAs($this->siswaUser)
            ->post(route('siswa.aktivitas.store'), [
                'penempatan_pkl_id' => $this->penempatan->id,
                'tanggal' => '2026-12-05',
                'judul' => 'Dokumentasi Pemeliharaan Jaringan',
                'deskripsi' => 'Pengecekan switch lantai 2.',
                'foto_kegiatan' => $photo,
                'action' => 'submit',
            ])
            ->assertRedirect(route('siswa.aktivitas.index'))
            ->assertSessionHas('success');

        $aktivitas = Aktivitas::where('penempatan_pkl_id', $this->penempatan->id)->firstOrFail();
        $this->assertNotNull($aktivitas->foto_kegiatan);
        Storage::disk('public')->assertExists($aktivitas->foto_kegiatan);
    }

    public function test_invalid_file_format_is_rejected_with_clear_validation_message(): void
    {
        $invalidFile = UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf');

        $response = $this->actingAs($this->siswaUser)
            ->from(route('siswa.aktivitas.create'))
            ->post(route('siswa.aktivitas.store'), [
                'penempatan_pkl_id' => $this->penempatan->id,
                'tanggal' => '2026-12-05',
                'judul' => 'Uji Format Salah',
                'foto_kegiatan' => $invalidFile,
            ]);

        $response->assertRedirect(route('siswa.aktivitas.create'))
            ->assertSessionHasErrors(['foto_kegiatan']);
        $this->assertDatabaseCount('aktivitas', 0);
    }

    public function test_updating_activity_photo_replaces_old_photo_only_after_transaction_commits(): void
    {
        $oldPhoto = UploadedFile::fake()->image('lama.jpg', 800, 600);
        $this->actingAs($this->siswaUser)
            ->post(route('siswa.aktivitas.store'), [
                'penempatan_pkl_id' => $this->penempatan->id,
                'tanggal' => '2026-12-05',
                'judul' => 'Draft Awal',
                'foto_kegiatan' => $oldPhoto,
                'action' => 'draft',
            ]);

        $aktivitas = Aktivitas::firstOrFail();
        $oldPath = $aktivitas->foto_kegiatan;
        Storage::disk('public')->assertExists($oldPath);

        $newPhoto = UploadedFile::fake()->image('baru.png', 800, 600);
        $this->actingAs($this->siswaUser)
            ->put(route('siswa.aktivitas.update', $aktivitas->id), [
                'judul' => 'Draft Diperbarui',
                'foto_kegiatan' => $newPhoto,
                'action' => 'draft',
            ])
            ->assertRedirect(route('siswa.aktivitas.index'));

        $fresh = $aktivitas->fresh();
        $this->assertNotSame($oldPath, $fresh->foto_kegiatan);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($fresh->foto_kegiatan);
    }

    public function test_siswa_aktivitas_idor_isolation_status_locks_and_rejected_edit_ui(): void
    {
        $approved = Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-05',
            'judul' => 'Aktivitas Disetujui',
            'deskripsi' => 'Sudah disetujui DUDI',
            'status' => 'disetujui',
        ]);

        // Siswa cannot edit or delete already-approved aktivitas
        $this->actingAs($this->siswaUser)->get(route('siswa.aktivitas.edit', $approved->id))->assertForbidden();
        $this->actingAs($this->siswaUser)->put(route('siswa.aktivitas.update', $approved->id), ['judul' => 'Hack'])->assertForbidden();
        $this->actingAs($this->siswaUser)->delete(route('siswa.aktivitas.destroy', $approved->id))->assertForbidden();

        // Rejected aktivitas displays Perbaiki action on index and rejection note on edit page
        $rejected = Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-05',
            'judul' => 'Aktivitas Perlu Revisi',
            'deskripsi' => 'Kurang detail',
            'status' => 'ditolak',
            'rejected_reason' => 'Mohon lengkapi hasil kerja',
        ]);

        $this->actingAs($this->siswaUser)->get(route('siswa.aktivitas.index'))
            ->assertOk()
            ->assertSee('Perbaiki')
            ->assertSee(route('siswa.aktivitas.edit', $rejected->id));

        $this->actingAs($this->siswaUser)->get(route('siswa.aktivitas.edit', $rejected->id))
            ->assertOk()
            ->assertSee('Catatan Penolakan')
            ->assertSee('Mohon lengkapi hasil kerja');

        // Another student cannot view/edit/delete first student's draft OR submit under first student's penempatan
        $otherUser = User::factory()->create(['email_verified_at' => now()]);
        $otherUser->assignRole(UserRole::SISWA->value);
        Siswa::factory()->create(['user_id' => $otherUser->id]);

        $draft = Aktivitas::create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-05',
            'judul' => 'Draft Siswa Pertama',
            'deskripsi' => 'Rahasia',
            'status' => 'draft',
        ]);

        $this->actingAs($otherUser)->get(route('siswa.aktivitas.show', $draft->id))->assertForbidden();
        $this->actingAs($otherUser)->get(route('siswa.aktivitas.edit', $draft->id))->assertForbidden();
        $this->actingAs($otherUser)->put(route('siswa.aktivitas.update', $draft->id), ['judul' => 'Hack'])->assertForbidden();
        $this->actingAs($otherUser)->delete(route('siswa.aktivitas.destroy', $draft->id))->assertForbidden();
        $this->actingAs($otherUser)->post(route('siswa.aktivitas.store'), [
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-05',
            'judul' => 'Aktivitas Palsu',
        ])->assertForbidden();
    }
}
