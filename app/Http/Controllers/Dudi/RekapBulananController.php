<?php

declare(strict_types=1);

namespace App\Http\Controllers\Dudi;

use App\Http\Controllers\Controller;
use App\Models\Siswa;
use App\Services\Interfaces\RekapBulananServiceInterface;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RekapBulananController extends Controller
{
    public function __construct(
        private readonly RekapBulananServiceInterface $rekapBulananService,
    ) {}

    /**
     * Display monthly recap page for students placed in this DUDI.
     */
    public function index(Request $request): View
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $dudi = $user?->getEffectiveDudi() ?? $user?->dudi;

        if ($dudi === null) {
            abort(403, 'Akses ditolak. Profil DUDI tidak ditemukan.');
        }

        $siswaList = $this->rekapBulananService->getEligibleSiswaForDudi($dudi->id);

        $siswaId = $request->query('siswa_id');
        $selectedSiswa = null;

        if ($siswaId !== null && $siswaId !== '') {
            if (!is_numeric($siswaId) || (int) $siswaId <= 0) {
                abort(404, 'Data siswa tidak ditemukan.');
            }

            $selectedSiswa = Siswa::query()
                ->with([
                    'kelas.jurusan',
                    'penempatan' => fn ($q) => $q
                        ->where('dudi_id', $dudi->id)
                        ->where('status', '!=', 'dibatalkan')
                        ->with(['guru', 'periodePKL'])
                        ->orderByDesc('id'),
                ])
                ->find((int) $siswaId);

            if ($selectedSiswa === null) {
                abort(404, 'Data siswa tidak ditemukan.');
            }
            $this->authorize('viewRekapBulanan', $selectedSiswa);
        } else {
            $selectedSiswa = $siswaList->first();
            $selectedSiswa?->load([
                'kelas.jurusan',
                'penempatan' => fn ($q) => $q
                    ->where('dudi_id', $dudi->id)
                    ->where('status', '!=', 'dibatalkan')
                    ->with(['guru', 'periodePKL'])
                    ->orderByDesc('id'),
            ]);
        }

        [$bulan, $tahun] = $this->resolveMonthAndYear($request);

        $rekap = null;
        if ($selectedSiswa !== null) {
            $rekap = $this->rekapBulananService->getMonthlyRecap(
                $selectedSiswa,
                $bulan,
                $tahun,
                dudiId: $dudi->id,
            );
        }

        return view('dudi.rekap-bulanan.index', [
            'siswaList' => $siswaList,
            'selectedSiswa' => $selectedSiswa,
            'bulan' => $bulan,
            'tahun' => $tahun,
            'rekap' => $rekap,
        ]);
    }

    /**
     * Display monthly recap for a specific student placed in this DUDI.
     */
    public function show(Request $request, Siswa $siswa): View
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $dudi = $user?->getEffectiveDudi() ?? $user?->dudi;

        if ($dudi === null) {
            abort(403, 'Akses ditolak. Profil DUDI tidak ditemukan.');
        }

        $this->authorize('viewRekapBulanan', $siswa);

        $siswa->load([
            'kelas.jurusan',
            'penempatan' => fn ($q) => $q
                ->where('dudi_id', $dudi->id)
                ->where('status', '!=', 'dibatalkan')
                ->with(['guru', 'periodePKL'])
                ->orderByDesc('id'),
        ]);
        $siswaList = $this->rekapBulananService->getEligibleSiswaForDudi($dudi->id);

        [$bulan, $tahun] = $this->resolveMonthAndYear($request);

        $rekap = $this->rekapBulananService->getMonthlyRecap(
            $siswa,
            $bulan,
            $tahun,
            dudiId: $dudi->id,
        );

        return view('dudi.rekap-bulanan.index', [
            'siswaList' => $siswaList,
            'selectedSiswa' => $siswa,
            'bulan' => $bulan,
            'tahun' => $tahun,
            'rekap' => $rekap,
        ]);
    }

    /**
     * Resolve validated month (1-12) and year from request using attendance timezone.
     *
     * @return array{0: int, 1: int}
     */
    private function resolveMonthAndYear(Request $request): array
    {
        $timezone = (string) config('pkl.absensi.timezone', config('app.timezone', 'Asia/Jakarta'));
        $now = Carbon::now($timezone);

        $bulan = (int) $request->query('bulan', $now->month);
        $tahun = (int) $request->query('tahun', $now->year);

        if ($bulan < 1 || $bulan > 12) {
            $bulan = (int) $now->month;
        }
        if ($tahun < 2000 || $tahun > 2100) {
            $tahun = (int) $now->year;
        }

        return [$bulan, $tahun];
    }
}
