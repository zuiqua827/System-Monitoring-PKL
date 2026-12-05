<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AktivitasStatus;
use App\Enums\UserRole;
use App\Models\Aktivitas;
use App\Models\Dudi;
use App\Models\Guru;
use App\Models\Komentar;
use App\Models\PenempatanPKL;
use App\Models\PeriodePKL;
use App\Models\Siswa;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminAktivitasActionTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;
    private Siswa $siswa;
    private Guru $guru;
    private Dudi $dudi;
    private PenempatanPKL $penempatan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        Storage::fake('public');

        $this->adminUser = User::factory()->create(['email_verified_at' => now()]);
        $this->adminUser->assignRole(UserRole::SUPER_ADMIN->value);

        $guruUser = User::factory()->create(['email_verified_at' => now()]);
        $guruUser->assignRole(UserRole::GURU->value);
        $this->guru = Guru::factory()->create(['user_id' => $guruUser->id, 'nama' => 'Budi Guru']);

        $dudiUser = User::factory()->create(['email_verified_at' => now()]);
        $dudiUser->assignRole(UserRole::DUDI->value);
        $this->dudi = Dudi::factory()->create([
            'user_id' => $dudiUser->id,
            'nama_perusahaan' => 'PT Maju Bersama',
            'status_aktif' => true,
        ]);

        $periode = PeriodePKL::factory()->create([
            'nama' => 'Periode Ganjil 2026',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);

        $siswaUser = User::factory()->create(['email_verified_at' => now()]);
        $siswaUser->assignRole(UserRole::SISWA->value);
        $this->siswa = Siswa::factory()->create([
            'user_id' => $siswaUser->id,
            'nama' => 'Andi Siswa',
        ]);

        $this->penempatan = PenempatanPKL::factory()->create([
            'periode_pkl_id' => $periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $this->siswa->id,
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);
    }

    public function test_super_admin_can_view_index_and_detail_aktivitas(): void
    {
        $aktivitas = Aktivitas::factory()->create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-05',
            'judul' => 'Instalasi Server Ubuntu',
            'deskripsi' => 'Konfigurasi Nginx dan PHP-FPM.',
            'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
        ]);

        $this->actingAs($this->adminUser)
            ->get(route('admin.aktivitas.index'))
            ->assertOk()
            ->assertSee('Instalasi Server Ubuntu')
            ->assertSee('Andi Siswa')
            ->assertSee('PT Maju Bersama');

        $this->actingAs($this->adminUser)
            ->get(route('admin.aktivitas.show', $aktivitas->id))
            ->assertOk()
            ->assertSee('Instalasi Server Ubuntu')
            ->assertSee('Konfigurasi Nginx dan PHP-FPM.')
            ->assertSee('Andi Siswa')
            ->assertSee('Budi Guru')
            ->assertSee('PT Maju Bersama');
    }

    public function test_detail_and_index_do_not_crash_when_related_siswa_guru_dudi_penempatan_are_soft_deleted(): void
    {
        $validator = User::factory()->create(['name' => 'Validator Lama', 'email_verified_at' => now()]);

        $aktivitas = Aktivitas::factory()->create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-05',
            'judul' => 'Aktivitas Relasi Terhapus',
            'status' => AktivitasStatus::DISETUJUI->value,
            'validated_by' => $validator->id,
            'validated_at' => now(),
        ]);

        // Soft-delete all related records to simulate orphaned/deleted master data
        $validator->delete();
        $this->siswa->delete();
        $this->guru->delete();
        $this->dudi->delete();
        $this->penempatan->delete();

        $this->actingAs($this->adminUser)
            ->get(route('admin.aktivitas.index'))
            ->assertOk()
            ->assertSee('Aktivitas Relasi Terhapus')
            ->assertSee('Andi Siswa');

        $this->actingAs($this->adminUser)
            ->get(route('admin.aktivitas.show', $aktivitas->id))
            ->assertOk()
            ->assertSee('Aktivitas Relasi Terhapus')
            ->assertSee('Andi Siswa')
            ->assertSee('Validator Lama');
    }

    public function test_super_admin_can_approve_and_reject_aktivitas_via_verify_endpoint(): void
    {
        $aktivitas = Aktivitas::factory()->create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-05',
            'judul' => 'Perbaikan Kabel LAN',
            'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
        ]);

        // Approve
        $this->actingAs($this->adminUser)
            ->from(route('admin.aktivitas.index'))
            ->patch(route('admin.aktivitas.verify', $aktivitas->id), [
                'status' => AktivitasStatus::DISETUJUI->value,
                'catatan' => 'Dokumentasi lengkap dan rapi.',
            ])
            ->assertRedirect(route('admin.aktivitas.index'))
            ->assertSessionHas('success');

        $aktivitas->refresh();
        $this->assertSame(AktivitasStatus::DISETUJUI->value, $aktivitas->status);
        $this->assertSame($this->adminUser->id, $aktivitas->validated_by);
        $this->assertSame('Dokumentasi lengkap dan rapi.', $aktivitas->catatan_guru);

        // Reject
        $this->actingAs($this->adminUser)
            ->from(route('admin.aktivitas.show', $aktivitas->id))
            ->patch(route('admin.aktivitas.verify', $aktivitas->id), [
                'status' => AktivitasStatus::DITOLAK->value,
                'catatan' => 'Foto bukti kegiatan belum sesuai.',
            ])
            ->assertRedirect(route('admin.aktivitas.show', $aktivitas->id))
            ->assertSessionHas('success');

        $aktivitas->refresh();
        $this->assertSame(AktivitasStatus::DITOLAK->value, $aktivitas->status);
        $this->assertSame('Foto bukti kegiatan belum sesuai.', $aktivitas->rejected_reason);
        $this->assertNotEmpty($aktivitas->riwayat_penolakan);
    }

    public function test_super_admin_can_open_edit_form_and_update_aktivitas(): void
    {
        $aktivitas = Aktivitas::factory()->create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-04',
            'judul' => 'Judul Sebelum Edit',
            'deskripsi' => 'Deskripsi awal',
            'status' => AktivitasStatus::DRAFT->value,
        ]);

        $this->actingAs($this->adminUser)
            ->get(route('admin.aktivitas.edit', $aktivitas->id))
            ->assertOk()
            ->assertSee('Judul Sebelum Edit');

        $photo = UploadedFile::fake()->image('bukti-baru.jpg', 800, 600);

        $this->actingAs($this->adminUser)
            ->put(route('admin.aktivitas.update', $aktivitas->id), [
                'penempatan_pkl_id' => $this->penempatan->id,
                'tanggal' => '2026-12-05',
                'jam_mulai' => '08:00',
                'jam_selesai' => '12:00',
                'judul' => 'Judul Setelah Edit Admin',
                'deskripsi' => 'Deskripsi telah diperbarui oleh Super Admin.',
                'status' => AktivitasStatus::DISETUJUI->value,
                'foto_kegiatan' => $photo,
            ])
            ->assertRedirect(route('admin.aktivitas.index'))
            ->assertSessionHas('success');

        $aktivitas->refresh();
        $this->assertSame('Judul Setelah Edit Admin', $aktivitas->judul);
        $this->assertSame('2026-12-05', $aktivitas->tanggal->format('Y-m-d'));
        $this->assertSame(AktivitasStatus::DISETUJUI->value, $aktivitas->status);
        $this->assertNotNull($aktivitas->foto_kegiatan);
        Storage::disk('public')->assertExists($aktivitas->foto_kegiatan);
    }

    public function test_super_admin_can_soft_delete_view_trashed_restore_and_force_delete_aktivitas(): void
    {
        $photoPath = UploadedFile::fake()->image('hapus.jpg', 640, 480)->store('aktivitas', 'public');

        $aktivitas = Aktivitas::factory()->create([
            'penempatan_pkl_id' => $this->penempatan->id,
            'tanggal' => '2026-12-05',
            'judul' => 'Aktivitas Akan Dihapus',
            'foto_kegiatan' => $photoPath,
            'status' => AktivitasStatus::DRAFT->value,
        ]);

        Komentar::create([
            'aktivitas_id' => $aktivitas->id,
            'isi' => 'Komentar pengujian',
            'is_internal' => false,
        ]);

        // 1. Soft delete via Aksi -> Hapus
        $this->actingAs($this->adminUser)
            ->delete(route('admin.aktivitas.destroy', $aktivitas->id))
            ->assertRedirect(route('admin.aktivitas.index'))
            ->assertSessionHas('success');

        $this->assertSoftDeleted('aktivitas', ['id' => $aktivitas->id]);

        // 2. Detail on soft-deleted row still works (no 404 / no 500)
        $this->actingAs($this->adminUser)
            ->get(route('admin.aktivitas.show', $aktivitas->id))
            ->assertOk()
            ->assertSee('Aktivitas Akan Dihapus')
            ->assertSee('Dihapus');

        // 3. Restore soft-deleted row
        $this->actingAs($this->adminUser)
            ->post(route('admin.aktivitas.restore', $aktivitas->id))
            ->assertRedirect(route('admin.aktivitas.index'))
            ->assertSessionHas('success');

        $this->assertNotSoftDeleted('aktivitas', ['id' => $aktivitas->id]);

        // 4. Soft delete again, then Force Delete permanently
        $aktivitas->delete();
        Storage::disk('public')->assertExists($photoPath);

        $this->actingAs($this->adminUser)
            ->delete(route('admin.aktivitas.force-delete', $aktivitas->id))
            ->assertRedirect(route('admin.aktivitas.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('aktivitas', ['id' => $aktivitas->id]);
        $this->assertDatabaseMissing('komentar', ['aktivitas_id' => $aktivitas->id]);
        Storage::disk('public')->assertMissing($photoPath);
    }
}
