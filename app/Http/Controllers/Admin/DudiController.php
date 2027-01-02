<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDudiRequest;
use App\Http\Requests\UpdateDudiRequest;
use App\Models\Dudi;
use App\Services\Interfaces\DudiServiceInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Controller for Master DUDI CRUD.
 *
 * This controller only acts as a connector between HTTP requests and the Service layer.
 * NO business logic is allowed here.
 *
 * Authorization is handled via DudiPolicy using $this->authorize().
 */
class DudiController extends Controller
{
    public function __construct(
        private readonly DudiServiceInterface $dudiService,
    ) {}

    /**
     * Display a listing of DUDI.
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Dudi::class);

        $dudis = $this->dudiService->getPaginated(
            keyword: $request->query('search'),
            sortBy: $request->query('sort', 'nama_perusahaan'),
            sortDirection: $request->query('direction', 'asc'),
            perPage: (int) $request->query('per_page', '15'),
        );

        return view('admin.dudi.index', compact('dudis'));
    }

    /**
     * Show the form for creating a new DUDI.
     */
    public function create(): View
    {
        $this->authorize('create', Dudi::class);

        return view('admin.dudi.create');
    }

    /**
     * Store a newly created DUDI in storage.
     */
    public function store(StoreDudiRequest $request): RedirectResponse
    {
        $this->authorize('create', Dudi::class);

        $dudi = $this->dudiService->store($request->validated());
        $generatedPassword = session()->pull('generated_dudi_password');

        $message = 'DUDI berhasil ditambahkan dan akun login telah aktif (status sinkronisasi SiPintu: Pending).';
        if (is_string($generatedPassword) && $generatedPassword !== '') {
            $message .= " Password sementara akun {$dudi->user?->email}: {$generatedPassword}";
        }

        return redirect()
            ->route('admin.dudi.index')
            ->with('success', $message);
    }

    /**
     * Display the specified DUDI.
     */
    public function show(Dudi $dudi): View
    {
        $this->authorize('view', $dudi);

        $dudi->load(['user', 'operationalHours']);
        $dudi->loadCount('penempatan');

        return view('admin.dudi.show', compact('dudi'));
    }

    /**
     * Show the form for editing the specified DUDI.
     */
    public function edit(Dudi $dudi): View
    {
        $this->authorize('update', $dudi);

        $dudi->load('user');

        return view('admin.dudi.edit', compact('dudi'));
    }

    /**
     * Update the specified DUDI in storage.
     */
    public function update(UpdateDudiRequest $request, Dudi $dudi): RedirectResponse
    {
        $this->authorize('update', $dudi);

        $this->dudiService->update($dudi, $request->validated());

        return redirect()
            ->route('admin.dudi.index')
            ->with('success', 'DUDI berhasil diperbarui.');
    }

    /**
     * Soft delete the specified DUDI.
     */
    public function destroy(Dudi $dudi): RedirectResponse
    {
        $this->authorize('delete', $dudi);

        $this->dudiService->destroy($dudi);

        return redirect()
            ->route('admin.dudi.index')
            ->with('success', 'DUDI berhasil dihapus.');
    }

    /**
     * Restore a soft-deleted DUDI.
     */
    public function restore(int $id): RedirectResponse
    {
        $dudi = Dudi::withTrashed()->findOrFail($id);

        $this->authorize('restore', $dudi);

        $this->dudiService->restore($dudi);

        return redirect()
            ->route('admin.dudi.index')
            ->with('success', 'DUDI berhasil dipulihkan.');
    }

