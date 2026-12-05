<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AbsensiStatus;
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

class AbsensiStatusAndSessionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $dudiUser;
    private Dudi $dudi;
    private Guru $guru;
    private PeriodePKL $periode;
    private User $siswaUser;
    private Siswa $siswa;
    private PenempatanPKL $penempatan;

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

        $this->dudiUser = User::factory()->create(['email_verified_at' => now()]);
        $this->dudiUser->assignRole(UserRole::DUDI->value);
        $this->dudi = Dudi::factory()->create([
            'user_id' => $this->dudiUser->id,
            'nama_perusahaan' => 'PT Uji Presensi',
            'latitude' => -6.5888900,
            'longitude' => 110.6684000,
            'jam_masuk' => '08:00:00',
            'toleransi_keterlambatan' => 15,
            'batas_terlambat' => null, // Computed from jam_masuk + toleransi
            'batas_sangat_terlambat' => '09:00:00',
            'jam_pulang' => '16:00:00',
            'is_shift' => false,
            'status_aktif' => true,
        ]);

        $this->periode = PeriodePKL::factory()->create([
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);

        $this->siswaUser = User::factory()->create(['email_verified_at' => now()]);
        $this->siswaUser->assignRole(UserRole::SISWA->value);
        $this->siswa = Siswa::factory()->create(['user_id' => $this->siswaUser->id]);

        $this->penempatan = PenempatanPKL::factory()->create([
            'periode_pkl_id' => $this->periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $this->siswa->id,
            'tanggal_mulai' => '2026-12-01',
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

    public function test_regular_check_in_within_tolerance_is_hadir_and_checkout_with_empty_jam_pulang_succeeds(): void
    {
        // Configure DUDI with empty jam_pulang to test safe fallback
        $this->dudi->update([
            'jam_masuk' => '08:00:00',
            'jam_pulang' => '',
        ]);

        // Also verify determineCheckOutStatus handles null jam_pulang safely
        $nullOutStatus = app(\App\Services\Interfaces\AbsensiServiceInterface::class)
            ->determineCheckOutStatus(Carbon::parse('2026-12-05 16:15:00', 'Asia/Jakarta'), null, '2026-12-05');
        $this->assertSame('Tepat Waktu', $nullOutStatus['status']);

        // Check in at 08:10 (within 15-minute tolerance of 08:00) -> MUST be 'hadir' (Tepat Waktu)
        Carbon::setTestNow('2026-12-05 08:10:00');
        $this->actingAs($this->siswaUser)
            ->post(route('siswa.absensi.check-in'), [
                'foto_base64' => $this->makePhoto(),
                'latitude' => -6.5889000,
                'longitude' => 110.6684100,
            ])
            ->assertRedirect(route('siswa.absensi.index'))
            ->assertSessionHas('success');

        $absensi = Absensi::where('penempatan_pkl_id', $this->penempatan->id)->firstOrFail();
        $this->assertSame('hadir', $absensi->status);
        $this->assertNull($absensi->keterangan);

        // Duplicate Check-In blocked
        $this->actingAs($this->siswaUser)
            ->post(route('siswa.absensi.check-in'), [
                'foto_base64' => $this->makePhoto(),
                'latitude' => -6.5889000,
                'longitude' => 110.6684100,
            ])
            ->assertSessionHas('error');

        // Check-Out succeeds even when DUDI jam_pulang is null (uses safe default 16:00:00)
        Carbon::setTestNow('2026-12-05 16:15:00');
        $this->actingAs($this->siswaUser)
            ->post(route('siswa.absensi.check-out'), [
                'foto_base64' => $this->makePhoto(),
                'latitude' => -6.5889000,
                'longitude' => 110.6684100,
            ])
            ->assertRedirect(route('siswa.absensi.index'))
            ->assertSessionHas('success');

        $this->assertNotNull($absensi->fresh()->jam_keluar);

        // Duplicate Check-Out blocked
        $this->actingAs($this->siswaUser)
            ->post(route('siswa.absensi.check-out'), [
                'foto_base64' => $this->makePhoto(),
                'latitude' => -6.5889000,
                'longitude' => 110.6684100,
            ])
            ->assertSessionHas('error');
    }

    public function test_late_and_very_late_status_calculation_and_consistent_badges_across_dashboards(): void
    {
        // Check in at 08:25 (after 08:15 tolerance, before 09:00) -> terlambat
        Carbon::setTestNow('2026-12-05 08:25:00');
        $this->actingAs($this->siswaUser)
            ->post(route('siswa.absensi.check-in'), [
                'foto_base64' => $this->makePhoto(),
                'latitude' => -6.5889000,
                'longitude' => 110.6684100,
            ])
            ->assertRedirect(route('siswa.absensi.index'));

        $absensi = Absensi::where('penempatan_pkl_id', $this->penempatan->id)->firstOrFail();
        $this->assertSame('terlambat', $absensi->status);
        $this->assertNull($absensi->keterangan);

        // Check consistent display badge across Siswa, DUDI, and Admin views
        $badge = AbsensiStatus::resolveDisplayBadge($absensi->status, $absensi->keterangan);
        $this->assertSame('Terlambat', $badge['label']);

        $this->actingAs($this->siswaUser)->get(route('siswa.absensi.index'))->assertOk()->assertSee('Terlambat');
        $this->actingAs($this->dudiUser)->get(route('dudi.absensi.index'))->assertOk()->assertSee('Terlambat');
        $this->actingAs($this->admin)->get(route('admin.absensi.index'))->assertOk()->assertSee('Terlambat');

        // Complete check-out on 2026-12-05 before next day's check-in
        Carbon::setTestNow('2026-12-05 16:05:00');
        $this->actingAs($this->siswaUser)
            ->post(route('siswa.absensi.check-out'), [
                'foto_base64' => $this->makePhoto(),
                'latitude' => -6.5889000,
                'longitude' => 110.6684100,
            ])
            ->assertRedirect(route('siswa.absensi.index'));

        // Next day: check in at 09:05 -> terlambat + 'Sangat Terlambat'
        Carbon::setTestNow('2026-12-06 09:05:00');
        $this->actingAs($this->siswaUser)
            ->post(route('siswa.absensi.check-in'), [
                'foto_base64' => $this->makePhoto(),
                'latitude' => -6.5889000,
                'longitude' => 110.6684100,
            ])
            ->assertRedirect(route('siswa.absensi.index'));

        $lateAbsensi = Absensi::where('penempatan_pkl_id', $this->penempatan->id)
            ->whereDate('tanggal', '2026-12-06')
            ->firstOrFail();

        $this->assertSame('terlambat', $lateAbsensi->status);
        $this->assertSame('Sangat Terlambat', $lateAbsensi->keterangan);
        $this->actingAs($this->dudiUser)->get(route('dudi.absensi.index'))->assertOk()->assertSee('Sangat Terlambat');
        $this->actingAs($this->admin)->get(route('admin.absensi.index'))->assertOk()->assertSee('Sangat Terlambat');
    }

    public function test_overnight_shift_check_in_before_midnight_and_check_out_after_midnight_succeeds(): void
    {
        $this->dudi->update(['is_shift' => true]);
        $shiftMalam = DudiShift::create([
            'dudi_id' => $this->dudi->id,
            'nama_shift' => 'Shift Malam',
            'jam_masuk' => '22:00:00',
            'jam_pulang' => '06:00:00',
            'toleransi_menit' => 15,
            'is_overnight' => true,
            'is_active' => true,
        ]);
        $this->penempatan->update(['shift_id' => $shiftMalam->id]);

        // Check in at 22:10 on 2026-12-05 (within 15-min tolerance of 22:00) -> hadir
        Carbon::setTestNow('2026-12-05 22:10:00');
        $this->actingAs($this->siswaUser)
            ->post(route('siswa.absensi.check-in'), [
                'foto_base64' => $this->makePhoto(),
                'latitude' => -6.5889000,
                'longitude' => 110.6684100,
            ])
            ->assertRedirect(route('siswa.absensi.index'))
            ->assertSessionHas('success');

        $absensi = Absensi::where('penempatan_pkl_id', $this->penempatan->id)->firstOrFail();
        $this->assertSame('hadir', $absensi->status);
        $this->assertSame($shiftMalam->id, $absensi->shift_id);

        // Next morning at 06:05 on 2026-12-06 (past midnight!):
        // UI state MUST recognize open check-in session and allow Check-Out (not stuck!)
        Carbon::setTestNow('2026-12-06 06:05:00');
        $this->actingAs($this->siswaUser)
            ->get(route('siswa.absensi.index'))
            ->assertOk()
            ->assertSee('✓ Check In')
            ->assertSee('Pilih Check Out untuk melanjutkan');

        $this->actingAs($this->siswaUser)
            ->post(route('siswa.absensi.check-out'), [
                'foto_base64' => $this->makePhoto(),
                'latitude' => -6.5889000,
                'longitude' => 110.6684100,
            ])
            ->assertRedirect(route('siswa.absensi.index'))
            ->assertSessionHas('success');

        $fresh = $absensi->fresh();
        $this->assertNotNull($fresh->jam_keluar);
        $this->assertSame('06:05:00', $fresh->jam_keluar->format('H:i:s'));

        // Status details must evaluate overnight check-out at 06:05 >= 06:00 as 'Tepat Waktu'
        $details = $fresh->getPresensiStatusDetails($this->dudi);
        $this->assertSame('Tepat Waktu', $details['check_out']['status']);
    }
}
