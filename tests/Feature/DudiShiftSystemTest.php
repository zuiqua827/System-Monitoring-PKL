<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Absensi;
use App\Models\Dudi;
use App\Models\DudiShift;
use App\Models\Guru;
use App\Models\PenempatanPKL;
use App\Models\PeriodePKL;
use App\Models\Siswa;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DudiShiftSystemTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $dudiShiftUser;
    private Dudi $dudiShift;
    private User $dudiRegulerUser;
    private Dudi $dudiReguler;
    private Guru $guru;
    private PeriodePKL $periode;
    private User $siswaShiftUser;
    private Siswa $siswaShift;
    private PenempatanPKL $penempatanShift;
    private User $siswaRegulerUser;
    private Siswa $siswaReguler;
    private PenempatanPKL $penempatanReguler;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        Storage::fake('local');
        Storage::fake('public');

        $this->admin = User::factory()->create(['email_verified_at' => now()]);
        $this->admin->assignRole(UserRole::SUPER_ADMIN->value);

        $guruUser = User::factory()->create(['email_verified_at' => now()]);
        $guruUser->assignRole(UserRole::GURU->value);
        $this->guru = Guru::factory()->create(['user_id' => $guruUser->id]);

        // DUDI 1: Menggunakan Sistem Shift (contoh: Raden Joyo)
        $this->dudiShiftUser = User::factory()->create(['email_verified_at' => now()]);
        $this->dudiShiftUser->assignRole(UserRole::DUDI->value);
        $this->dudiShift = Dudi::factory()->create([
            'user_id' => $this->dudiShiftUser->id,
            'nama_perusahaan' => 'Raden Joyo',
            'latitude' => -6.5888900,
            'longitude' => 110.6684000,
            'jam_masuk' => '08:00:00',
            'jam_pulang' => '16:00:00',
            'is_shift' => false,
            'status_aktif' => true,
        ]);

        // DUDI 2: DUDI Reguler (Non-Shift)
        $this->dudiRegulerUser = User::factory()->create(['email_verified_at' => now()]);
        $this->dudiRegulerUser->assignRole(UserRole::DUDI->value);
        $this->dudiReguler = Dudi::factory()->create([
            'user_id' => $this->dudiRegulerUser->id,
            'nama_perusahaan' => 'PT Reguler Maju',
            'latitude' => -6.5888900,
            'longitude' => 110.6684000,
            'jam_masuk' => '08:00:00',
            'batas_terlambat' => '08:15:00',
            'batas_sangat_terlambat' => '09:00:00',
            'jam_pulang' => '16:00:00',
            'is_shift' => false,
            'status_aktif' => true,
        ]);

        $this->periode = PeriodePKL::factory()->create([
            'tanggal_mulai' => '2026-11-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);

        $this->siswaShiftUser = User::factory()->create(['email_verified_at' => now()]);
        $this->siswaShiftUser->assignRole(UserRole::SISWA->value);
        $this->siswaShift = Siswa::factory()->create(['user_id' => $this->siswaShiftUser->id]);
        $this->penempatanShift = PenempatanPKL::factory()->create([
            'periode_pkl_id' => $this->periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudiShift->id,
            'siswa_id' => $this->siswaShift->id,
            'tanggal_mulai' => '2026-11-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);

        $this->siswaRegulerUser = User::factory()->create(['email_verified_at' => now()]);
        $this->siswaRegulerUser->assignRole(UserRole::SISWA->value);
        $this->siswaReguler = Siswa::factory()->create(['user_id' => $this->siswaRegulerUser->id]);
        $this->penempatanReguler = PenempatanPKL::factory()->create([
            'periode_pkl_id' => $this->periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudiReguler->id,
            'siswa_id' => $this->siswaReguler->id,
            'tanggal_mulai' => '2026-11-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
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

    public function test_dudi_can_crud_shifts_including_overnight_and_assign_shift_to_student(): void
    {
        // 1. Create Shift Siang (normal)
        $this->actingAs($this->dudiShiftUser)
            ->post(route('dudi.shifts.store'), [
                'nama_shift' => 'Shift Siang',
                'jam_masuk' => '14:00',
                'jam_pulang' => '22:00',
                'toleransi_menit' => 15,
                'is_overnight' => false,
            ])
            ->assertRedirect(route('dudi.operasional.edit'));

        // Automatically enabled is_shift on DUDI
        $this->assertTrue((bool) $this->dudiShift->fresh()->is_shift);

        // 2. Normal shift with jam_pulang <= jam_masuk without is_overnight must fail validation
        $this->actingAs($this->dudiShiftUser)
            ->post(route('dudi.shifts.store'), [
                'nama_shift' => 'Shift Invalid',
                'jam_masuk' => '22:00',
                'jam_pulang' => '06:00',
                'is_overnight' => false,
            ])
            ->assertSessionHasErrors(['jam_pulang']);

        // 3. Create Shift Malam (overnight = true) succeeds
        $this->actingAs($this->dudiShiftUser)
            ->post(route('dudi.shifts.store'), [
                'nama_shift' => 'Shift Malam',
                'jam_masuk' => '22:00',
                'jam_pulang' => '06:00',
                'toleransi_menit' => 15,
                'is_overnight' => true,
            ])
            ->assertRedirect(route('dudi.operasional.edit'));

        $shiftSiang = DudiShift::where('dudi_id', $this->dudiShift->id)
            ->where('nama_shift', 'Shift Siang')
            ->firstOrFail();

        // 4. DUDI assigns Shift Siang to student
        $this->actingAs($this->dudiShiftUser)
            ->put(route('dudi.siswa.shift.update', $this->penempatanShift->id), [
                'shift_id' => $shiftSiang->id,
            ])
            ->assertRedirect(route('dudi.siswa.show', $this->penempatanShift->id));

        $this->assertSame($shiftSiang->id, $this->penempatanShift->fresh()->shift_id);

        // 5. Another DUDI cannot delete or assign this shift (IDOR protection)
        $this->actingAs($this->dudiRegulerUser)
            ->delete(route('dudi.shifts.destroy', $shiftSiang->id))
            ->assertForbidden();
    }

    public function test_student_in_shift_dudi_uses_assigned_shift_schedule_and_records_shift_id_on_absensi(): void
    {
        $this->dudiShift->update(['is_shift' => true]);
        $shiftSiang = DudiShift::create([
            'dudi_id' => $this->dudiShift->id,
            'nama_shift' => 'Shift Siang',
            'jam_masuk' => '14:00:00',
            'jam_pulang' => '22:00:00',
            'toleransi_menit' => 15,
            'is_overnight' => false,
            'is_active' => true,
        ]);
        $this->penempatanShift->update(['shift_id' => $shiftSiang->id]);

        // Check-in at 13:55 (before 14:00 Shift Siang start) -> MUST be 'hadir' (not terlambat despite regular jam_masuk being 08:00!)
        Carbon::setTestNow('2026-11-25 13:55:00');
        $this->actingAs($this->siswaShiftUser)
            ->post(route('siswa.absensi.check-in'), [
                'foto_base64' => $this->makePhoto(),
                'latitude' => -6.5889000,
                'longitude' => 110.6684100,
            ])
            ->assertRedirect(route('siswa.absensi.index'))
            ->assertSessionHas('success');

        $absensi = Absensi::where('penempatan_pkl_id', $this->penempatanShift->id)->firstOrFail();
        $this->assertSame($shiftSiang->id, $absensi->shift_id);
        $this->assertSame('hadir', $absensi->status);
    }

    public function test_regular_non_shift_dudi_remains_backward_compatible(): void
    {
        // Regular DUDI has is_shift = false and shift_id = null
        Carbon::setTestNow('2026-11-25 08:30:00'); // After 08:00 regular jam_masuk -> terlambat
        $this->actingAs($this->siswaRegulerUser)
            ->post(route('siswa.absensi.check-in'), [
                'foto_base64' => $this->makePhoto(),
                'latitude' => -6.5889000,
                'longitude' => 110.6684100,
            ])
            ->assertRedirect(route('siswa.absensi.index'))
            ->assertSessionHas('success');

        $absensi = Absensi::where('penempatan_pkl_id', $this->penempatanReguler->id)->firstOrFail();
        $this->assertNull($absensi->shift_id);
        $this->assertSame('terlambat', $absensi->status);
    }

    public function test_admin_can_manage_dudi_shifts_and_assign_on_penempatan(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.dudi.shifts.store', $this->dudiShift->id), [
                'nama_shift' => 'Shift Pagi Admin',
                'jam_masuk' => '07:00',
                'jam_pulang' => '15:00',
                'toleransi_menit' => 10,
                'is_overnight' => false,
            ])
            ->assertRedirect(route('admin.dudi.show', $this->dudiShift->id));

        $shift = DudiShift::where('dudi_id', $this->dudiShift->id)->firstOrFail();
        $this->assertSame('Shift Pagi Admin', $shift->nama_shift);

        // Admin views DUDI show page with shift table
        $this->actingAs($this->admin)
            ->get(route('admin.dudi.show', $this->dudiShift->id))
            ->assertOk()
            ->assertSee('Shift Pagi Admin');
    }
}
