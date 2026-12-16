<?php

declare(strict_types=1);

namespace App\Http\Controllers\Dudi;

use App\Http\Controllers\Controller;
use App\Http\Requests\ValidateAktivitasRequest;
use App\Models\Aktivitas;
use App\Models\PenempatanPKL;
use App\Services\Interfaces\AktivitasServiceInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AktivitasController extends Controller
{
    public function __construct(
        private readonly AktivitasServiceInterface $aktivitasService
    ) {}

    public function index(Request $request): View
    {
        $dudi = Auth::user()?->getEffectiveDudi();
        if (!$dudi) {
            abort(403, 'Data DUDI tidak ditemukan.');
        }

        $filters = $request->only(['search', 'tanggal', 'status', 'periode_id']);
        $filters['sort_by'] = $request->query('sort', 'tanggal');
        $filters['sort_direction'] = $request->query('direction', 'desc');

        $aktivitasList = $this->aktivitasService->getDudiAktivitasPaginated($dudi->id, $filters);

        $periodeList = \App\Models\PeriodePKL::orderByDesc('id')->get();

        return view('dudi.aktivitas.index', compact('aktivitasList', 'periodeList'));
    }

    public function weekly(Request $request): View
    {
        $dudi = Auth::user()?->getEffectiveDudi();
        if (!$dudi) {
            abort(403, 'Data DUDI tidak ditemukan.');
        }

        $timezone = (string) config('pkl.absensi.timezone', 'Asia/Jakarta');
        [$weekInput, $weekStartCarbon, $weekEndCarbon] = $this->resolveWeekRange($request, $timezone);

        $siswaId = $request->filled('siswa_id') ? (int) $request->query('siswa_id') : null;
        $status = $request->query('status');
        $status = is_string($status) && $status !== '' ? $status : null;

        $weeklyData = $this->aktivitasService->getDudiWeeklyRecap(
            dudiId: $dudi->id,
            weekStart: $weekStartCarbon->toDateString(),
            weekEnd: $weekEndCarbon->toDateString(),
            siswaId: $siswaId,
            status: $status,
        );

        $siswaList = PenempatanPKL::query()
            ->with(['siswa.kelas'])
            ->where('dudi_id', $dudi->id)
            ->where('status', '!=', 'dibatalkan')
            ->get()
            ->pluck('siswa')
            ->filter()
            ->unique('id')
            ->sortBy('nama')
            ->values();

        $prevWeek = $weekStartCarbon->copy()->subWeek()->format('o-\WW');
        $nextWeek = $weekStartCarbon->copy()->addWeek()->format('o-\WW');

        return view('dudi.aktivitas.weekly', [
            'weeklyData' => $weeklyData,
            'siswaList' => $siswaList,
            'weekInput' => $weekInput,
            'weekStart' => $weekStartCarbon,
            'weekEnd' => $weekEndCarbon,
            'prevWeek' => $prevWeek,
            'nextWeek' => $nextWeek,
            'selectedSiswaId' => $siswaId,
            'selectedStatus' => $status,
        ]);
    }

    public function show(int $id): View
    {
        $dudi = Auth::user()?->getEffectiveDudi();
        if (!$dudi) {
            abort(403, 'Data DUDI tidak ditemukan.');
        }

        $aktivitas = $this->aktivitasService->findOrFail($id);
        $aktivitas->load(['penempatanPKL.siswa.kelas.jurusan', 'penempatanPKL.guru', 'approvedBy', 'validatedBy']);

        $this->authorize('view', $aktivitas);

        return view('dudi.aktivitas.show', compact('aktivitas'));
    }

    public function update(ValidateAktivitasRequest $request, int $id): RedirectResponse
    {
        $dudi = Auth::user()?->getEffectiveDudi();
        if (!$dudi) {
            abort(403, 'Data DUDI tidak ditemukan.');
        }

        $aktivitas = $this->aktivitasService->findOrFail($id);

        $this->authorize('validate', $aktivitas);

        try {
            $this->aktivitasService->validateAktivitas($aktivitas, $request->validated());
            return redirect()->route('dudi.aktivitas.show', $aktivitas->id)
                ->with('success', 'Status aktivitas berhasil diperbarui.');
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function bulkVerify(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $dudi = $user?->getEffectiveDudi();
        if (!$dudi) {
            abort(403, 'Data DUDI tidak ditemukan.');
        }

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'status' => ['required', 'string', 'in:disetujui,ditolak'],
            'catatan_reviewer' => ['nullable', 'required_if:status,ditolak', 'string', 'max:1000'],
        ], [
            'ids.required' => 'Pilih minimal satu aktivitas.',
            'status.required' => 'Tindakan validasi wajib dipilih.',
            'catatan_reviewer.required_if' => 'Catatan alasan wajib diisi apabila menolak aktivitas.',
        ]);

        $items = Aktivitas::with('penempatanPKL')
            ->whereIn('id', $validated['ids'])
            ->get();

        foreach ($items as $item) {
            if ($item->penempatanPKL === null || $item->penempatanPKL->dudi_id !== $dudi->id || $item->penempatanPKL->status === 'dibatalkan') {
                abort(403, 'Anda tidak memiliki akses ke salah satu aktivitas.');
            }
            if ($item->status === 'menunggu_validasi') {
                $this->authorize('validate', $item);
            }
        }

        try {
            $count = $this->aktivitasService->bulkValidateByDudi(
                $dudi->id,
                $items->pluck('id')->all(),
                $validated['status'],
                $validated['catatan_reviewer'] ?? null,
                $user->id,
            );

            $actionLabel = $validated['status'] === 'disetujui' ? 'disetujui' : 'ditolak';
            $message = $count > 0
                ? "{$count} aktivitas berhasil {$actionLabel}."
                : 'Tidak ada aktivitas berstatus Menunggu Validasi pada pilihan tersebut.';

            if ($request->input('_redirect') === 'weekly') {
                return redirect()->route('dudi.aktivitas.weekly', array_filter([
                    'minggu' => $request->input('minggu'),
                    'siswa_id' => $request->input('siswa_id'),
                ]))->with($count > 0 ? 'success' : 'info', $message);
            }

            return redirect()->route('dudi.aktivitas.index')
                ->with($count > 0 ? 'success' : 'info', $message);
        } catch (\Illuminate\Auth\Access\AuthorizationException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal memvalidasi aktivitas terpilih: ' . $e->getMessage());
        }
    }

    public function bulkVerifyWeek(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $dudi = $user?->getEffectiveDudi();
        if (!$dudi) {
            abort(403, 'Data DUDI tidak ditemukan.');
        }

        $validated = $request->validate([
            'week_start' => ['required', 'date_format:Y-m-d'],
            'week_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:week_start'],
            'siswa_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['required', 'string', 'in:disetujui,ditolak'],
            'catatan_reviewer' => ['nullable', 'required_if:status,ditolak', 'string', 'max:1000'],
        ], [
            'catatan_reviewer.required_if' => 'Catatan alasan wajib diisi apabila menolak aktivitas.',
        ]);

        try {
            $count = $this->aktivitasService->bulkValidateWeekByDudi(
                dudiId: $dudi->id,
                weekStart: $validated['week_start'],
                weekEnd: $validated['week_end'],
                status: $validated['status'],
                catatan: $validated['catatan_reviewer'] ?? null,
                validatorUserId: $user->id,
                siswaId: isset($validated['siswa_id']) ? (int) $validated['siswa_id'] : null,
            );

            $actionLabel = $validated['status'] === 'disetujui' ? 'disetujui' : 'ditolak';
            $message = $count > 0
                ? "{$count} aktivitas minggu ini berhasil {$actionLabel}."
                : 'Tidak ada aktivitas berstatus Menunggu Validasi pada minggu ini.';

            return redirect()->route('dudi.aktivitas.weekly', array_filter([
                'minggu' => $request->input('minggu'),
                'siswa_id' => $validated['siswa_id'] ?? null,
            ]))->with($count > 0 ? 'success' : 'info', $message);
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal memvalidasi aktivitas minggu ini: ' . $e->getMessage());
        }
    }

    /**
     * @return array{0: string, 1: Carbon, 2: Carbon}
     */
    private function resolveWeekRange(Request $request, string $timezone): array
    {
        $mingguParam = $request->query('minggu');
        if (is_string($mingguParam) && preg_match('/^(\d{4})-W(\d{2})$/', trim($mingguParam), $m)) {
            $year = (int) $m[1];
            $week = (int) $m[2];
            $start = Carbon::now($timezone)->setISODate($year, $week, 1)->startOfDay();
            $end = $start->copy()->endOfWeek(Carbon::SUNDAY);

            return [$start->format('o-\WW'), $start, $end];
        }

        $tanggalParam = $request->query('tanggal');
        if (is_string($tanggalParam) && trim($tanggalParam) !== '') {
            try {
                $anchor = Carbon::parse(trim($tanggalParam), $timezone);
                $start = $anchor->copy()->startOfWeek(Carbon::MONDAY);
                $end = $anchor->copy()->endOfWeek(Carbon::SUNDAY);

                return [$start->format('o-\WW'), $start, $end];
            } catch (\Throwable) {
                // Fall through to current week
            }
        }

        $now = Carbon::now($timezone);
        $start = $now->copy()->startOfWeek(Carbon::MONDAY);
        $end = $now->copy()->endOfWeek(Carbon::SUNDAY);

        return [$start->format('o-\WW'), $start, $end];
    }
}
