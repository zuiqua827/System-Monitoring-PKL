<?php

declare(strict_types=1);

namespace App\Http\Controllers\Dudi;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePenilaianRequest;
use App\Http\Requests\UpdatePenilaianRequest;
use App\Models\Penilaian;
use App\Services\Interfaces\PenilaianServiceInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * Controller untuk mengelola Penilaian PKL oleh Pembimbing Industri (DUDI).
 *
 * Alur Proses Penilaian oleh DUDI:
 * 1. DUDI hanya dapat menilai siswa yang memiliki penempatan aktif di perusahaannya.
 * 2. Nilai Kehadiran dihitung otomatis oleh sistem dari data absensi riil (Single Source of Truth).
 * 3. DUDI menginputkan nilai 5 aspek kompetensi (Kerja Sama, Komunikasi, Problem Solving, Teknis, Inisiatif).
 * 4. Nilai disimpan mula-mula berstatus 'draft' (masih bisa diedit).
 * 5. Ketika masa PKL selesai, DUDI menekan tombol 'Finalisasi' (status menjadi 'final').
 *    Setelah status final, nilai terkunci permanen dan tidak dapat diubah lagi oleh DUDI.
 */
class PenilaianController extends Controller
{
    public function __construct(
        private readonly PenilaianServiceInterface $penilaianService,
    ) {}


    public function index(Request $request): View
    {
        $dudi = Auth::user()->getEffectiveDudi();
        if (!$dudi) {
            abort(403, 'Data DUDI tidak ditemukan.');
        }

        $filters = $request->only(['search', 'status', 'periode_id']);
        $filters['sort_by'] = $request->query('sort', 'created_at');
        $filters['sort_direction'] = $request->query('direction', 'desc');

        $penilaianList = $this->penilaianService->getDudiPenilaianPaginated($dudi->id, $filters);

        $periodeList = \App\Models\PeriodePKL::orderByDesc('id')->get();

        return view('dudi.penilaian.index', compact('penilaianList', 'periodeList'));
    }

    public function show(int $id): View
    {
        $dudi = Auth::user()->getEffectiveDudi();
        if (!$dudi) {
            abort(403, 'Data DUDI tidak ditemukan.');
        }

        $penilaian = $this->penilaianService->findOrFail($id);
        $penilaian->load(['penempatanPKL.siswa.kelas.jurusan', 'penempatanPKL.guru', 'dinilaiOleh']);

        $this->authorize('view', $penilaian);

        return view('dudi.penilaian.show', compact('penilaian'));
    }

    public function create(): View
    {
        $this->authorize('create', Penilaian::class);

        $dudi = Auth::user()?->getEffectiveDudi();
        if ($dudi === null) {
            abort(403, 'Data DUDI tidak ditemukan.');
        }

        $penempatanOptions = \App\Models\PenempatanPKL::with(['siswa', 'guru', 'periodePKL'])
            ->where('dudi_id', $dudi->id)
            ->where('status', '!=', 'dibatalkan')
            ->whereDoesntHave('penilaian')
            ->orderByDesc('id')
            ->get();

        return view('dudi.penilaian.create', compact('penempatanOptions'));
    }

    public function store(StorePenilaianRequest $request): RedirectResponse
    {
        $this->authorize('create', Penilaian::class);

        $dudi = Auth::user()?->getEffectiveDudi();
        if ($dudi === null) {
            abort(403, 'Data DUDI tidak ditemukan.');
        }

        $validated = $request->validated();
        $penempatan = \App\Models\PenempatanPKL::with('penilaian')->find($validated['penempatan_pkl_id'] ?? null);

        if ($penempatan === null || $penempatan->dudi_id !== $dudi->id || $penempatan->status === 'dibatalkan') {
            abort(403, 'Anda tidak memiliki akses untuk menilai penempatan siswa ini.');
        }

        if ($penempatan->penilaian !== null && $penempatan->penilaian->status === 'final') {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Penilaian siswa ini sudah difinalisasi dan tidak dapat diubah.');
        }

        try {
            $this->penilaianService->store($validated);

            return redirect()
                ->route('dudi.penilaian.index')
                ->with('success', 'Penilaian berhasil disimpan.');
        } catch (\Exception $e) {
            Log::error('Gagal menyimpan penilaian: ' . $e->getMessage());

            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Gagal menyimpan penilaian: ' . $e->getMessage());
        }
    }

    public function edit(int $id): View
    {
        $penilaian = $this->penilaianService->findOrFail($id);

        $this->authorize('update', $penilaian);

        $penilaian->load([
            'penempatanPKL.siswa',
            'penempatanPKL.guru',
            'penempatanPKL.dudi',
            'penempatanPKL.periodePKL',
        ]);

        return view('dudi.penilaian.edit', compact('penilaian'));
    }

    public function update(UpdatePenilaianRequest $request, int $id): RedirectResponse
    {
        $penilaian = $this->penilaianService->findOrFail($id);

        $this->authorize('update', $penilaian);

        try {
            $this->penilaianService->update($penilaian, $request->validated());

            return redirect()
                ->route('dudi.penilaian.index')
                ->with('success', 'Penilaian berhasil diperbarui.');
        } catch (\Exception $e) {
            Log::error('Gagal memperbarui penilaian: ' . $e->getMessage());

            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Gagal memperbarui penilaian: ' . $e->getMessage());
        }
    }

    public function finalize(int $id): RedirectResponse
    {
        $penilaian = $this->penilaianService->findOrFail($id);

        $this->authorize('finalize', $penilaian);

        try {
            $this->penilaianService->finalize($penilaian);

            return redirect()
                ->route('dudi.penilaian.index')
                ->with('success', 'Penilaian berhasil difinalisasi.');
        } catch (\RuntimeException $e) {
            return redirect()
                ->back()
                ->with('error', $e->getMessage());
        } catch (\Exception $e) {
            Log::error('Gagal finalisasi penilaian: ' . $e->getMessage());

            return redirect()
                ->back()
                ->with('error', 'Gagal finalisasi penilaian: ' . $e->getMessage());
        }
    }

    /**
     * Recalculate penilaian attendance & final scores for this DUDI.
     */
    public function recalculate(): RedirectResponse
    {
        $dudi = Auth::user()?->getEffectiveDudi();
        if ($dudi === null) {
            abort(403, 'Data DUDI tidak ditemukan.');
        }

        $count = $this->penilaianService->recalculateForScope(dudiId: $dudi->id);

        return redirect()
            ->route('dudi.penilaian.index')
            ->with('success', "Berhasil menghitung ulang {$count} penilaian siswa PKL.");
    }
}
