<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Absensi;
use App\Models\Dudi;
use App\Models\DudiShift;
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

    public function test_negative_authorization_and_cross_tenant_idor_across_roles(): void
    {
        $guruUserA = User::factory()->create();
        $guruUserA->assignRole(UserRole::GURU->value);
        $guruA = Guru::create(['user_id' => $guruUserA->id, 'nip' => '198001012005011011', 'nama' => 'Guru A']);

        $guruUserB = User::factory()->create();
        $guruUserB->assignRole(UserRole::GURU->value);
        Guru::create(['user_id' => $guruUserB->id, 'nip' => '198001012005011012', 'nama' => 'Guru B']);

        $dudiUserA = User::factory()->create();
        $dudiUserA->assignRole(UserRole::DUDI->value);
        $dudiA = Dudi::create(['user_id' => $dudiUserA->id, 'nama_perusahaan' => 'PT A', 'status_aktif' => true]);

        $dudiUserB = User::factory()->create();
        $dudiUserB->assignRole(UserRole::DUDI->value);
        Dudi::create(['user_id' => $dudiUserB->id, 'nama_perusahaan' => 'PT B', 'status_aktif' => true]);

        $shiftA = DudiShift::create([
            'dudi_id' => $dudiA->id,
            'nama_shift' => 'Pagi',
            'jam_masuk' => '08:00:00',
            'jam_pulang' => '16:00:00',
            'toleransi_menit' => 15,
            'is_active' => true,
        ]);

        $jurusan = Jurusan::create(['kode' => 'TKJ', 'nama' => 'TKJ', 'is_active' => true]);
        $kelas = Kelas::create(['jurusan_id' => $jurusan->id, 'nama' => 'XII TKJ 1', 'tingkat' => 12, 'tahun_ajaran' => '2026/2027']);
        $periode = PeriodePKL::create([
            'nama' => 'Periode Uji',
            'tahun_ajaran' => '2026/2027',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'Aktif',
        ]);

        $siswaUserA = User::factory()->create();
        $siswaUserA->assignRole(UserRole::SISWA->value);
        $siswaA = Siswa::create(['user_id' => $siswaUserA->id, 'class_id' => $kelas->id, 'nis' => '2026011', 'nama' => 'Siswa A']);

        $siswaUserB = User::factory()->create();
        $siswaUserB->assignRole(UserRole::SISWA->value);
        Siswa::create(['user_id' => $siswaUserB->id, 'class_id' => $kelas->id, 'nis' => '2026012', 'nama' => 'Siswa B']);

        $penempatanA = PenempatanPKL::create([
            'siswa_id' => $siswaA->id,
            'dudi_id' => $dudiA->id,
            'guru_id' => $guruA->id,
            'periode_pkl_id' => $periode->id,
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);

        $absensiA = Absensi::create([
            'penempatan_pkl_id' => $penempatanA->id,
            'tanggal' => '2026-12-15',
            'jam_masuk' => '08:00:00',
            'status' => 'hadir',
            'status_validasi' => 'menunggu_validasi',
        ]);

        $pengajuanA = PengajuanKetidakhadiran::create([
            'penempatan_pkl_id' => $penempatanA->id,
            'tanggal' => '2026-12-16',
            'jenis' => 'izin',
            'alasan' => 'Keperluan keluarga',
            'status' => 'menunggu',
        ]);

        // 1. Unauthenticated access blocked
        $this->delete(route('admin.jurusan.force-delete', $jurusan->id))->assertRedirect(route('login'));
        $this->get(route('admin.laporan.siswa.export.pdf'))->assertRedirect(route('login'));
        $this->post(route('dudi.absensi.bulk-verify'), ['ids' => [$absensiA->id], 'status_validasi' => 'disetujui'])->assertRedirect(route('login'));

        // 2. Non-Admin blocked from Admin force-delete & export routes (403)
        $this->actingAs($guruUserB)->delete(route('admin.jurusan.force-delete', $jurusan->id))->assertForbidden();
        $this->actingAs($dudiUserB)->get(route('admin.laporan.siswa.export.excel'))->assertForbidden();
        $this->actingAs($siswaUserA)->get(route('admin.laporan.absensi.export.pdf'))->assertForbidden();

        // 3. Cross-DUDI IDOR checks (403)
        $this->actingAs($dudiUserB)->get(route('dudi.ketidakhadiran.show', $pengajuanA->id))->assertForbidden();
        $this->actingAs($dudiUserB)->post(route('dudi.ketidakhadiran.process', $pengajuanA->id), ['status' => 'disetujui'])->assertForbidden();
        $this->actingAs($dudiUserB)->delete(route('dudi.shifts.destroy', $shiftA->id))->assertForbidden();
        $this->actingAs($dudiUserB)->post(route('dudi.absensi.bulk-verify'), ['ids' => [$absensiA->id], 'status_validasi' => 'disetujui'])->assertForbidden();
        $this->actingAs($dudiUserB)->getJson(route('penilaian.ajax.attendance', $penempatanA->id))->assertForbidden();

        // 4. Cross-Guru IDOR checks (403)
        $this->actingAs($guruUserB)->get(route('guru.penempatan-pkl.location.edit', $penempatanA->id))->assertForbidden();
        $this->actingAs($guruUserB)->getJson(route('penilaian.ajax.attendance', $penempatanA->id))->assertForbidden();

        // 5. Cross-Siswa IDOR & privilege boundary checks (403)
        $this->actingAs($siswaUserB)->delete(route('siswa.ketidakhadiran.destroy', $pengajuanA->id))->assertForbidden();
        $this->actingAs($siswaUserA)->getJson(route('penilaian.ajax.attendance', $penempatanA->id))->assertForbidden();
    }

    public function test_upload_rejects_spoofed_extension_mime_mismatch_and_debug_false_hides_internal_errors(): void
    {
        $siswaUser = User::factory()->create();
        $siswaUser->assignRole(UserRole::SISWA->value);
        $jurusan = Jurusan::create(['kode' => 'MM', 'nama' => 'Multimedia', 'is_active' => true]);
        $kelas = Kelas::create(['jurusan_id' => $jurusan->id, 'nama' => 'XII MM 1', 'tingkat' => 12, 'tahun_ajaran' => '2026/2027']);
        $periode = PeriodePKL::create([
            'nama' => 'Periode Mime',
            'tahun_ajaran' => '2026/2027',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'Aktif',
        ]);
        $dudiUser = User::factory()->create();
        $dudiUser->assignRole(UserRole::DUDI->value);
        $dudi = Dudi::create(['user_id' => $dudiUser->id, 'nama_perusahaan' => 'PT Mime', 'status_aktif' => true]);
        $guruUser = User::factory()->create();
        $guruUser->assignRole(UserRole::GURU->value);
        $guru = Guru::create(['user_id' => $guruUser->id, 'nip' => '198001012005011099', 'nama' => 'Guru Mime']);
        $siswa = Siswa::create(['user_id' => $siswaUser->id, 'class_id' => $kelas->id, 'nis' => '2026099', 'nama' => 'Siswa Mime']);

        PenempatanPKL::create([
            'siswa_id' => $siswa->id,
            'dudi_id' => $dudi->id,
            'guru_id' => $guru->id,
            'periode_pkl_id' => $periode->id,
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);

        // Spoofed plain text payload disguised with .jpg extension must fail MIME validation
        $spoofed = UploadedFile::fake()->create('fake.jpg', 10, 'text/plain');

        $this->actingAs($siswaUser)
            ->post(route('siswa.ketidakhadiran.store'), [
                'tanggal' => now('Asia/Jakarta')->toDateString(),
                'jenis' => 'izin',
                'alasan' => 'Uji file spoofed mime',
                'lampiran' => $spoofed,
            ])
            ->assertSessionHasErrors('lampiran');

        // Verify APP_DEBUG=false hides internal SQL/path details on JSON error responses
        config()->set('app.debug', false);
        $res = $this->actingAs($siswaUser)->getJson('/api/v1/nonexistent-endpoint-check');
        $res->assertStatus(404);
        $this->assertStringNotContainsString('SQLSTATE', $res->getContent());
        $this->assertStringNotContainsString('C:\\laragon', $res->getContent());
    }
}
