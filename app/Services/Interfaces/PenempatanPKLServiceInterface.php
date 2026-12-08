<?php

declare(strict_types=1);

namespace App\Services\Interfaces;

use App\Models\PenempatanPKL;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Interface for PenempatanPKL business logic operations.
 */
interface PenempatanPKLServiceInterface
{
    /**
     * Get paginated penempatan with optional search and sorting.
     *
     * @return LengthAwarePaginator<int, PenempatanPKL>
     */
public function getPaginated(
        ?string $keyword = null,
        string $sortBy = 'created_at',
        string $sortDirection = 'desc',
        int $perPage = 15,
        ?int $jurusanId = null,
        ?int $kelasId = null,
        ?int $dudiId = null,
        ?int $guruId = null,
        ?string $status = null,
    ): LengthAwarePaginator;

    /**
     * Get paginated students for a specific DUDI.
     *
     * @return LengthAwarePaginator<int, PenempatanPKL>
     */
    public function getDudiSiswaPaginated(
        int $dudiId,
        ?string $keyword = null,
        string $sortBy = 'created_at',
        string $sortDirection = 'desc',
        int $perPage = 15,
        ?string $status = null,
    ): LengthAwarePaginator;

    /**
     * Get paginated non-deleted, non-canceled placements for Guru WFO/WFH location management.
     *
     * @return LengthAwarePaginator<int, PenempatanPKL>
     */
    public function getGuruLocationPaginated(
        int $guruId,
        ?string $keyword = null,
        string $sortBy = 'created_at',
        string $sortDirection = 'desc',
        int $perPage = 15,
        ?string $status = null,
    ): LengthAwarePaginator;

    /**
     * Find a penempatan PKL by ID.
     */
    public function findOrFail(int $id): PenempatanPKL;

    /**
     * Store a new penempatan PKL.
     *
     * @param array<string, mixed> $data
     */
    public function store(array $data): PenempatanPKL;

    /**
     * Update an existing penempatan PKL.
     *
     * @param array<string, mixed> $data
     */
    public function update(PenempatanPKL $penempatanPkl, array $data): PenempatanPKL;

    /**
     * Update work mode (WFO/WFH) and geofence location settings with audit logging.
     *
     * @param array<string, mixed> $data
     */
    public function updateLocationSettings(
        PenempatanPKL $penempatanPkl,
        User $actor,
        array $data,
        ?string $ipAddress = null,
    ): PenempatanPKL;

    /**
     * Soft delete a penempatan PKL.
     */
    public function destroy(PenempatanPKL $penempatanPkl): bool;

    /**
     * Restore a soft-deleted penempatan PKL.
     */
    public function restore(PenempatanPKL $penempatanPkl): bool;

    /**
     * Permanently delete a penempatan PKL.
     */
    public function forceDelete(PenempatanPKL $penempatanPkl): bool;
}
