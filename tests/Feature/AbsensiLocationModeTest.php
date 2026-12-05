<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Absensi;
use App\Models\Dudi;
use App\Models\Guru;
use App\Models\PenempatanPKL;
use App\Models\PenempatanPKLLocationLog;
use App\Models\PeriodePKL;
use App\Models\Siswa;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed(RoleAndPermissionSeeder::class);
    Storage::fake('local');
    Storage::fake('public');
    Carbon::setTestNow('2026-11-25 07:45:00');
});

function makeLocationTestCameraBase64(): string
{
    $img = imagecreatetruecolor(100, 100);
    ob_start();
    imagejpeg($img, null, 85);
    $bytes = ob_get_clean();
    imagedestroy($img);

    return 'data:image/jpeg;base64,' . base64_encode((string) $bytes);
}

afterEach(function (): void {
    Carbon::setTestNow();
});

function createLocationTestContext(): array
{
    $admin = User::factory()->create(['name' => 'Admin Lokasi', 'email_verified_at' => now()]);
    $admin->assignRole(UserRole::SUPER_ADMIN->value);

    $guruUserA = User::factory()->create(['name' => 'Guru Pembimbing A', 'email_verified_at' => now()]);
    $guruUserA->assignRole(UserRole::GURU->value);
    $guruA = Guru::factory()->create(['user_id' => $guruUserA->id, 'nama' => 'Guru Pembimbing A']);

    $guruUserB = User::factory()->create(['name' => 'Guru Pembimbing B', 'email_verified_at' => now()]);
    $guruUserB->assignRole(UserRole::GURU->value);
    $guruB = Guru::factory()->create(['user_id' => $guruUserB->id, 'nama' => 'Guru Pembimbing B']);

    $dudiUser = User::factory()->create(['name' => 'PT Lokasi Maju', 'email_verified_at' => now()]);
    $dudiUser->assignRole(UserRole::DUDI->value);
    // DUDI office coordinates around Jepara (-6.5888900, 110.6684000)
    $dudi = Dudi::factory()->create([
        'user_id' => $dudiUser->id,
        'nama_perusahaan' => 'PT Lokasi Maju',
        'latitude' => -6.5888900,
        'longitude' => 110.6684000,
        'jam_masuk' => '08:00:00',
        'batas_terlambat' => '08:15:00',
        'batas_sangat_terlambat' => '09:00:00',
        'jam_pulang' => '16:00:00',
        'status_aktif' => true,
    ]);

    $siswaUserA = User::factory()->create(['name' => 'Siswa WFO/WFH A', 'email_verified_at' => now()]);
    $siswaUserA->assignRole(UserRole::SISWA->value);
    $siswaA = Siswa::factory()->create(['user_id' => $siswaUserA->id, 'nama' => 'Siswa A']);

    $siswaUserB = User::factory()->create(['name' => 'Siswa Independen B', 'email_verified_at' => now()]);
    $siswaUserB->assignRole(UserRole::SISWA->value);
    $siswaB = Siswa::factory()->create(['user_id' => $siswaUserB->id, 'nama' => 'Siswa B']);

    $periode = PeriodePKL::factory()->create([
        'tanggal_mulai' => '2026-11-01',
        'tanggal_selesai' => '2026-12-31',
        'status' => 'aktif',
    ]);

    $penempatanA = PenempatanPKL::factory()->create([
        'periode_pkl_id' => $periode->id,
        'guru_id' => $guruA->id,
        'dudi_id' => $dudi->id,
        'siswa_id' => $siswaA->id,
        'tanggal_mulai' => '2026-11-01',
        'tanggal_selesai' => '2026-12-31',
        'status' => 'aktif',
        'mode_kerja' => 'WFO',
        'validasi_lokasi' => true,
    ]);

    $penempatanB = PenempatanPKL::factory()->create([
        'periode_pkl_id' => $periode->id,
        'guru_id' => $guruB->id,
        'dudi_id' => $dudi->id,
        'siswa_id' => $siswaB->id,
        'tanggal_mulai' => '2026-11-01',
        'tanggal_selesai' => '2026-12-31',
        'status' => 'aktif',
        'mode_kerja' => 'WFO',
        'validasi_lokasi' => true,
    ]);

    return compact(
        'admin',
        'guruUserA',
        'guruA',
        'guruUserB',
        'guruB',
        'dudiUser',
        'dudi',
        'siswaUserA',
        'siswaA',
        'siswaUserB',
        'siswaB',
        'periode',
        'penempatanA',
        'penempatanB',
    );
}

