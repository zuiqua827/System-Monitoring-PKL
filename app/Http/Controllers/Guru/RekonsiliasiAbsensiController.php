<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\AbsensiReconciliation;
use App\Models\PenempatanPKL;
use App\Services\AbsensiReconciliationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RekonsiliasiAbsensiController extends Controller
{
    public function __construct(
        private readonly AbsensiReconciliationService $reconciliationService,
    ) {}

    public function index(Request $request): View
    {
        $guru = Auth::user()?->guru;
        if (! $guru) {
            abort(403, 'Data guru tidak ditemukan.');
        }

        $bulan = max(1, min(12, (int) $request->query('bulan', 12)));
        $tahun = max(2020, min(2100, (int) $request->query('tahun', 2026)));

        $dudiIds = PenempatanPKL::where('guru_id', $guru->id)
            ->where('status', '!=', 'dibatalkan')
            ->distinct()
            ->pluck('dudi_id');

        $reconciliations = AbsensiReconciliation::with(['penempatanPKL.siswa', 'dudi', 'absensi', 'requester', 'approver'])
            ->whereHas('penempatanPKL', fn ($q) => $q->where('guru_id', $guru->id))
            ->where('bulan', $bulan)
            ->where('tahun', $tahun)
            ->orderByRaw("CASE WHEN status_verifikasi = 'menunggu_persetujuan' THEN 0 WHEN status_verifikasi = 'perlu_verifikasi' THEN 1 ELSE 2 END")
            ->orderByDesc('tanggal')
            ->get();

        return view('guru.rekonsiliasi.index', [
            'bulan' => $bulan,
            'tahun' => $tahun,
            'reconciliations' => $reconciliations,
            'dudiCount' => $dudiIds->count(),
        ]);
    }

    public function validateProposal(Request $request, AbsensiReconciliation $reconciliation): RedirectResponse
    {
        $user = Auth::user();
        $guru = $user?->guru;
        if (! $user || ! $guru) {
            abort(403, 'Data guru tidak ditemukan.');
        }

        $validated = $request->validate([
            'decision' => ['required', 'string', 'in:approve,reject'],
            'catatan_guru' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $updated = $this->reconciliationService->validateByGuru(
                reconciliation: $reconciliation,
                guruId: $guru->id,
                approve: $validated['decision'] === 'approve',
                catatanGuru: $validated['catatan_guru'] ?? null,
                userId: (int) $user->id,
            );
        } catch (\RuntimeException $e) {
            abort(403, $e->getMessage());
        }

        $msg = $updated->status_verifikasi === AbsensiReconciliation::STATUS_TERVERIFIKASI
            ? 'Koreksi absensi disetujui (Terverifikasi). Rekap dan nilai siswa telah diperbarui.'
            : 'Koreksi absensi dikembalikan ke status Perlu verifikasi.';

        return back()->with('success', $msg);
    }
}