    /**
     * Permanently delete a DUDI (Super Admin only).
     */
    public function forceDelete(int $id): RedirectResponse
    {
        $dudi = Dudi::withTrashed()->findOrFail($id);

        $this->authorize('forceDelete', $dudi);

        try {
            $this->dudiService->forceDelete($dudi);
        } catch (\RuntimeException $e) {
            return redirect()
                ->route('admin.dudi.index')
                ->with('error', $e->getMessage());
        } catch (\Illuminate\Database\QueryException $e) {
            return redirect()
                ->route('admin.dudi.index')
                ->with('error', 'Gagal menghapus permanen DUDI karena masih terdapat data terkait (seperti Penempatan PKL).');
        }

        return redirect()
            ->route('admin.dudi.index')
            ->with('success', 'DUDI berhasil dihapus permanen.');
    }

    /**
     * Synchronize a single DUDI record to SiPintu.
     */
    public function syncSipintu(Dudi $dudi): RedirectResponse
    {
        $this->authorize('update', $dudi);

        $result = $this->dudiService->syncToSipintu($dudi);

        if ($result['success']) {
            return redirect()
                ->back()
                ->with('success', $result['message']);
        }

        return redirect()
            ->back()
            ->with('error', 'Sinkronisasi ke SiPintu gagal: ' . $result['message']);
    }

    /**
     * Synchronize all DUDI records in 'pending' or 'failed' state to SiPintu.
     */
    public function syncPending(): RedirectResponse
    {
        $this->authorize('viewAny', Dudi::class);

        $stats = $this->dudiService->syncPendingDudisToSipintu();

        if ($stats['total'] === 0) {
            return redirect()
                ->route('admin.dudi.index')
                ->with('info', 'Tidak ada data DUDI berstatus Pending/Failed yang perlu disinkronkan.');
        }

        if ($stats['failed'] === 0) {
            return redirect()
                ->route('admin.dudi.index')
                ->with('success', "Sinkronisasi massal selesai: {$stats['synced']} dari {$stats['total']} DUDI berhasil disinkronkan ke SiPintu.");
        }

        return redirect()
            ->route('admin.dudi.index')
            ->with('error', "Sinkronisasi selesai sebagian: {$stats['synced']} berhasil, {$stats['failed']} gagal dari {$stats['total']} DUDI. Silakan cek detail error pada baris yang gagal.");
    }

    /**
     * Update daily operational hours (Senin–Minggu) for a DUDI from Admin panel.
     */
    public function updateOperationalHours(\App\Http\Requests\UpdateOperasionalRequest $request, Dudi $dudi): RedirectResponse
    {
        $this->authorize('update', $dudi);

        $data = $request->validated();
        if (! empty($data['daily_hours']) && is_array($data['daily_hours'])) {
            $dudi->syncDailyOperationalHours(
                $data['daily_hours'],
                $request->boolean('retroactive_confirm'),
                \Illuminate\Support\Facades\Auth::id() !== null ? (int) \Illuminate\Support\Facades\Auth::id() : null,
                $data['alasan_perubahan'] ?? null,
            );

            $timezone = (string) config('pkl.absensi.timezone', 'Asia/Jakarta');
            $dudi->load('operationalHours');
            \App\Models\Absensi::query()
                ->whereHas('penempatanPKL', fn ($q) => $q->where('dudi_id', $dudi->id))
                ->whereIn('status', [\App\Enums\AbsensiStatus::ALPHA->value, 'alfa'])
                ->whereNull('jam_masuk')
                ->whereNull('jam_keluar')
                ->get()
                ->each(function (\App\Models\Absensi $row) use ($dudi, $timezone): void {
                    $tgl = $row->tanggal->format('Y-m-d');
                    if (\App\Models\HariLibur::isHoliday($tgl) || ! $dudi->isHariOperasionalOnDate(\Carbon\Carbon::parse($tgl, $timezone))) {
                        $row->delete();
                    }
                });

            app(\App\Services\Interfaces\PenilaianServiceInterface::class)->recalculateForScope(dudiId: $dudi->id);
        }

        return redirect()
            ->route('admin.dudi.show', $dudi->id)
            ->with('success', 'Jadwal operasional harian DUDI berhasil diperbarui.');
    }
}
