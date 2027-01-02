<?php

declare(strict_types=1);

namespace App\Http\Controllers\Dudi;

use App\Http\Controllers\Controller;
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
        $dudi = Auth::user()?->getEffectiveDudi();
        if (! $dudi) {
            abort(403, 'Data DUDI tidak ditemukan.');
        }

        $bulan = max(1, min(12, (int) $request->query('bulan', 12)));
        $tahun = max(2020, min(2100, (int) $request->query('tahun', 2026)));
        $audit = $this->reconciliationService->auditDudiMonthly($dudi->id, $bulan, $tahun);

        return view('dudi.rekonsiliasi.index', [
            'dudi' => $dudi,
            'bulan' => $bulan,
            'tahun' => $tahun,
            'audit' => $audit,
        ]);
    }

    public function submit(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $dudi = $user?->getEffectiveDudi();
        if (! $user || ! $dudi) {
            abort(403, 'Data DUDI tidak ditemukan.');
        }

        $validated = $request->validate([
            'penempatan_pkl_id' => ['required', 'integer', 'exists:penempatan_pkl,id'],
            'tanggal' => ['required', 'date'],
            'proposed_action' => ['required', 'string', 'in:tandai_libur_dikecualikan,pertahankan_hadir,pertahankan_alfa'],
            'alasan' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        try {
            $this->reconciliationService->submitCorrectionByDudi(
                dudiId: $dudi->id,
                penempatanId: (int) $validated['penempatan_pkl_id'],
                tanggal: (string) $validated['tanggal'],
                proposedAction: (string) $validated['proposed_action'],
                alasan: (string) $validated['alasan'],
                userId: (int) $user->id,
            );
        } catch (\RuntimeException $e) {
            abort(403, $e->getMessage());
        }

        return back()->with('success', 'Pengajuan koreksi absensi berhasil dikirim ke Guru Pembimbing (Menunggu persetujuan).');
    }
}