it('rejects missing GPS coordinates, enforces DUDI geofence radius when configured, and stores check-in & check-out coordinates', function (): void {
    $ctx = createLocationTestContext();
    $photo = makeLocationTestCameraBase64();

    // 1. Missing/null GPS coordinates rejected on Check-In
    $missingGps = $this->actingAs($ctx['siswaUserA'])
        ->post(route('siswa.absensi.check-in'), [
            'foto_base64' => $photo,
        ]);

    $missingGps->assertRedirect();
    expect(session('error'))->toContain('Koordinat lokasi GPS wajib dikirim')
        ->and(Absensi::query()->where('penempatan_pkl_id', $ctx['penempatanA']->id)->count())->toBe(0);

    // 2. Outside 100m DUDI radius (~1.1 km away) rejected cleanly
    $outside = $this->actingAs($ctx['siswaUserA'])
        ->post(route('siswa.absensi.check-in'), [
            'foto_base64' => $photo,
            'latitude' => -6.5990000,
            'longitude' => 110.6684000,
            'accuracy' => 10,
        ]);

    $outside->assertRedirect();
    expect(session('error'))->toContain('maksimal 100 m')
        ->and(Absensi::query()->where('penempatan_pkl_id', $ctx['penempatanA']->id)->count())->toBe(0);

    // 3. Inside DUDI radius (~13m away) succeeds and stores coordinates & accuracy
    $inside = $this->actingAs($ctx['siswaUserA'])
        ->post(route('siswa.absensi.check-in'), [
            'foto_base64' => $photo,
            'latitude' => -6.5890000,
            'longitude' => 110.6684500,
            'accuracy' => 12,
        ]);

    $inside->assertRedirect(route('siswa.absensi.index'))
        ->assertSessionHas('success');

    $absensi = Absensi::query()->where('penempatan_pkl_id', $ctx['penempatanA']->id)->first();
    expect($absensi)->not->toBeNull()
        ->and($absensi->status)->toBe('hadir')
        ->and((float) $absensi->latitude_masuk)->toEqualWithDelta(-6.5890000, 0.00001)
        ->and((float) $absensi->longitude_masuk)->toEqualWithDelta(110.6684500, 0.00001)
        ->and((float) $absensi->accuracy)->toBe(12.0)
        ->and($absensi->radius)->toBe(100)
        ->and((float) $absensi->jarak)->toBeLessThanOrEqual(100.0)
        ->and($absensi->validasi_lokasi_aktif)->toBeTrue()
        ->and($absensi->lokasi_valid)->toBeTrue();

    // 4. Check-Out without GPS coordinates is ALSO prevented
    Carbon::setTestNow('2026-11-25 16:05:00');
    $checkOutNoGps = $this->actingAs($ctx['siswaUserA'])
        ->post(route('siswa.absensi.check-out'), [
            'foto_base64' => $photo,
        ]);
    $checkOutNoGps->assertRedirect();
    expect(session('error'))->toContain('Koordinat lokasi GPS wajib dikirim')
        ->and($absensi->fresh()->jam_keluar)->toBeNull();

    // 5. Check-Out outside radius rejected
    $checkOutOutside = $this->actingAs($ctx['siswaUserA'])
        ->post(route('siswa.absensi.check-out'), [
            'foto_base64' => $photo,
            'latitude' => -6.6200000,
            'longitude' => 110.6684000,
        ]);
    $checkOutOutside->assertRedirect();
    expect(session('error'))->toContain('maksimal 100 m')
        ->and($absensi->fresh()->jam_keluar)->toBeNull();

    // 6. Check-Out inside radius succeeds and saves latitude_keluar & longitude_keluar
    $checkOutInside = $this->actingAs($ctx['siswaUserA'])
        ->post(route('siswa.absensi.check-out'), [
            'foto_base64' => $photo,
            'latitude' => -6.5889500,
            'longitude' => 110.6684100,
            'accuracy' => 8,
        ]);

    $checkOutInside->assertRedirect(route('siswa.absensi.index'))
        ->assertSessionHas('success');

    $fresh = $absensi->fresh();
    expect($fresh->jam_keluar)->not->toBeNull()
        ->and((float) $fresh->latitude_keluar)->toEqualWithDelta(-6.5889500, 0.00001)
        ->and((float) $fresh->longitude_keluar)->toEqualWithDelta(110.6684100, 0.00001);
});

