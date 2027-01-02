<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\ArsipBulananService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ArsipBulananController extends Controller
{
    public function __construct(
        private readonly ArsipBulananService $arsipService,
    ) {}

    public function index(Request $request): View
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $timezone = (string) config('pkl.absensi.timezone', config('app.timezone', 'Asia/Jakarta'));
        $defaultPeriod = Carbon::now($timezone)->subMonth();

        $validated = $request->validate([
            'bulan' => ['nullable', 'integer', 'between:1,12'],
            'tahun' => ['nullable', 'integer', 'between:2020,2100'],
            'search' => ['nullable', 'string', 'max:100'],
            'dudi_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $bulan = (int) ($validated['bulan'] ?? $defaultPeriod->month);
        $tahun = (int) ($validated['tahun'] ?? $defaultPeriod->year);
        $search = isset($validated['search']) ? trim((string) $validated['search']) : null;
        $dudiId = isset($validated['dudi_id']) ? (int) $validated['dudi_id'] : null;

        $archive = $this->arsipService->getArchiveIndex($user, $bulan, $tahun, $search, $dudiId);
        $periods = $this->arsipService->getAvailablePeriods();
        $dudis = $this->arsipService->getDudiOptions($user);
        $activePeriod = $this->arsipService->getActivePeriod();
        $routeMeta = $this->resolveRouteMeta($user);

        return view('arsip.index', [
            'archive' => $archive,
            'periods' => $periods,
            'dudis' => $dudis,
            'activePeriod' => $activePeriod,
            'search' => $search,
            'selectedDudiId' => $dudiId,
            'routePrefix' => $routeMeta['prefix'],
            'reconcileRouteName' => $routeMeta['reconcile_route'],
            'roleLabel' => $routeMeta['role_label'],
        ]);
    }

    public function show(Request $request, int $penempatan): View
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $timezone = (string) config('pkl.absensi.timezone', config('app.timezone', 'Asia/Jakarta'));
        $defaultPeriod = Carbon::now($timezone)->subMonth();

        $validated = $request->validate([
            'bulan' => ['nullable', 'integer', 'between:1,12'],
            'tahun' => ['nullable', 'integer', 'between:2020,2100'],
        ]);

        $bulan = (int) ($validated['bulan'] ?? $defaultPeriod->month);
        $tahun = (int) ($validated['tahun'] ?? $defaultPeriod->year);

        $detail = $this->arsipService->getArchiveDetail($user, $penempatan, $bulan, $tahun);
        $routeMeta = $this->resolveRouteMeta($user);

        return view('arsip.show', [
            'detail' => $detail,
            'routePrefix' => $routeMeta['prefix'],
            'reconcileRouteName' => $routeMeta['reconcile_route'],
            'roleLabel' => $routeMeta['role_label'],
        ]);
    }

    /**
     * @return array{prefix: string, reconcile_route: string|null, role_label: string}
     */
    private function resolveRouteMeta(\App\Models\User $user): array
    {
        if ($user->hasRole('Super Admin')) {
            return [
                'prefix' => 'admin.arsip-bulanan',
                'reconcile_route' => 'admin.rekonsiliasi.index',
                'role_label' => 'Super Admin',
            ];
        }

        if ($user->hasRole('Guru')) {
            return [
                'prefix' => 'guru.arsip-bulanan',
                'reconcile_route' => 'guru.rekonsiliasi.index',
                'role_label' => 'Guru Pembimbing',
            ];
        }

        if ($user->hasRole('DUDI')) {
            return [
                'prefix' => 'dudi.arsip-bulanan',
                'reconcile_route' => 'dudi.rekonsiliasi.index',
                'role_label' => 'DUDI',
            ];
        }

        return [
            'prefix' => 'siswa.arsip-bulanan',
            'reconcile_route' => null,
            'role_label' => 'Siswa',
        ];
    }
}
