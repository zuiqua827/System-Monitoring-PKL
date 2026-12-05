<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\AktivitasStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAktivitasRequest;
use App\Http\Requests\UpdateAktivitasRequest;
use App\Models\Aktivitas;
use App\Services\Interfaces\AktivitasServiceInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Controller for Master Aktivitas CRUD & Verification (Super Admin).
 */
class AktivitasController extends Controller
{
    public function __construct(
        private readonly AktivitasServiceInterface $aktivitasService,
    ) {}

    /**
     * Display a listing of aktivitas.
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Aktivitas::class);

        $aktivitasList = $this->aktivitasService->getPaginated([
            'search' => $request->query('search'),
            'tanggal' => $request->query('tanggal'),
            'status' => $request->query('status'),
            'periode_id' => $request->query('periode_id'),
            'guru_id' => $request->query('guru_id'),
            'siswa_id' => $request->query('siswa_id'),
            'sort_by' => $request->query('sort', 'tanggal'),
            'sort_direction' => $request->query('direction', 'desc'),
            'per_page' => (int) $request->query('per_page', '15'),
        ]);

        return view('admin.aktivitas.index', compact('aktivitasList'));
    }

    /**
     * Show the form for creating a new aktivitas.
     */
    public function create(): View
    {
        $this->authorize('create', Aktivitas::class);

        return view('admin.aktivitas.create');
    }

    /**
     * Store a newly created aktivitas in storage.
     */
    public function store(StoreAktivitasRequest $request): RedirectResponse
    {
        $this->authorize('create', Aktivitas::class);

        try {
            $data = $request->validated();
            if ($request->hasFile('foto_kegiatan')) {
                $data['foto_kegiatan'] = $request->file('foto_kegiatan');
            }

            $this->aktivitasService->store($data);

            return redirect()
                ->route('admin.aktivitas.index')
                ->with('success', 'Aktivitas harian berhasil ditambahkan.');
        } catch (\Throwable $e) {
            Log::error('Admin gagal menambahkan aktivitas: ' . $e->getMessage(), [
                'exception' => $e,
            ]);

            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Gagal menambahkan aktivitas: ' . $e->getMessage());
        }
    }

    /**
     * Display the specified aktivitas (including soft-deleted records & soft-deleted relations).
     */
    public function show(Aktivitas $aktivitas): View
    {
        $this->authorize('view', $aktivitas);

        $this->loadRelationsWithTrashed($aktivitas);

        return view('admin.aktivitas.show', compact('aktivitas'));
    }

    /**
     * Show the form for editing the specified aktivitas.
     */
    public function edit(Aktivitas $aktivitas): View|RedirectResponse
    {
        $this->authorize('update', $aktivitas);

        if ($aktivitas->trashed()) {
            return redirect()
                ->route('admin.aktivitas.show', $aktivitas->id)
                ->with('warning', 'Aktivitas yang telah dihapus tidak dapat diedit. Pulihkan terlebih dahulu.');
        }

        $this->loadRelationsWithTrashed($aktivitas);

        return view('admin.aktivitas.edit', compact('aktivitas'));
    }

    /**
     * Update the specified aktivitas in storage.
     */
    public function update(UpdateAktivitasRequest $request, Aktivitas $aktivitas): RedirectResponse
    {
        $this->authorize('update', $aktivitas);

        try {
            $data = $request->validated();
            if ($request->hasFile('foto_kegiatan')) {
                $data['foto_kegiatan'] = $request->file('foto_kegiatan');
            }

            $this->aktivitasService->update($aktivitas, $data);

            return redirect()
                ->route('admin.aktivitas.index')
                ->with('success', 'Aktivitas harian berhasil diperbarui.');
        } catch (\Throwable $e) {
            Log::error('Admin gagal memperbarui aktivitas #' . $aktivitas->id . ': ' . $e->getMessage(), [
                'aktivitas_id' => $aktivitas->id,
                'exception' => $e,
            ]);

            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Gagal memperbarui aktivitas: ' . $e->getMessage());
        }
    }

