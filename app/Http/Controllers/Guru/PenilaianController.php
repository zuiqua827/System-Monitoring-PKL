<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\PenempatanPKL;
use App\Models\PeriodePKL;
use App\Services\Interfaces\PenilaianServiceInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Controller for Guru Penilaian monitoring & official report printing.
 *
 * Guru can:
 * - Monitor penilaian status (Final, Draft, Belum Dinilai) for students under their guidance
 * - View detailed assessment scores per aspect
 * - Download/print official Rapor PKL PDF when status is Final
 */
class PenilaianController extends Controller
{
    public function __construct(
        private readonly PenilaianServiceInterface $penilaianService,
    ) {}

    /**
     * Display a listing of penilaian for students under guru's guidance.
     */
    public function index(Request $request): View
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();

        /** @var \App\Models\Guru|null $guru */
        $guru = $user->guru;

        if ($guru === null) {
            abort(403, 'Data guru tidak ditemukan.');
        }

        $filters = [
            'search' => $request->query('search'),
            'status' => $request->query('status'),
            'periode_id' => $request->query('periode_id'),
            'sort_by' => $request->query('sort', 'created_at'),
            'sort_direction' => $request->query('direction', 'desc'),
            'per_page' => (int) $request->query('per_page', '15'),
        ];

        $placements = $this->penilaianService->getGuruPlacementMonitorPaginated($guru->id, $filters);
        $stats = $this->penilaianService->getGuruPenilaianStats($guru->id, $filters);
        $periodes = PeriodePKL::query()->orderByDesc('created_at')->get();

        return view('guru.penilaian.index', compact('placements', 'stats', 'periodes'));
    }

    /**
     * Display the specified penilaian.
     */
    public function show(int $id): View
    {
        $penilaian = $this->penilaianService->findOrFail($id);

        $this->authorize('view', $penilaian);

        $penilaian->load([
            'penempatanPKL.siswa.kelas.jurusan',
            'penempatanPKL.guru',
            'penempatanPKL.dudi',
            'penempatanPKL.periodePKL',
            'dinilaiOleh',
        ]);

        return view('guru.penilaian.show', compact('penilaian'));
    }

    // ============================================================
    // GENERATOR DOKUMEN RESMI RAPOR PKL (PDF)
    // ============================================================
    // Menggunakan package Barryvdh DomPDF:
    // 1. Memeriksa otorisasi exportPdf di PenilaianPolicy (hanya Guru bimbingan & Super Admin).
    // 2. Memuat relasi lengkap: Siswa, Kelas, Jurusan, Guru, DUDI, Periode, dan Penilai.
    // 3. Merender view 'pdf.penilaian' ke ukuran kertas A4 Portrait.
    // 4. Menghasilkan stream unduhan file dengan nama 'Rapor_PKL_{Nama_Siswa}.pdf'.
    // ============================================================

    /**
     * Download PDF Rapor PKL. Restricted to Guru Pembimbing & Super Admin.
     */
    public function downloadPdf(int $id)
    {
        $penilaian = $this->penilaianService->findOrFail($id);

        $this->authorize('exportPdf', $penilaian);

        $penilaian->load([
            'penempatanPKL.siswa.kelas.jurusan',
            'penempatanPKL.guru',
            'penempatanPKL.dudi',
            'penempatanPKL.periodePKL',
            'dinilaiOleh',
        ]);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.penilaian', compact('penilaian'))
            ->setPaper('a4', 'portrait');

        $siswaNama = $penilaian->penempatanPKL?->siswa?->nama ?? 'Siswa';
        $formattedName = str_replace(' ', '_', trim($siswaNama));
        $filename = 'Rapor_PKL_' . $formattedName . '.pdf';

        return $pdf->download($filename);
    }

    /**
     * Cetak PDF (Downloads PDF directly with attachment header). Restricted to Guru Pembimbing & Super Admin.
     */
    public function printPdf(int $id)
    {
        return $this->downloadPdf($id);
    }

    // ============================================================
    // AJAX AUTO-CALCULATION SKOR KEHADIRAN
    // ============================================================
    // Alur Permintaan AJAX:
    // Browser (Form Penilaian)
    //    ↓
    // AJAX GET Request (/penilaian/ajax/attendance-score/{id})
    //    ↓
    // Guru\PenilaianController@calculateAttendanceAjax
    //    ↓
    // PenilaianService::calculateKehadiranScore()
    //    ↓
    // AbsensiService (SSOT hitung persentase kehadiran)
    //    ↓
    // JSON Response: {"success": true, "nilai_kehadiran": 95}
    //    ↓
    // Browser: Input field nilai kehadiran otomatis terisi tanpa refresh halaman.
    // ============================================================

    /**
     * Ajax calculation of attendance score for form auto-population.
     */
    public function calculateAttendanceAjax(int $penempatanPklId): \Illuminate\Http\JsonResponse
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        if ($user === null) {
            abort(403, 'Akses ditolak.');
        }

        $penempatan = PenempatanPKL::findOrFail($penempatanPklId);

        if (!$user->hasRole('Super Admin')) {
            if ($user->hasRole('Guru')) {
                $guru = $user->guru;
                if ($guru === null || $penempatan->guru_id !== $guru->id || $penempatan->status === 'dibatalkan') {
                    abort(403, 'Anda tidak berhak mengakses data kehadiran penempatan ini.');
                }
            } elseif ($user->hasRole('DUDI')) {
                $dudi = $user->getEffectiveDudi();
                if ($dudi === null || $penempatan->dudi_id !== $dudi->id || $penempatan->status === 'dibatalkan') {
                    abort(403, 'Anda tidak berhak mengakses data kehadiran penempatan ini.');
                }
            } else {
                abort(403, 'Anda tidak memiliki hak akses ke endpoint perhitungan penilaian.');
            }
        }

        $score = $this->penilaianService->calculateKehadiranScore($penempatanPklId);

        return response()->json([
            'success' => true,
            'nilai_kehadiran' => $score,
        ]);
    }

    /**
     * Recalculate penilaian attendance & final scores for Guru's students.
     */
    public function recalculate(): \Illuminate\Http\RedirectResponse
    {
        $guru = Auth::user()?->guru;
        if ($guru === null) {
            abort(403, 'Data guru tidak ditemukan.');
        }

        $count = $this->penilaianService->recalculateForScope(guruId: $guru->id);

        return redirect()
            ->route('guru.penilaian.index')
            ->with('success', "Berhasil menghitung ulang {$count} penilaian siswa bimbingan.");
    }
}