it('provides safe fallback when DUDI coordinates are null without blocking student while still requiring student GPS', function (): void {
    $ctx = createLocationTestContext();
    $photo = makeLocationTestCameraBase64();

    // Set DUDI coordinates to null (unconfigured DUDI)
    $ctx['dudi']->update([
        'latitude' => null,
        'longitude' => null,
    ]);

    // Missing student GPS is still prevented even when DUDI coordinates are null
    $noGps = $this->actingAs($ctx['siswaUserA'])
        ->post(route('siswa.absensi.check-in'), [
            'foto_base64' => $photo,
        ]);
    $noGps->assertRedirect();
    expect(session('error'))->toContain('Koordinat lokasi GPS wajib dikirim')
        ->and(Absensi::query()->where('penempatan_pkl_id', $ctx['penempatanA']->id)->count())->toBe(0);

    // Valid student GPS succeeds without radius blocking and saves coordinates
    $checkIn = $this->actingAs($ctx['siswaUserA'])
        ->post(route('siswa.absensi.check-in'), [
            'foto_base64' => $photo,
            'latitude' => -6.7000000,
            'longitude' => 110.7500000,
            'accuracy' => 15,
        ]);

    $checkIn->assertRedirect(route('siswa.absensi.index'))
        ->assertSessionHas('success');

    $absensi = Absensi::query()->where('penempatan_pkl_id', $ctx['penempatanA']->id)->first();
    expect($absensi)->not->toBeNull()
        ->and((float) $absensi->latitude_masuk)->toEqualWithDelta(-6.7000000, 0.00001)
        ->and((float) $absensi->longitude_masuk)->toEqualWithDelta(110.7500000, 0.00001)
        ->and($absensi->jarak)->toBeNull()
        ->and($absensi->radius)->toBeNull()
        ->and($absensi->di_luar_radius)->toBeFalse()
        ->and($absensi->lokasi_valid)->toBeTrue();

    // Check-out also succeeds and stores coordinates
    Carbon::setTestNow('2026-11-25 16:10:00');
    $this->actingAs($ctx['siswaUserA'])
        ->post(route('siswa.absensi.check-out'), [
            'foto_base64' => $photo,
            'latitude' => -6.7000500,
            'longitude' => 110.7500500,
            'accuracy' => 11,
        ])
        ->assertRedirect(route('siswa.absensi.index'))
        ->assertSessionHas('success');

    $fresh = $absensi->fresh();
    expect($fresh->jam_keluar)->not->toBeNull()
        ->and((float) $fresh->latitude_keluar)->toEqualWithDelta(-6.7000500, 0.00001)
        ->and((float) $fresh->longitude_keluar)->toEqualWithDelta(110.7500500, 0.00001);
});