    /**
     * Verify (approve/reject) or change status of an aktivitas by Super Admin.
     */
    public function verify(Request $request, Aktivitas $aktivitas): RedirectResponse
    {
        $this->authorize('update', $aktivitas);

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(AktivitasStatus::values())],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'catatan_guru' => ['nullable', 'string', 'max:1000'],
            'catatan_reviewer' => ['nullable', 'string', 'max:1000'],
        ], [
            'status.required' => 'Status aktivitas wajib dipilih.',
            'status.in' => 'Status aktivitas yang dipilih tidak valid.',
        ]);

        try {
            $updated = $this->aktivitasService->updateStatusByAdmin($aktivitas, $validated);
            $label = AktivitasStatus::tryFrom((string) $updated->status)?->label() ?? $updated->status;

            return redirect()
                ->back()
                ->with('success', "Status aktivitas berhasil diperbarui menjadi \"{$label}\".");
        } catch (\Throwable $e) {
            Log::error('Admin gagal mengubah status aktivitas #' . $aktivitas->id . ': ' . $e->getMessage(), [
                'aktivitas_id' => $aktivitas->id,
                'exception' => $e,
            ]);

            return redirect()
                ->back()
                ->with('error', 'Gagal memperbarui status aktivitas: ' . $e->getMessage());
        }
    }

    /**
     * Remove the specified aktivitas from storage (soft delete).
     */
    public function destroy(Aktivitas $aktivitas): RedirectResponse
    {
        $this->authorize('delete', $aktivitas);

        try {
            $this->aktivitasService->destroy($aktivitas);

            return redirect()
                ->route('admin.aktivitas.index')
                ->with('success', 'Aktivitas harian berhasil dihapus.');
        } catch (\Throwable $e) {
            Log::error('Admin gagal menghapus aktivitas #' . $aktivitas->id . ': ' . $e->getMessage(), [
                'aktivitas_id' => $aktivitas->id,
                'exception' => $e,
            ]);

            return redirect()
                ->back()
                ->with('error', 'Gagal menghapus aktivitas: ' . $e->getMessage());
        }
    }

    /**
     * Restore a soft-deleted aktivitas.
     */
    public function restore(Aktivitas $aktivitas): RedirectResponse
    {
        $this->authorize('restore', $aktivitas);

        try {
            $this->aktivitasService->restore($aktivitas);

            return redirect()
                ->route('admin.aktivitas.index')
                ->with('success', 'Aktivitas harian berhasil dipulihkan.');
        } catch (\Throwable $e) {
            Log::error('Admin gagal memulihkan aktivitas #' . $aktivitas->id . ': ' . $e->getMessage(), [
                'aktivitas_id' => $aktivitas->id,
                'exception' => $e,
            ]);

            return redirect()
                ->back()
                ->with('error', 'Gagal memulihkan aktivitas: ' . $e->getMessage());
        }
    }

    /**
     * Permanently delete an aktivitas.
     */
    public function forceDelete(Aktivitas $aktivitas): RedirectResponse
    {
        $this->authorize('forceDelete', $aktivitas);

        try {
            $this->aktivitasService->forceDelete($aktivitas);

            return redirect()
                ->route('admin.aktivitas.index')
                ->with('success', 'Aktivitas harian berhasil dihapus permanen.');
        } catch (\Throwable $e) {
            Log::error('Admin gagal menghapus permanen aktivitas #' . $aktivitas->id . ': ' . $e->getMessage(), [
                'aktivitas_id' => $aktivitas->id,
                'exception' => $e,
            ]);

            return redirect()
                ->back()
                ->with('error', 'Gagal menghapus permanen aktivitas: ' . $e->getMessage());
        }
    }

    /**
     * Eager-load related entities including soft-deleted ones to prevent null pointers in Admin views.
     */
    private function loadRelationsWithTrashed(Aktivitas $aktivitas): void
    {
        $aktivitas->load([
            'penempatanPKL' => fn ($q) => $q->withTrashed(),
            'penempatanPKL.siswa' => fn ($q) => $q->withTrashed(),
            'penempatanPKL.guru' => fn ($q) => $q->withTrashed(),
            'penempatanPKL.dudi' => fn ($q) => $q->withTrashed(),
            'penempatanPKL.periodePKL' => fn ($q) => $q->withTrashed(),
            'approvedBy' => fn ($q) => $q->withTrashed(),
            'validatedBy' => fn ($q) => $q->withTrashed(),
        ]);
    }
}
