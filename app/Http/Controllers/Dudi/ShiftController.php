<?php

declare(strict_types=1);

namespace App\Http\Controllers\Dudi;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDudiShiftRequest;
use App\Models\Dudi;
use App\Models\DudiShift;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ShiftController extends Controller
{
    public function toggleSystem(Request $request): RedirectResponse
    {
        $dudi = $this->getAuthenticatedDudi();
        $isShift = $request->boolean('is_shift');

        $dudi->update(['is_shift' => $isShift]);

        return redirect()
            ->route('dudi.operasional.edit')
            ->with('success', $isShift ? 'Sistem jadwal shift diaktifkan.' : 'Sistem jadwal reguler diaktifkan.');
    }

    public function store(StoreDudiShiftRequest $request): RedirectResponse
    {
        $dudi = $this->getAuthenticatedDudi();
        $data = $request->validated();

        $dudi->shifts()->create([
            'nama_shift' => $data['nama_shift'],
            'jam_masuk' => $data['jam_masuk'] . ':00',
            'jam_pulang' => $data['jam_pulang'] . ':00',
            'toleransi_menit' => (int) ($data['toleransi_menit'] ?? 15),
            'is_overnight' => $request->boolean('is_overnight'),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);

        if (! $dudi->is_shift) {
            $dudi->update(['is_shift' => true]);
        }

        return redirect()
            ->route('dudi.operasional.edit')
            ->with('success', 'Jadwal shift berhasil ditambahkan.');
    }

    public function update(StoreDudiShiftRequest $request, DudiShift $shift): RedirectResponse
    {
        $dudi = $this->getAuthenticatedDudi();

        if ($shift->dudi_id !== $dudi->id) {
            abort(403, 'Anda tidak berhak mengubah shift ini.');
        }

        $data = $request->validated();

        $shift->update([
            'nama_shift' => $data['nama_shift'],
            'jam_masuk' => $data['jam_masuk'] . ':00',
            'jam_pulang' => $data['jam_pulang'] . ':00',
            'toleransi_menit' => (int) ($data['toleransi_menit'] ?? 15),
            'is_overnight' => $request->boolean('is_overnight'),
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()
            ->route('dudi.operasional.edit')
            ->with('success', 'Jadwal shift berhasil diperbarui.');
    }

    public function destroy(DudiShift $shift): RedirectResponse
    {
        $dudi = $this->getAuthenticatedDudi();

        if ($shift->dudi_id !== $dudi->id) {
            abort(403, 'Anda tidak berhak menghapus shift ini.');
        }

        $shift->delete();

        return redirect()
            ->route('dudi.operasional.edit')
            ->with('success', 'Jadwal shift berhasil dihapus.');
    }

    private function getAuthenticatedDudi(): Dudi
    {
        $dudi = Auth::user()?->getEffectiveDudi();
        if ($dudi === null) {
            abort(403, 'Data DUDI tidak ditemukan.');
        }

        return $dudi;
    }
}
