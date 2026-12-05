<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDudiShiftRequest;
use App\Models\Dudi;
use App\Models\DudiShift;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DudiShiftController extends Controller
{
    public function toggleSystem(Request $request, Dudi $dudi): RedirectResponse
    {
        $this->authorize('update', $dudi);

        $isShift = $request->boolean('is_shift');
        $dudi->update(['is_shift' => $isShift]);

        return redirect()
            ->route('admin.dudi.show', $dudi->id)
            ->with('success', $isShift ? 'Sistem jadwal shift diaktifkan untuk DUDI ini.' : 'Sistem jadwal reguler diaktifkan untuk DUDI ini.');
    }

    public function store(StoreDudiShiftRequest $request, Dudi $dudi): RedirectResponse
    {
        $this->authorize('update', $dudi);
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
            ->route('admin.dudi.show', $dudi->id)
            ->with('success', 'Shift DUDI berhasil ditambahkan.');
    }

    public function update(StoreDudiShiftRequest $request, Dudi $dudi, DudiShift $shift): RedirectResponse
    {
        $this->authorize('update', $dudi);

        if ($shift->dudi_id !== $dudi->id) {
            abort(404);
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
            ->route('admin.dudi.show', $dudi->id)
            ->with('success', 'Shift DUDI berhasil diperbarui.');
    }

    public function destroy(Dudi $dudi, DudiShift $shift): RedirectResponse
    {
        $this->authorize('update', $dudi);

        if ($shift->dudi_id !== $dudi->id) {
            abort(404);
        }

        $shift->delete();

        return redirect()
            ->route('admin.dudi.show', $dudi->id)
            ->with('success', 'Shift DUDI berhasil dihapus.');
    }
}
