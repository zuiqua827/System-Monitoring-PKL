<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Absensi;
use App\Models\Dudi;
use App\Models\Guru;
use App\Models\PenempatanPKL;
use App\Models\PeriodePKL;
use App\Models\Siswa;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DudiCreationAndSipintuSyncTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        Storage::fake('local');
        Storage::fake('public');

        config([
            'services.sipintu.api_url' => 'https://sipintu.test',
            'services.sipintu.client_id' => 'test_client_id',
            'services.sipintu.client_secret' => 'test_client_secret',
            'services.sipintu.verify_ssl' => true,
        ]);

        $this->admin = User::factory()->create(['email_verified_at' => now()]);
        $this->admin->assignRole(UserRole::SUPER_ADMIN->value);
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

    public function test_admin_creates_new_dudi_with_active_login_pending_sync_and_student_can_immediately_check_in(): void
    {
        Carbon::setTestNow('2026-12-05 07:50:00');

        $response = $this->actingAs($this->admin)
            ->post(route('admin.dudi.store'), [
                'email' => 'mitra.baru@industri.id',
                'password' => 'SecretDudi123',
                'nama_perusahaan' => 'PT Mitra Mandiri Baru',
                'penanggung_jawab' => 'Bapak Hendra',
                'no_telepon' => '081298765432',
                'alamat' => 'Jl. Raya Tahunan KM 5, Jepara',
                'kecamatan' => 'Tahunan',
                'kabupaten' => 'Jepara',
                'provinsi' => 'Jawa Tengah',
                'latitude' => -6.6150000,
                'longitude' => 110.6900000,
                'status_aktif' => '1',
            ]);

        $response->assertRedirect(route('admin.dudi.index'))
            ->assertSessionHas('success');

        $dudi = Dudi::where('nama_perusahaan', 'PT Mitra Mandiri Baru')->firstOrFail();
        $this->assertSame(Dudi::SYNC_PENDING, $dudi->sync_status);
        $this->assertNull($dudi->sipintu_id);
        $this->assertNull($dudi->last_synced_at);
        $this->assertNotNull($dudi->user);
        $this->assertTrue($dudi->user->hasRole(UserRole::DUDI->value));
        $this->assertNotNull($dudi->user->email_verified_at);
        $this->assertTrue(Hash::check('SecretDudi123', (string) $dudi->user->password));

        // Student can immediately be placed and check in at this newly created DUDI while sync_status is still pending
        $guruUser = User::factory()->create(['email_verified_at' => now()]);
        $guruUser->assignRole(UserRole::GURU->value);
        $guru = Guru::factory()->create(['user_id' => $guruUser->id]);

        $periode = PeriodePKL::factory()->create([
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);

        $siswaUser = User::factory()->create(['email_verified_at' => now()]);
        $siswaUser->assignRole(UserRole::SISWA->value);
        $siswa = Siswa::factory()->create(['user_id' => $siswaUser->id]);

        $penempatan = PenempatanPKL::factory()->create([
            'periode_pkl_id' => $periode->id,
            'guru_id' => $guru->id,
            'dudi_id' => $dudi->id,
            'siswa_id' => $siswa->id,
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);

        $this->actingAs($siswaUser)
            ->post(route('siswa.absensi.check-in'), [
                'foto_base64' => $this->makePhoto(),
                'latitude' => -6.6150100,
                'longitude' => 110.6900100,
            ])
            ->assertRedirect(route('siswa.absensi.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('absensi', [
            'penempatan_pkl_id' => $penempatan->id,
            'status' => 'hadir',
        ]);
    }

    public function test_single_sync_records_failure_reason_and_succeeds_on_retry_without_touching_existing_synced_dudi(): void
    {
        // Existing DUDI already connected to SiPintu -> must stay untouched
        $existingDudiUser = User::factory()->create(['email' => 'lama@dudi.id']);
        $existingDudiUser->assignRole(UserRole::DUDI->value);
        $existingDudi = Dudi::factory()->create([
            'user_id' => $existingDudiUser->id,
            'nama_perusahaan' => 'PT Lama Terhubung',
            'sipintu_id' => '501',
            'sync_status' => Dudi::SYNC_SYNCED,
            'last_synced_at' => now()->subDay(),
        ]);

        // New pending DUDI
        $pendingUser = User::factory()->create(['email' => 'baru@dudi.id']);
        $pendingUser->assignRole(UserRole::DUDI->value);
        $pendingDudi = Dudi::factory()->create([
            'user_id' => $pendingUser->id,
            'nama_perusahaan' => 'PT Baru Pending',
            'email_perusahaan' => 'baru@dudi.id',
            'sipintu_id' => null,
            'sync_status' => Dudi::SYNC_PENDING,
        ]);

        // 1. First sync fails (HTTP 503) -> status becomes 'failed' with recorded error
        Http::fake([
            'https://sipintu.test/api/v1/sijuna/dudi' => Http::sequence()
                ->push(['message' => 'Gateway Maintenance'], 503)
                ->push([
                    'data' => [
                        'id' => 889,
                        'user_id' => 2201,
                        'nama_perusahaan' => 'PT Baru Pending',
                        'email' => 'baru@dudi.id',
                    ],
                ], 201),
        ]);

        $this->actingAs($this->admin)
            ->from(route('admin.dudi.show', $pendingDudi->id))
            ->post(route('admin.dudi.sync-sipintu', $pendingDudi->id))
            ->assertRedirect(route('admin.dudi.show', $pendingDudi->id))
            ->assertSessionHas('error');

        $pendingDudi->refresh();
        $this->assertSame(Dudi::SYNC_FAILED, $pendingDudi->sync_status);
        $this->assertStringContainsString('Gateway Maintenance', (string) $pendingDudi->sync_error);
        $this->assertNull($pendingDudi->sipintu_id);

        // 2. Retry via bulk sync-pending -> succeeds, sets sipintu_id & clears sync_error, leaves existingDudi untouched
        $this->actingAs($this->admin)
            ->post(route('admin.dudi.sync-pending'))
            ->assertRedirect(route('admin.dudi.index'))
            ->assertSessionHas('success');

        $pendingDudi->refresh();
        $this->assertSame(Dudi::SYNC_SYNCED, $pendingDudi->sync_status);
        $this->assertSame('889', $pendingDudi->sipintu_id);
        $this->assertSame('2201', $pendingDudi->sipintu_user_id);
        $this->assertNotNull($pendingDudi->last_synced_at);
        $this->assertNull($pendingDudi->sync_error);

        // Existing DUDI remains intact
        $existingDudi->refresh();
        $this->assertSame('501', $existingDudi->sipintu_id);
        $this->assertSame(Dudi::SYNC_SYNCED, $existingDudi->sync_status);
    }

    public function test_bulk_sync_reconciles_existing_remote_dudi_on_conflict_without_duplicating(): void
    {
        $user = User::factory()->create(['email' => 'hr@radenjoyo.co.id']);
        $user->assignRole(UserRole::DUDI->value);
        $dudi = Dudi::factory()->create([
            'user_id' => $user->id,
            'nama_perusahaan' => 'Raden Joyo',
            'email_perusahaan' => 'hr@radenjoyo.co.id',
            'sipintu_id' => null,
            'sync_status' => Dudi::SYNC_PENDING,
        ]);

        // Simulate 409 Conflict on POST followed by GET catalog lookup matching by email/company name
        Http::fake([
            'https://sipintu.test/api/v1/sijuna/dudi' => function (\Illuminate\Http\Client\Request $req) {
                if ($req->method() === 'POST') {
                    return Http::response(['message' => 'Company already exists'], 409);
                }

                return Http::response([
                    'data' => [
                        [
                            'id' => 777,
                            'user_id' => 3301,
                            'nama_perusahaan' => 'Raden Joyo',
                            'email' => 'hr@radenjoyo.co.id',
                            'status_aktif' => true,
                        ],
                    ],
                ], 200);
            },
            'https://sipintu.test/api/v1/sijuna/dudi?*' => Http::response([
                'data' => [
                    [
                        'id' => 777,
                        'user_id' => 3301,
                        'nama_perusahaan' => 'Raden Joyo',
                        'email' => 'hr@radenjoyo.co.id',
                        'status_aktif' => true,
                    ],
                ],
            ], 200),
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.dudi.sync-pending'))
            ->assertRedirect(route('admin.dudi.index'))
            ->assertSessionHas('success');

        $dudi->refresh();
        $this->assertSame(Dudi::SYNC_SYNCED, $dudi->sync_status);
        $this->assertSame('777', $dudi->sipintu_id);
        $this->assertSame('3301', $dudi->sipintu_user_id);
        $this->assertSame(1, Dudi::where('nama_perusahaan', 'Raden Joyo')->count());
    }
}
