<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\ValidasiStatus;
use App\Models\Absensi;
use App\Models\Dudi;
use App\Models\Guru;
use App\Models\PenempatanPKL;
use App\Models\Penilaian;
use App\Models\PeriodePKL;
use App\Models\Siswa;
use App\Models\User;
use App\Services\PenilaianService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SiswaPenilaianTest extends TestCase
{
    use RefreshDatabase;

    private User $siswaUserA;
    private Siswa $siswaA;
    private User $siswaUserB;
    private Siswa $siswaB;
    private User $guruUser;
    private Guru $guru;
    private User $dudiUser;
    private Dudi $dudi;
    private PeriodePKL $periode;
    private PenempatanPKL $penempatanA;
    private PenempatanPKL $penempatanB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);

        $this->guruUser = User::factory()->create(['name' => 'Guru Pembimbing A', 'email_verified_at' => now()]);
        $this->guruUser->assignRole(UserRole::GURU->value);
        $this->guru = Guru::factory()->create(['user_id' => $this->guruUser->id, 'nama' => 'Guru Pembimbing A']);

        $this->dudiUser = User::factory()->create(['name' => 'Mentor PT Maju', 'email_verified_at' => now()]);
        $this->dudiUser->assignRole(UserRole::DUDI->value);
        $this->dudi = Dudi::factory()->create([
            'user_id' => $this->dudiUser->id,
            'nama_perusahaan' => 'PT Maju Karya',
            'hari_operasional' => ['senin', 'selasa', 'rabu', 'kamis', 'jumat'],
            'status_aktif' => true,
        ]);

        $this->periode = PeriodePKL::factory()->create([
            'nama' => 'PKL Semester Ganjil 2026',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);

        $this->siswaUserA = User::factory()->create(['name' => 'Siswa A', 'email_verified_at' => now()]);
        $this->siswaUserA->assignRole(UserRole::SISWA->value);
        $this->siswaA = Siswa::factory()->create(['user_id' => $this->siswaUserA->id, 'nama' => 'Siswa A']);

        $this->siswaUserB = User::factory()->create(['name' => 'Siswa B', 'email_verified_at' => now()]);
        $this->siswaUserB->assignRole(UserRole::SISWA->value);
        $this->siswaB = Siswa::factory()->create(['user_id' => $this->siswaUserB->id, 'nama' => 'Siswa B']);

        $this->penempatanA = PenempatanPKL::factory()->create([
            'periode_pkl_id' => $this->periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $this->siswaA->id,
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);

        $this->penempatanB = PenempatanPKL::factory()->create([
            'periode_pkl_id' => $this->periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
            'siswa_id' => $this->siswaB->id,
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-31',
            'status' => 'aktif',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_siswa_without_penempatan_or_empty_penilaian_renders_without_null_pointer_errors(): void
    {
        // 1. Siswa without penempatan PKL
        $emptyUser = User::factory()->create(['name' => 'Siswa Baru', 'email_verified_at' => now()]);
        $emptyUser->assignRole(UserRole::SISWA->value);
        Siswa::factory()->create(['user_id' => $emptyUser->id, 'nama' => 'Siswa Baru']);

        $this->actingAs($emptyUser)->get(route('siswa.penilaian.index'))
            ->assertOk()
            ->assertSee('Anda tidak memiliki penempatan PKL yang aktif.')
            ->assertSee('Belum ada data penilaian.');

        $this->actingAs($emptyUser)->get(route('siswa.dashboard'))
            ->assertOk()
            ->assertSee('Belum Ada Penempatan PKL');

        // 2. Siswa A with active penempatan but NO penilaian yet
        $this->actingAs($this->siswaUserA)->get(route('siswa.penilaian.index'))
            ->assertOk()
            ->assertSee('Penempatan Aktif: PT Maju Karya')
            ->assertSee('Belum ada data penilaian.');

        $this->actingAs($this->siswaUserA)->get(route('siswa.dashboard'))
            ->assertOk()
            ->assertDontSee('Nilai Akhir');

        // 3. Penilaian exists as incomplete draft with null aspects, null nilai_akhir, null predikat, null penilai
        $incomplete = Penilaian::create([
            'penempatan_pkl_id' => $this->penempatanA->id,
            'dinilai_oleh' => null,
            'nilai_kehadiran' => null,
            'nilai_kerjasama' => null,
            'nilai_komunikasi' => null,
            'nilai_problem_solving' => null,
            'nilai_teknis' => null,
            'nilai_inisiatif' => null,
            'nilai_akhir' => null,
            'predikat' => null,
            'status' => 'draft',
            'tanggal_penilaian' => null,
            'catatan' => null,
        ]);

        $this->actingAs($this->siswaUserA)->get(route('siswa.penilaian.index'))
            ->assertOk()
            ->assertSee('Draft');

        $showResp = $this->actingAs($this->siswaUserA)->get(route('siswa.penilaian.show', $incomplete->id));
        $showResp->assertOk();
        $showResp->assertSee('Draft');
        $showResp->assertSee('Deskripsi nilai akhir akan tersedia setelah seluruh aspek penilaian lengkap.');
        $showResp->assertSee('Belum ada catatan dari DUDI.');
        // Empty aspects should NOT use alarming red D-grade badge classes
        $showResp->assertDontSee('bg-red-100 text-red-800');
    }

    public function test_siswa_can_view_complete_penilaian_with_accurate_predikat_a_plus_and_dashboard_card(): void
    {
        // On 2026-12-01 (Tuesday, 1 elapsed operational day in period 2026-12-01..2026-12-31 -> total_hari wajib evaluated: Wait!
        // Remember calculateKehadiranScore uses total_hari = evaluated days or total wajib? Let's test real DUDI store + finalize!)
        Carbon::setTestNow('2026-12-01 16:30:00');
        $this->periode->update(['tanggal_selesai' => '2026-12-01']);
        $this->penempatanA->update(['tanggal_selesai' => '2026-12-01']);

        Absensi::create([
            'penempatan_pkl_id' => $this->penempatanA->id,
            'tanggal' => '2026-12-01',
            'jam_masuk' => '07:50:00',
            'jam_keluar' => '16:10:00',
            'status' => 'hadir',
            'status_validasi' => ValidasiStatus::DISETUJUI->value,
        ]);

        // DUDI scores all 5 competency aspects high -> auto attendance score 100
        $this->actingAs($this->dudiUser)
            ->post(route('dudi.penilaian.store'), [
                'penempatan_pkl_id' => $this->penempatanA->id,
                'nilai_kerjasama' => 96,
                'nilai_komunikasi' => 95,
                'nilai_problem_solving' => 95,
                'nilai_teknis' => 98,
                'nilai_inisiatif' => 96,
                'catatan' => 'Sangat kompeten dan proaktif.',
                'catatan_guru' => 'Dipertahankan prestasinya.',
            ])
            ->assertRedirect(route('dudi.penilaian.index'))
            ->assertSessionHas('success');

        $penilaian = Penilaian::where('penempatan_pkl_id', $this->penempatanA->id)->firstOrFail();

        // Expected: (4*100 + 2*96 + 2*95 + 2*95 + 2*98 + 2*96) / 14 = 1360 / 14 = 97.14 -> A+
        $this->assertSame(100, $penilaian->nilai_kehadiran);
        $this->assertEqualsWithDelta(97.14, (float) $penilaian->nilai_akhir, 0.01);
        $this->assertSame('A+', $penilaian->predikat);
        $this->assertSame('draft', $penilaian->status);

        // DUDI finalizes
        $this->actingAs($this->dudiUser)
            ->post(route('dudi.penilaian.finalize', $penilaian->id))
            ->assertRedirect(route('dudi.penilaian.index'));

        $penilaian->refresh();
        $this->assertSame('final', $penilaian->status);

        // Siswa sees accurate A+ green badge on Dashboard (NOT red!) & link to detail
        $dashResp = $this->actingAs($this->siswaUserA)->get(route('siswa.dashboard'));
        $dashResp->assertOk();
        $dashResp->assertSee('97.14');
        $dashResp->assertSee('A+');
        $dashResp->assertSee('bg-emerald-100 text-emerald-800');
        $dashResp->assertSee(route('siswa.penilaian.show', $penilaian->id));

        // Siswa index page shows Final + A+ with emerald badge
        $indexResp = $this->actingAs($this->siswaUserA)->get(route('siswa.penilaian.index'));
        $indexResp->assertOk();
        $indexResp->assertSee('PT Maju Karya');
        $indexResp->assertSee('Guru Pembimbing A');
        $indexResp->assertSee('97.14');
        $indexResp->assertSee('A+');
        $indexResp->assertSee('Final');
        $indexResp->assertSee('bg-emerald-100 text-emerald-800');

        // Siswa detail page shows all 6 aspects, assessor, notes, and A+ summary
        $showResp = $this->actingAs($this->siswaUserA)->get(route('siswa.penilaian.show', $penilaian->id));
        $showResp->assertOk();
        $showResp->assertSee('Mentor PT Maju');
        $showResp->assertSee('Kehadiran');
        $showResp->assertSee('Problem Solving');
        $showResp->assertSee('Teknis');
        $showResp->assertSee('Sangat kompeten dan proaktif.');
        $showResp->assertSee('Dipertahankan prestasinya.');

        // Also confirm PenilaianFactory produces coherent 6-aspect record
        $penempatanC = PenempatanPKL::factory()->create([
            'periode_pkl_id' => $this->periode->id,
            'guru_id' => $this->guru->id,
            'dudi_id' => $this->dudi->id,
        ]);
        $factoryPenilaian = Penilaian::factory()->create(['penempatan_pkl_id' => $penempatanC->id]);
        $this->assertNotNull($factoryPenilaian->nilai_kehadiran);
        $this->assertNotNull($factoryPenilaian->nilai_problem_solving);
        $this->assertContains($factoryPenilaian->predikat, ['A+', 'A', 'B', 'C', 'D']);
    }

    public function test_siswa_authorization_isolation_pdf_blocking_and_ajax_idor_protection(): void
    {
        $penilaianA = Penilaian::factory()->create([
            'penempatan_pkl_id' => $this->penempatanA->id,
            'dinilai_oleh' => $this->dudiUser->id,
            'status' => 'final',
        ]);
        $penilaianB = Penilaian::factory()->create([
            'penempatan_pkl_id' => $this->penempatanB->id,
            'dinilai_oleh' => $this->dudiUser->id,
            'status' => 'final',
            'catatan' => 'Rahasia Siswa B Only',
        ]);

        // 1. Siswa A cannot view Siswa B's detail
        $this->actingAs($this->siswaUserA)
            ->get(route('siswa.penilaian.show', $penilaianB->id))
            ->assertForbidden();

        // 2. Siswa A's index never leaks Siswa B's record
        $this->actingAs($this->siswaUserA)
            ->get(route('siswa.penilaian.index', ['sort' => 'invalid_col']))
            ->assertOk()
            ->assertSee($penilaianA->predikat)
            ->assertDontSee(route('siswa.penilaian.show', $penilaianB->id));

        // 3. Siswa cannot access PDF download/print or Guru/DUDI/Admin penilaian write endpoints
        $this->actingAs($this->siswaUserA)->get(route('guru.penilaian.pdf', $penilaianA->id))->assertForbidden();
        $this->actingAs($this->siswaUserA)->get(route('guru.penilaian.print', $penilaianA->id))->assertForbidden();
        $this->actingAs($this->siswaUserA)->get(route('dudi.penilaian.create'))->assertForbidden();
        $this->actingAs($this->siswaUserA)->post(route('dudi.penilaian.store'), [])->assertForbidden();
        $this->actingAs($this->siswaUserA)->get(route('admin.penilaian.index'))->assertForbidden();

        // 4. Siswa cannot probe AJAX attendance score endpoint (even for own placement)
        $this->actingAs($this->siswaUserA)
            ->getJson(route('penilaian.ajax.attendance', $this->penempatanA->id))
            ->assertForbidden();

        // Other unrelated Guru / DUDI also blocked on AJAX score endpoint (IDOR closed)
        $otherGuruUser = User::factory()->create(['email_verified_at' => now()]);
        $otherGuruUser->assignRole(UserRole::GURU->value);
        Guru::factory()->create(['user_id' => $otherGuruUser->id]);

        $this->actingAs($otherGuruUser)
            ->getJson(route('penilaian.ajax.attendance', $this->penempatanA->id))
            ->assertForbidden();

        // Authorized DUDI & Guru owners get valid JSON response
        $this->actingAs($this->dudiUser)
            ->getJson(route('penilaian.ajax.attendance', $this->penempatanA->id))
            ->assertOk()
            ->assertJsonStructure(['success', 'nilai_kehadiran']);

        $this->actingAs($this->guruUser)
            ->getJson(route('penilaian.ajax.attendance', $this->penempatanA->id))
            ->assertOk()
            ->assertJsonStructure(['success', 'nilai_kehadiran']);

        // 5. Deleted placement must cleanly return 403 via PenilaianPolicy (NOT HTTP 500 null-pointer)
        $this->penempatanA->delete();
        $this->actingAs($this->siswaUserA)
            ->get(route('siswa.penilaian.show', $penilaianA->id))
            ->assertForbidden();
    }
}
