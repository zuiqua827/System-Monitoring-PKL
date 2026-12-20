<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityAuditRemediationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_sipintu_sso_callback_rejects_missing_session_state(): void
    {
        $response = $this->get('/auth/callback?code=attacker_code_123&state=forged_state');

        $response->assertRedirect(route('login'))
            ->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_ketidakhadiran_lampiran_stored_privately_and_protected_against_idor(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $guruUser = User::factory()->create();
        $guruUser->assignRole(UserRole::GURU->value);
        $guru = Guru::create([
            'user_id' => $guruUser->id,
            'nip' => '198501012010011001',
            'nama' => 'Guru Pembimbing',
        ]);

        $dudiUserA = User::factory()->create();
        $dudiUserA->assignRole(UserRole::DUDI->value);
        $dudiA = Dudi::create([
            'user_id' => $dudiUserA->id,
            'nama_perusahaan' => 'PT Aman A',
            'status_aktif' => true,
        ]);

        $dudiUserB = User::factory()->create();
        $dudiUserB->assignRole(UserRole::DUDI->value);
        Dudi::create([
            'user_id' => $dudiUserB->id,
            'nama_perusahaan' => 'PT Lain B',
            'status_aktif' => true,
        ]);

        $jurusan = Jurusan::create(['kode' => 'RPL', 'nama' => 'RPL', 'is_active' => true]);
        $kelas = Kelas::create(['jurusan_id' => $jurusan->id, 'nama' => 'XII RPL 1', 'tingkat' => 12, 'tahun_ajaran' => '2026/2027']);
        $periode = PeriodePKL::create([
            'nama' => 'Periode 2026',
            'tahun_ajaran' => '2026/2027',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'Aktif',
        ]);

        $siswaUserA = User::factory()->create();
        $siswaUserA->assignRole(UserRole::SISWA->value);
        $siswaA = Siswa::create(['user_id' => $siswaUserA->id, 'class_id' => $kelas->id, 'nis' => '2026001', 'nama' => 'Siswa A']);

        $siswaUserB = User::factory()->create();
        $siswaUserB->assignRole(UserRole::SISWA->value);
        Siswa::create(['user_id' => $siswaUserB->id, 'class_id' => $kelas->id, 'nis' => '2026002', 'nama' => 'Siswa B']);

        $penempatan = PenempatanPKL::create([
            'siswa_id' => $siswaA->id,
            'dudi_id' => $dudiA->id,
            'guru_id' => $guru->id,
            'periode_pkl_id' => $periode->id,
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);

        $this->actingAs($siswaUserA)
            ->post(route('siswa.ketidakhadiran.store'), [
                'tanggal' => '2026-12-15',
                'jenis' => 'sakit',
                'alasan' => 'Demam tinggi perlu istirahat dokter',
                'lampiran' => UploadedFile::fake()->image('surat_dokter.jpg'),
            ])
            ->assertRedirect(route('siswa.ketidakhadiran.index'));

        $pengajuan = PengajuanKetidakhadiran::where('penempatan_pkl_id', $penempatan->id)->firstOrFail();
        $this->assertNotNull($pengajuan->lampiran);
        Storage::disk('local')->assertExists($pengajuan->lampiran);
        Storage::disk('public')->assertMissing($pengajuan->lampiran);

        // Unauthenticated user cannot access
        auth()->logout();
        $this->get(route('ketidakhadiran.lampiran', $pengajuan->id))->assertRedirect(route('login'));

        // Unrelated Siswa & DUDI receive 403
        $this->actingAs($siswaUserB)->get(route('ketidakhadiran.lampiran', $pengajuan->id))->assertForbidden();
        $this->actingAs($dudiUserB)->get(route('ketidakhadiran.lampiran', $pengajuan->id))->assertForbidden();

        // Owner Siswa, DUDI, and Guru can view
        $this->actingAs($siswaUserA)->get(route('ketidakhadiran.lampiran', $pengajuan->id))->assertOk();
        $this->actingAs($dudiUserA)->get(route('ketidakhadiran.lampiran', $pengajuan->id))->assertOk();
        $this->actingAs($guruUser)->get(route('ketidakhadiran.lampiran', $pengajuan->id))->assertOk();
    }

    public function test_account_password_change_rotates_password_and_remember_token(): void
    {
        $admin = User::factory()->create([
            'password' => Hash::make('OldPassword#2026'),
            'remember_token' => 'old_token_value',
        ]);
        $admin->assignRole(UserRole::SUPER_ADMIN->value);

        $this->actingAs($admin)
            ->put(route('account.update-password'), [
                'current_password' => 'OldPassword#2026',
                'password' => 'NewStrongPass#2026!',
                'password_confirmation' => 'NewStrongPass#2026!',
            ])
            ->assertRedirect(route('account.index'))
            ->assertSessionHas('success');

        $admin->refresh();
        $this->assertTrue(Hash::check('NewStrongPass#2026!', $admin->password));
        $this->assertNotSame('old_token_value', $admin->remember_token);
    }

    public function test_security_check_prod_command_fails_fast_when_misconfigured(): void
    {
        config()->set('app.env', 'local');
        config()->set('app.debug', true);
        config()->set('session.secure', false);

        $this->artisan('security:check-prod')->assertFailed();

        config()->set('app.env', 'production');
        config()->set('app.debug', false);
        config()->set('session.secure', true);
        config()->set('pkl.notifikasi.whatsapp_enabled', false);
        config()->set('services.sipintu.client_secret', 'client_secret_distinct_1');
        config()->set('services.sipintu.webhook_secret', 'webhook_secret_distinct_2');

        $this->artisan('security:check-prod')->assertSuccessful();
    }
}