it('validates WFH attendance against approved WFH coordinates and allows placement geofence override', function (): void {
    $ctx = createLocationTestContext();
    $photo = makeLocationTestCameraBase64();

    // Validation rejects enabling WFH + geofence without WFH coordinates on admin/guru form
    $invalidReq = $this->actingAs($ctx['guruUserA'])
        ->put(route('guru.penempatan-pkl.location.update', $ctx['penempatanA']), [
            'mode_kerja' => 'WFH',
            'validasi_lokasi' => '1',
            'reason' => 'Coba WFH tanpa titik rumah',
        ]);
    $invalidReq->assertSessionHasErrors(['wfh_latitude', 'wfh_longitude']);

    // Guru Pembimbing sets approved WFH spot in Semarang (~55 km from DUDI Jepara)
    $this->actingAs($ctx['guruUserA'])
        ->put(route('guru.penempatan-pkl.location.update', $ctx['penempatanA']), [
            'mode_kerja' => 'WFH',
            'validasi_lokasi' => '1',
            'wfh_latitude' => -6.9666670,
            'wfh_longitude' => 110.4166640,
            'wfh_radius' => 150,
            'wfh_alamat' => 'Rumah Siswa, Semarang',
            'reason' => 'Siswa bertugas WFH proyek remote',
        ])
        ->assertRedirect(route('guru.penempatan-pkl.location.edit', $ctx['penempatanA']))
        ->assertSessionHas('success');

    // Submitting far from WFH spot is rejected
    $outsideWfh = $this->actingAs($ctx['siswaUserA'])
        ->post(route('siswa.absensi.check-in'), [
            'foto_base64' => $photo,
            'latitude' => -6.5888900,
            'longitude' => 110.6684000,
        ]);
    $outsideWfh->assertRedirect();
    expect(session('error'))->toContain('maksimal 150 m')
        ->and(Absensi::query()->where('penempatan_pkl_id', $ctx['penempatanA']->id)->count())->toBe(0);

    // Submitting within approved WFH radius succeeds
    $atWfh = $this->actingAs($ctx['siswaUserA'])
        ->post(route('siswa.absensi.check-in'), [
            'foto_base64' => $photo,
            'latitude' => -6.9667000,
            'longitude' => 110.4167000,
            'accuracy' => 9,
        ]);
    $atWfh->assertRedirect(route('siswa.absensi.index'))
        ->assertSessionHas('success');

    $absensi = Absensi::query()->where('penempatan_pkl_id', $ctx['penempatanA']->id)->first();
    expect($absensi)->not->toBeNull()
        ->and($absensi->mode_kerja)->toBe('WFH')
        ->and($absensi->radius)->toBe(150)
        ->and((float) $absensi->latitude_masuk)->toEqualWithDelta(-6.9667000, 0.00001);
});

it('enforces core placement, schedule lateness, duplicate protections, and renders GPS & camera controls in UI', function (): void {
    $ctx = createLocationTestContext();
    $photo = makeLocationTestCameraBase64();

    // Render UI before check-in: must display GPS status indicators, camera switch button, and hidden coordinate inputs
    $this->actingAs($ctx['siswaUserA'])
        ->get(route('siswa.absensi.index'))
        ->assertOk()
        ->assertSee('Status Lokasi GPS')
        ->assertSee('Mencari lokasi...')
        ->assertSee('Coba Lagi GPS')
        ->assertSee('Ganti Kamera')
        ->assertSee('id="latitude"', false)
        ->assertSee('id="longitude"', false)
        ->assertSee('id="accuracy"', false);

    // Verify JS module contains FR-01 non-mirrored capture & FR-02 high-accuracy geolocation
    $cameraJs = (string) file_get_contents(resource_path('js/absensi-camera.js'));
    expect($cameraJs)->toContain('enableHighAccuracy: true')
        ->and($cameraJs)->toContain('context.setTransform(1, 0, 0, 1, 0, 0)')
        ->and($cameraJs)->toContain('scaleX(-1)')
        ->and($cameraJs)->toContain('Lokasi terkunci');

    // Late check-in (08:30 vs jam_masuk 08:00) STILL enforces schedule lateness
    Carbon::setTestNow('2026-11-25 08:30:00');
    $firstCheckIn = $this->actingAs($ctx['siswaUserA'])
        ->post(route('siswa.absensi.check-in'), [
            'foto_base64' => $photo,
            'latitude' => -6.5889000,
            'longitude' => 110.6684100,
        ]);

    $firstCheckIn->assertRedirect(route('siswa.absensi.index'))
        ->assertSessionHas('success');

    $absensi = Absensi::query()->where('penempatan_pkl_id', $ctx['penempatanA']->id)->first();
    expect($absensi)->not->toBeNull()
        ->and($absensi->status)->toBe('terlambat');

    // Duplicate Check-In on same day is blocked
    $duplicate = $this->actingAs($ctx['siswaUserA'])
        ->post(route('siswa.absensi.check-in'), [
            'foto_base64' => $photo,
            'latitude' => -6.5889000,
            'longitude' => 110.6684100,
        ]);
    $duplicate->assertRedirect();
    expect(session('error'))->toContain('sudah melakukan Check In hari ini');

    // Core check: future placement cannot check in
    $ctx['penempatanB']->update([
        'tanggal_mulai' => '2026-12-01',
        'tanggal_selesai' => '2026-12-31',
    ]);
    $outOfSchedule = $this->actingAs($ctx['siswaUserB'])
        ->post(route('siswa.absensi.check-in'), [
            'foto_base64' => $photo,
            'latitude' => -6.5889000,
            'longitude' => 110.6684100,
        ]);
    $outOfSchedule->assertRedirect();
    expect(session('error'))->toContain('belum dimulai')
        ->and(Absensi::query()->where('penempatan_pkl_id', $ctx['penempatanB']->id)->count())->toBe(0);
});

