<?php

declare(strict_types=1);

namespace App\Http\Controllers\Dudi;

use App\Http\Controllers\Controller;
use App\Http\Requests\ValidateAbsensiDudiRequest;
use App\Services\Interfaces\AbsensiServiceInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class AbsensiController extends Controller
{
    public function __construct(
        private readonly AbsensiServiceInterface $absensiService
    ) {}

    public function index(Request $request): View
    {
        $dudi = Auth::user()?->getEffectiveDudi();
        if (!$dudi) {
            abort(403, 'Data DUDI tidak ditemukan.');
        }

        $filters = $request->only(['search', 'tanggal', 'status', 'status_validasi', 'periode_id']);
        $filters['sort_by'] = $request->query('sort', 'tanggal');
        $filters['sort_direction'] = $request->query('direction', 'desc');

        $absensiList = $this->absensiService->getDudiAbsensiPaginated($dudi->id, $filters);

        // Fetch all PKL periods so completed/archive periods remain filterable
        $periodeList = \App\Models\PeriodePKL::orderByDesc('id')->get();

        return view('dudi.absensi.index', compact('absensiList', 'periodeList'));
    }

    public function show(int $id): View
    {
        $dudi = Auth::user()?->getEffectiveDudi();
        if (!$dudi) {
            abort(403, 'Data DUDI tidak ditemukan.');
        }

        $absensi = $this->absensiService->findOrFail($id);
        $absensi->load(['penempatanPKL.siswa.kelas.jurusan', 'penempatanPKL.guru', 'validatedBy']);

        $this->authorize('view', $absensi);

        return view('dudi.absensi.show', compact('absensi'));
    }

    public function verify(ValidateAbsensiDudiRequest $request, int $id): RedirectResponse
    {
        $user = Auth::user();
        $dudi = $user?->getEffectiveDudi();
        if (!$dudi) {
            abort(403, 'Data DUDI tidak ditemukan.');
        }

        $absensi = $this->absensiService->findOrFail($id);
        $this->authorize('verify', $absensi);

        try {
            $this->absensiService->validateByDudi($absensi, $request->validated(), $user->id);

            return redirect()
                ->route('dudi.absensi.show', $absensi->id)
                ->with('success', 'Status validasi kehadiran berhasil disimpan.');
        } catch (\RuntimeException $e) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Validasi absensi DUDI gagal: ' . $e->getMessage(), [
                'dudi_id' => $dudi->id,
                'absensi_id' => $id,
            ]);

            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Terjadi kesalahan saat memvalidasi kehadiran. Silakan coba lagi.');
        }
    }

    public function bulkVerify(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $dudi = $user?->getEffectiveDudi();
        if (!$dudi) {
            abort(403, 'Data DUDI tidak ditemukan.');
        }

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'status_validasi' => ['required', 'string', 'in:disetujui,ditolak'],
            'catatan_validasi' => ['nullable', 'required_if:status_validasi,ditolak', 'string', 'max:1000'],
        ], [
            'ids.required' => 'Pilih minimal satu data absensi.',
            'status_validasi.required' => 'Tindakan validasi wajib dipilih.',
            'catatan_validasi.required_if' => 'Catatan wajib diisi apabila kehadiran ditolak.',
        ]);

        try {
            $items = \App\Models\Absensi::with('penempatanPKL')
                ->whereIn('id', $validated['ids'])
                ->get();

            foreach ($items as $item) {
                $this->authorize('verify', $item);
            }

            $count = $this->absensiService->bulkValidateByDudi(
                $dudi->id,
                array_values($items->pluck('id')->map(fn ($id): int => (int) $id)->all()),
                $validated['status_validasi'],
                $validated['catatan_validasi'] ?? null,
                $user->id,
            );

            return redirect()
                ->route('dudi.absensi.index')
                ->with('success', "{$count} data kehadiran berhasil divalidasi.");
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            return redirect()
                ->back()
                ->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Bulk validasi absensi DUDI gagal: ' . $e->getMessage(), [
                'dudi_id' => $dudi->id,
            ]);

            return redirect()
                ->back()
                ->with('error', 'Terjadi kesalahan saat memvalidasi kehadiran terpilih.');
        }
    }
}
