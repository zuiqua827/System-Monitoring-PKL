<?php

declare(strict_types=1);

namespace App\Http\Controllers\Dudi;

use App\Http\Controllers\Controller;
use App\Models\DudiShift;
use App\Services\Interfaces\PenempatanPKLServiceInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class SiswaController extends Controller
{
    public function __construct(
        private readonly PenempatanPKLServiceInterface $penempatanPKLService
    ) {}

    public function index(Request $request): View
    {
        $dudi = Auth::user()?->getEffectiveDudi();
        if (!$dudi) {
            abort(403, 'Data DUDI tidak ditemukan.');
        }

        $keyword = $request->query('search');
        $sortBy = $request->query('sort', 'created_at');
        $sortDirection = $request->query('direction', 'desc');

        $status = $request->query('status');

        $siswaList = $this->penempatanPKLService->getDudiSiswaPaginated(
            $dudi->id,
            $keyword,
            $sortBy,
            $sortDirection,
            15,
            $status,
        );

        return view('dudi.siswa.index', compact('siswaList'));
    }

    public function show(int $id): View
    {
        $dudi = Auth::user()?->getEffectiveDudi();
        if (!$dudi) {
            abort(403, 'Data DUDI tidak ditemukan.');
        }

        $penempatan = $this->penempatanPKLService->findOrFail($id);

        if ($penempatan->dudi_id !== $dudi->id) {
            abort(403, 'Anda tidak memiliki akses ke data siswa ini.');
        }

        $penempatan->load(['siswa.kelas.jurusan', 'guru', 'periodePKL', 'dudi.activeShifts', 'shift']);

        return view('dudi.siswa.show', compact('penempatan'));
    }

    public function updateShift(Request $request, int $id): RedirectResponse
    {
        $dudi = Auth::user()?->getEffectiveDudi();
        if (! $dudi) {
            abort(403, 'Data DUDI tidak ditemukan.');
        }

        $penempatan = $this->penempatanPKLService->findOrFail($id);
        if ($penempatan->dudi_id !== $dudi->id || $penempatan->status === 'dibatalkan') {
            abort(403, 'Anda tidak memiliki akses ke data siswa ini.');
        }

        $validated = $request->validate([
            'shift_id' => ['nullable', 'integer', 'exists:dudi_shifts,id'],
        ]);

        $shiftId = $validated['shift_id'] ?? null;
        if ($shiftId !== null) {
            $shiftValid = DudiShift::query()
                ->where('id', (int) $shiftId)
                ->where('dudi_id', $dudi->id)
                ->exists();

            if (! $shiftValid) {
                return redirect()
                    ->back()
                    ->with('error', 'Shift tidak sesuai dengan DUDI ini.');
            }
        }

        $penempatan->update(['shift_id' => $shiftId !== null ? (int) $shiftId : null]);

        return redirect()
            ->route('dudi.siswa.show', $penempatan->id)
            ->with('success', 'Shift siswa berhasil diperbarui.');
    }
}