it('forbids Siswa, DUDI, and unrelated Guru from modifying location mode and logs full location audit history', function (): void {
    $ctx = createLocationTestContext();

    $payload = [
        'mode_kerja' => 'WFH',
        'validasi_lokasi' => '0',
        'reason' => 'Percobaan ubah ilegal',
    ];

    // Siswa forbidden on Admin & Guru routes
    $this->actingAs($ctx['siswaUserA'])
        ->put(route('admin.penempatan-pkl.location.update', $ctx['penempatanA']), $payload)
        ->assertStatus(403);
    $this->actingAs($ctx['siswaUserA'])
        ->put(route('guru.penempatan-pkl.location.update', $ctx['penempatanA']), $payload)
        ->assertStatus(403);

    // DUDI forbidden on Admin & Guru routes
    $this->actingAs($ctx['dudiUser'])
        ->put(route('admin.penempatan-pkl.location.update', $ctx['penempatanA']), $payload)
        ->assertStatus(403);
    $this->actingAs($ctx['dudiUser'])
        ->put(route('guru.penempatan-pkl.location.update', $ctx['penempatanA']), $payload)
        ->assertStatus(403);

    // Guru B cannot edit placement belonging to Guru A
    $this->actingAs($ctx['guruUserB'])
        ->get(route('guru.penempatan-pkl.location.edit', $ctx['penempatanA']))
        ->assertStatus(403);
    $this->actingAs($ctx['guruUserB'])
        ->put(route('guru.penempatan-pkl.location.update', $ctx['penempatanA']), $payload)
        ->assertStatus(403);

    // Zero illegal logs recorded
    expect(PenempatanPKLLocationLog::query()->count())->toBe(0);

    // Super Admin changes WFO -> WFH and logs full before/after audit trail
    $this->actingAs($ctx['admin'])
        ->put(route('admin.penempatan-pkl.location.update', $ctx['penempatanA']), [
            'mode_kerja' => 'WFH',
            'validasi_lokasi' => '1',
            'wfh_latitude' => -6.5500000,
            'wfh_longitude' => 110.6700000,
            'wfh_radius' => 120,
            'wfh_alamat' => 'Posko Kegiatan Sekolah',
            'reason' => 'Penugasan proyek sekolah selama 3 hari',
        ])
        ->assertRedirect(route('admin.penempatan-pkl.location.edit', $ctx['penempatanA']));

    /** @var PenempatanPKLLocationLog|null $log */
    $log = PenempatanPKLLocationLog::query()->first();
    expect($log)->not->toBeNull()
        ->and($log->penempatan_pkl_id)->toBe($ctx['penempatanA']->id)
        ->and($log->changed_by)->toBe($ctx['admin']->id)
        ->and($log->changed_by_name)->toBe($ctx['admin']->name)
        ->and($log->changed_by_role)->toBe(UserRole::SUPER_ADMIN->value)
        ->and($log->old_values['mode_kerja'])->toBe('WFO')
        ->and($log->old_values['validasi_lokasi'])->toBeTrue()
        ->and($log->new_values['mode_kerja'])->toBe('WFH')
        ->and($log->new_values['wfh_radius'])->toBe(120)
        ->and($log->reason)->toBe('Penugasan proyek sekolah selama 3 hari');

    // UI pages render location history & management forms properly for Admin and Guru A
    $this->actingAs($ctx['admin'])
        ->get(route('admin.penempatan-pkl.location.edit', $ctx['penempatanA']))
        ->assertOk()
        ->assertSee('Penugasan proyek sekolah selama 3 hari')
        ->assertSee('Admin Lokasi');

    $this->actingAs($ctx['guruUserA'])
        ->get(route('guru.penempatan-pkl.index'))
        ->assertOk()
        ->assertSee('Siswa A')
        ->assertSee('WFH');
});
