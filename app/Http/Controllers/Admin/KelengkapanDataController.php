<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\DataReadinessService;
use App\Services\MasterDataImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class KelengkapanDataController extends Controller
{
    public function __construct(
        private readonly DataReadinessService $readinessService,
        private readonly MasterDataImportService $importService,
    ) {}

    public function index(): View
    {
        $siswaTanpaPenempatan = $this->readinessService->getSiswaTanpaPenempatanAktif();
        $dudiTanpaAkun = $this->readinessService->getDudiTanpaAkun();
        $dudiTanpaKoordinat = $this->readinessService->getDudiTanpaKoordinat();

        return view('admin.kelengkapan.index', compact(
            'siswaTanpaPenempatan',
            'dudiTanpaAkun',
            'dudiTanpaKoordinat',
        ));
    }

    public function import(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', 'in:siswa,dudi,penempatan'],
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:10240'],
        ], [
            'type.required' => 'Jenis import wajib dipilih.',
            'file.required' => 'File Excel/CSV wajib diunggah.',
            'file.mimes' => 'File harus berformat .xlsx atau .csv.',
        ]);

        $path = $request->file('file')->getRealPath();
        if ($path === false) {
            return back()->with('error', 'Gagal membaca file unggahan.');
        }

        $result = match ($validated['type']) {
            'siswa' => $this->importService->importSiswa($path),
            'dudi' => $this->importService->importDudi($path),
            'penempatan' => $this->importService->importPenempatan($path),
        };

        return redirect()
            ->route('admin.kelengkapan.index')
            ->with('success', "Import {$validated['type']}: {$result['imported']} berhasil, " . count($result['failed']) . ' gagal.')
            ->with('import_failures', $result['failed']);
    }
}
