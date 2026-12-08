<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\PengajuanKetidakhadiran;
use App\Repositories\Interfaces\PengajuanKetidakhadiranRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends EloquentRepository<PengajuanKetidakhadiran>
 */
class PengajuanKetidakhadiranRepository extends EloquentRepository implements PengajuanKetidakhadiranRepositoryInterface
{
    public function __construct(PengajuanKetidakhadiran $model)
    {
        parent::__construct($model);
    }

    /**
     * {@inheritDoc}
     */
    public function getBySiswaPaginated(
        int $siswaId,
        ?string $status = null,
        string $sortBy = 'tanggal',
        string $sortDirection = 'desc',
        int $perPage = 15
    ): LengthAwarePaginator {
        $query = $this->model->newQuery()
            ->with(['penempatanPKL.dudi', 'validator'])
            ->whereHas('penempatanPKL', function (Builder $query) use ($siswaId) {
                $query->where('siswa_id', $siswaId);
            });

        $allowedStatuses = ['menunggu', 'disetujui', 'ditolak'];
        if ($status !== null && in_array($status, $allowedStatuses, true)) {
            $query->where('status', $status);
        }

        $allowedSorts = ['tanggal', 'jenis', 'status', 'created_at'];
        $safeSortBy = in_array($sortBy, $allowedSorts, true) ? $sortBy : 'tanggal';
        $safeDirection = strtolower($sortDirection) === 'asc' ? 'asc' : 'desc';

        return $query
            ->orderBy($safeSortBy, $safeDirection)
            ->orderByDesc('id')
            ->paginate(min(max($perPage, 1), 100));
    }

    /**
     * {@inheritDoc}
     */
    public function getByDudiPaginated(
        int $dudiId,
        ?string $status = null,
        ?string $search = null,
        string $sortBy = 'tanggal',
        string $sortDirection = 'desc',
        int $perPage = 15
    ): LengthAwarePaginator {
        $query = $this->model->newQuery()
            ->with(['penempatanPKL.siswa.kelas.jurusan', 'penempatanPKL.guru', 'validator'])
            ->whereHas('penempatanPKL', function (Builder $query) use ($dudiId) {
                $query->where('dudi_id', $dudiId)
                    ->where('status', '!=', 'dibatalkan');
            });

        if ($search !== null && trim($search) !== '') {
            $keyword = trim($search);
            $query->whereHas('penempatanPKL.siswa', function (Builder $sq) use ($keyword) {
                $sq->where('nama', 'like', "%{$keyword}%")
                    ->orWhere('nis', 'like', "%{$keyword}%");
            });
        }

        $allowedStatuses = ['menunggu', 'disetujui', 'ditolak'];
        if ($status !== null && in_array($status, $allowedStatuses, true)) {
            $query->where('status', $status);
        }

        $allowedSorts = ['tanggal', 'jenis', 'status', 'created_at'];
        $safeSortBy = in_array($sortBy, $allowedSorts, true) ? $sortBy : 'tanggal';
        $safeDirection = strtolower($sortDirection) === 'asc' ? 'asc' : 'desc';

        return $query
            ->orderBy($safeSortBy, $safeDirection)
            ->orderByDesc('id')
            ->paginate(min(max($perPage, 1), 100));
    }

    /**
     * {@inheritDoc}
     */
    public function existsForDate(int $penempatanPklId, string $tanggal): bool
    {
        return $this->model->newQuery()
            ->where('penempatan_pkl_id', $penempatanPklId)
            ->whereDate('tanggal', $tanggal)
            ->whereIn('status', ['menunggu', 'disetujui'])
            ->exists();
    }

    /**
     * Restore a soft-deleted pengajuan model.
     */
    public function restore(Model $model): bool
    {
        /** @var PengajuanKetidakhadiran $model */
        return (bool) $model->restore();
    }

    /**
     * Permanently delete a pengajuan model.
     */
    public function forceDelete(Model $model): bool
    {
        return (bool) $model->forceDelete();
    }
}
