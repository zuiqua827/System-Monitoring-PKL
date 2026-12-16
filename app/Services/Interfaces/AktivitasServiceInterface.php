<?php

declare(strict_types=1);

namespace App\Services\Interfaces;

use App\Models\Aktivitas;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Interface for Aktivitas (Daily Activity) business logic operations.
 */
interface AktivitasServiceInterface
{
    /**
     * Get paginated aktivitas with optional filters.
     *
     * @param array<string, mixed> $filters
     * @return LengthAwarePaginator<int, Aktivitas>
     */
    public function getPaginated(array $filters = []): LengthAwarePaginator;

    /**
     * Find an aktivitas by ID.
     */
    public function findOrFail(int $id): Aktivitas;

    /**
     * Store a new aktivitas.
     *
     * @param array<string, mixed> $data
     */
    public function store(array $data): Aktivitas;

    /**
     * Update an existing aktivitas.
     *
     * @param array<string, mixed> $data
     */
    public function update(Aktivitas $aktivitas, array $data): Aktivitas;

    /**
     * Soft delete an aktivitas.
     */
    public function destroy(Aktivitas $aktivitas): bool;

    /**
     * Restore a soft-deleted aktivitas.
     */
    public function restore(Aktivitas $aktivitas): bool;

    /**
     * Permanently delete an aktivitas.
     */
    public function forceDelete(Aktivitas $aktivitas): bool;

    /**
     * Get paginated aktivitas for a specific siswa.
     *
     * @param array<string, mixed> $filters
     * @return LengthAwarePaginator<int, Aktivitas>
     */
    public function getSiswaAktivitasPaginated(int $siswaId, array $filters = []): LengthAwarePaginator;

    /**
     * Get paginated aktivitas for a specific guru's bimbingan.
     *
     * @param array<string, mixed> $filters
     * @return LengthAwarePaginator<int, Aktivitas>
     */
    public function getGuruAktivitasPaginated(int $guruId, array $filters = []): LengthAwarePaginator;

    /**
     * Get paginated aktivitas for a specific dudi.
     *
     * @param array<string, mixed> $filters
     * @return LengthAwarePaginator<int, Aktivitas>
     */
    public function getDudiAktivitasPaginated(int $dudiId, array $filters = []): LengthAwarePaginator;

    /**
     * Submit aktivitas for validation (change status from draft to menunggu_validasi).
     */
    public function submit(Aktivitas $aktivitas): Aktivitas;

    /**
     * Validate (approve/reject) an aktivitas as a guru or DUDI.
     *
     * @param array<string, mixed> $data
     */
    public function validateAktivitas(Aktivitas $aktivitas, array $data): Aktivitas;

    /**
     * Verify or update the status of an aktivitas by Super Admin.
     *
     * @param array<string, mixed> $data
     */
    public function updateStatusByAdmin(Aktivitas $aktivitas, array $data): Aktivitas;

    /**
     * Bulk validate aktivitas for a specific DUDI.
     *
     * @param list<int> $aktivitasIds
     */
    public function bulkValidateByDudi(
        int $dudiId,
        array $aktivitasIds,
        string $status,
        ?string $catatan,
        int $validatorUserId,
    ): int;

    /**
     * Get weekly recap data grouped by student for a specific DUDI.
     *
     * @return array<string, mixed>
     */
    public function getDudiWeeklyRecap(
        int $dudiId,
        string $weekStart,
        string $weekEnd,
        ?int $siswaId = null,
        ?string $status = null,
    ): array;

    /**
     * Bulk validate all pending activities in a week for a specific DUDI.
     */
    public function bulkValidateWeekByDudi(
        int $dudiId,
        string $weekStart,
        string $weekEnd,
        string $status,
        ?string $catatan,
        int $validatorUserId,
        ?int $siswaId = null,
    ): int;

    /**
     * Get today's absensi untuk pengecekan sudah checkin.
     */
    public function hasCheckedInToday(int $penempatanPklId): bool;

    /**
     * Cek apakah siswa sudah check-in pada tanggal tertentu.
     */
    public function hasCheckedInOnDate(int $penempatanPklId, string $date): bool;
}

