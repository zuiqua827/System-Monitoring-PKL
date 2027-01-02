<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Dudi;
use App\Services\AbsensiReconciliationService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RekonsiliasiAbsensiController extends Controller
{
    public function __construct(
        private readonly AbsensiReconciliationService $reconciliationService,
    ) {}

    public function index(Request $request): View
    {
        $dudis = Dudi::orderBy('nama_perusahaan')->get();
        $bulan = max(1, min(12, (int) $request->query('bulan', 12)));
        $tahun = max(2020, min(2100, (int) $request->query('tahun', 2026)));
        $selectedDudiId = $request->filled('dudi_id')
            ? (int) $request->query('dudi_id')
            : ($dudis->first()?->id);

        $audit = $selectedDudiId !== null
            ? $this->reconciliationService->auditDudiMonthly($selectedDudiId, $bulan, $tahun)
            : null;

        return view('admin.rekonsiliasi.index', [
            'dudis' => $dudis,
            'selectedDudiId' => $selectedDudiId,
            'bulan' => $bulan,
            'tahun' => $tahun,
            'audit' => $audit,
        ]);
    }
}
