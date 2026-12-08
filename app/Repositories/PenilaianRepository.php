<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\PenempatanPKL;
use App\Models\Penilaian;
use App\Repositories\Interfaces\PenilaianRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends EloquentRepository<Penilaian>
 */
class PenilaianRepository extends EloquentRepository implements PenilaianRepositoryInterface
{
    public function __construct(Penilaian $model)
    {
        parent::__construct($model);
    }

    /**
     * {@inheritDoc}
     */
    public function search(
        ?string $keyword = null,
        ?string $status = null,
        ?int $guruId = null,
        ?int $periodeId = null,
        string $sortBy = 'created_at',
        string $sortDirection = 'desc',
        int $perPage = 15,
    ): LengthAwarePaginator {
        $query = $this->newQuery()
            ->withTrashed()
            ->with([
                'penempatanPKL',
                'penempatanPKL.siswa',
                'penempatanPKL.guru',
                'penempatanPKL.dudi',
                'penempatanPKL.periodePKL',
                'dinilaiOleh',
            ]);

        // Search by keyword (siswa, guru, dudi)
        if ($keyword !== null && $keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->whereHas('penempatanPKL.siswa', function ($sq) use ($keyword): void {
                    $sq->where('nama', 'like', "%{$keyword}%")
                       ->orWhere('nis', 'like', "%{$keyword}%");
                })
                ->orWhereHas('penempatanPKL.guru', function ($gq) use ($keyword): void {
                    $gq->where('nama', 'like', "%{$keyword}%");
                })
                ->orWhereHas('penempatanPKL.dudi', function ($dq) use ($keyword): void {
                    $dq->where('nama_perusahaan', 'like', "%{$keyword}%");
                })
                ->orWhere('predikat', 'like', "%{$keyword}%");
            });
        }

        // Filter by status
        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        // Filter by guru
        if ($guruId !== null) {
            $query->whereHas('penempatanPKL', function ($pq) use ($guruId): void {
                $pq->where('guru_id', $guruId);
            });
        }

        // Filter by periode
        if ($periodeId !== null) {
            $query->whereHas('penempatanPKL', function ($pq) use ($periodeId): void {
                $pq->where('periode_pkl_id', $periodeId);
            });
        }

        // Sorting - safe whitelist
        $allowedSorts = ['created_at', 'status', 'nilai_akhir', 'predikat', 'updated_at'];
        $sortBy = in_array($sortBy, $allowedSorts, true) ? $sortBy : 'created_at';
        $sortDirection = in_array($sortDirection, ['asc', 'desc'], true) ? $sortDirection : 'desc';

        return $query
            ->orderBy($sortBy, $sortDirection)
            ->orderByDesc('id')
            ->paginate(min(max($perPage, 1), 100));
    }

    /**
     * {@inheritDoc}
     */
    public function getByGuruPaginated(
        int $guruId,
        ?string $keyword = null,
        ?string $status = null,
        ?int $periodeId = null,
        string $sortBy = 'created_at',
        string $sortDirection = 'desc',
        int $perPage = 15,
    ): LengthAwarePaginator {
        $query = $this->newQuery()
            ->with([
                'penempatanPKL',
                'penempatanPKL.siswa.kelas.jurusan',
                'penempatanPKL.guru',
                'penempatanPKL.dudi',
                'penempatanPKL.periodePKL',
                'dinilaiOleh',
            ])
            ->whereHas('penempatanPKL', function ($q) use ($guruId): void {
                $q->where('guru_id', $guruId)
                    ->where('status', '!=', 'dibatalkan');
            });

        if ($keyword !== null && $keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->whereHas('penempatanPKL.siswa', function ($sq) use ($keyword): void {
                    $sq->where('nama', 'like', "%{$keyword}%")
                       ->orWhere('nis', 'like', "%{$keyword}%");
                })
                ->orWhereHas('penempatanPKL.dudi', function ($dq) use ($keyword): void {
                    $dq->where('nama_perusahaan', 'like', "%{$keyword}%");
                });
            });
        }

        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        if ($periodeId !== null) {
            $query->whereHas('penempatanPKL', function ($pq) use ($periodeId): void {
                $pq->where('periode_pkl_id', $periodeId);
            });
        }

        $allowedSorts = ['created_at', 'status', 'nilai_akhir', 'predikat', 'updated_at'];
        $sortBy = in_array($sortBy, $allowedSorts, true) ? $sortBy : 'created_at';
        $sortDirection = in_array($sortDirection, ['asc', 'desc'], true) ? $sortDirection : 'desc';

        return $query
            ->orderBy($sortBy, $sortDirection)
            ->orderByDesc('id')
            ->paginate(min(max($perPage, 1), 100));
    }

    /**
     * {@inheritDoc}
     */
    public function getGuruPlacementMonitorPaginated(
        int $guruId,
        ?string $keyword = null,
        ?string $status = null,
        ?int $periodeId = null,
        string $sortBy = 'created_at',
        string $sortDirection = 'desc',
        int $perPage = 15,
    ): LengthAwarePaginator {
        $query = $this->buildGuruPlacementBaseQuery($guruId, $keyword, $periodeId)
            ->with([
                'siswa.kelas.jurusan',
                'guru',
                'dudi',
                'periodePKL',
                'penilaian.dinilaiOleh',
            ])
            ->leftJoin('penilaian as p_sort', function ($join): void {
                $join->on('p_sort.penempatan_pkl_id', '=', 'penempatan_pkl.id')
                    ->whereNull('p_sort.deleted_at');
            })
            ->select('penempatan_pkl.*');

        if ($status === 'belum_dinilai') {
            $query->whereDoesntHave('penilaian');
        } elseif ($status !== null && $status !== '') {
            $query->whereHas('penilaian', fn ($pq) => $pq->where('status', $status));
        }

        $sortDirection = in_array($sortDirection, ['asc', 'desc'], true) ? $sortDirection : 'desc';
        $dirSql = $sortDirection === 'asc' ? 'ASC' : 'DESC';

        match ($sortBy) {
            'nilai_akhir' => $query->orderByRaw("CASE WHEN p_sort.nilai_akhir IS NULL THEN 1 ELSE 0 END ASC, p_sort.nilai_akhir {$dirSql}"),
            'predikat' => $query->orderByRaw("CASE WHEN p_sort.predikat IS NULL THEN 1 ELSE 0 END ASC, p_sort.predikat {$dirSql}"),
            'status' => $query->orderByRaw("CASE WHEN p_sort.status = 'final' THEN 1 WHEN p_sort.status = 'draft' THEN 2 ELSE 3 END {$dirSql}"),
            'updated_at' => $query->orderByRaw("COALESCE(p_sort.updated_at, penempatan_pkl.updated_at) {$dirSql}"),
            default => $query->orderByRaw("COALESCE(p_sort.created_at, penempatan_pkl.created_at) {$dirSql}"),
        };

        return $query
            ->orderByDesc('penempatan_pkl.id')
            ->paginate(min(max($perPage, 1), 100));
    }

    /**
     * {@inheritDoc}
     */
    public function getGuruPenilaianStats(
        int $guruId,
        ?string $keyword = null,
        ?int $periodeId = null,
    ): array {
        $stats = $this->buildGuruPlacementBaseQuery($guruId, $keyword, $periodeId)
            ->leftJoin('penilaian as p', function ($join): void {
                $join->on('p.penempatan_pkl_id', '=', 'penempatan_pkl.id')
                    ->whereNull('p.deleted_at');
            })
            ->selectRaw("
                COUNT(*) as total_siswa,
                SUM(CASE WHEN p.id IS NOT NULL THEN 1 ELSE 0 END) as sudah_dinilai,
                SUM(CASE WHEN p.status = 'final' THEN 1 ELSE 0 END) as final_count,
                SUM(CASE WHEN p.status = 'draft' THEN 1 ELSE 0 END) as draft_count,
                SUM(CASE WHEN p.id IS NULL THEN 1 ELSE 0 END) as belum_dinilai
            ")
            ->first();

        return [
            'total_siswa' => (int) ($stats->total_siswa ?? 0),
            'sudah_dinilai' => (int) ($stats->sudah_dinilai ?? 0),
            'final' => (int) ($stats->final_count ?? 0),
            'draft' => (int) ($stats->draft_count ?? 0),
            'belum_dinilai' => (int) ($stats->belum_dinilai ?? 0),
        ];
    }

    /**
     * Build base placement query scoped strictly to non-canceled students under a Guru.
     *
     * @return \Illuminate\Database\Eloquent\Builder<PenempatanPKL>
     */
    private function buildGuruPlacementBaseQuery(
        int $guruId,
        ?string $keyword = null,
        ?int $periodeId = null,
    ): \Illuminate\Database\Eloquent\Builder {
        $query = PenempatanPKL::query()
            ->where('penempatan_pkl.guru_id', $guruId)
            ->where('penempatan_pkl.status', '!=', 'dibatalkan');

        if ($keyword !== null && $keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->whereHas('siswa', function ($sq) use ($keyword): void {
                    $sq->where('nama', 'like', "%{$keyword}%")
                        ->orWhere('nis', 'like', "%{$keyword}%");
                })->orWhereHas('dudi', function ($dq) use ($keyword): void {
                    $dq->where('nama_perusahaan', 'like', "%{$keyword}%");
                });
            });
        }

        if ($periodeId !== null) {
            $query->where('penempatan_pkl.periode_pkl_id', $periodeId);
        }

        return $query;
    }

    /**
     * {@inheritDoc}
     */
    public function getBySiswaPaginated(
        int $siswaId,
        string $sortBy = 'created_at',
        string $sortDirection = 'desc',
        int $perPage = 15,
    ): LengthAwarePaginator {
        $query = $this->newQuery()
            ->with([
                'penempatanPKL',
                'penempatanPKL.siswa',
                'penempatanPKL.guru',
                'penempatanPKL.dudi',
                'penempatanPKL.periodePKL',
                'dinilaiOleh',
            ])
            ->whereHas('penempatanPKL', function ($q) use ($siswaId): void {
                $q->where('siswa_id', $siswaId);
            });

        $allowedSorts = ['created_at', 'status', 'nilai_akhir', 'predikat', 'updated_at'];
        $sortBy = in_array($sortBy, $allowedSorts, true) ? $sortBy : 'created_at';
        $sortDirection = in_array($sortDirection, ['asc', 'desc'], true) ? $sortDirection : 'desc';

        return $query
            ->orderBy($sortBy, $sortDirection)
            ->orderByDesc('id')
            ->paginate(min(max($perPage, 1), 100));
    }

    public function getByDudiPaginated(
        int $dudiId,
        ?string $keyword = null,
        ?string $status = null,
        ?int $periodeId = null,
        string $sortBy = 'created_at',
        string $sortDirection = 'desc',
        int $perPage = 15,
    ): LengthAwarePaginator {
        $query = $this->newQuery()
            ->with([
                'penempatanPKL',
                'penempatanPKL.siswa.kelas.jurusan',
                'penempatanPKL.guru',
                'penempatanPKL.dudi',
                'penempatanPKL.periodePKL',
                'dinilaiOleh',
            ])
            ->whereHas('penempatanPKL', function ($q) use ($dudiId): void {
                $q->where('dudi_id', $dudiId)
                  ->where('status', '!=', 'dibatalkan');
            });

        if ($keyword !== null && $keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->whereHas('penempatanPKL.siswa', function ($sq) use ($keyword): void {
                    $sq->where('nama', 'like', "%{$keyword}%")
                       ->orWhere('nis', 'like', "%{$keyword}%");
                });
            });
        }

        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        if ($periodeId !== null) {
            $query->whereHas('penempatanPKL', function ($pq) use ($periodeId): void {
                $pq->where('periode_pkl_id', $periodeId);
            });
        }

        $allowedSorts = ['created_at', 'status', 'nilai_akhir', 'predikat', 'updated_at'];
        $sortBy = in_array($sortBy, $allowedSorts, true) ? $sortBy : 'created_at';
        $sortDirection = in_array($sortDirection, ['asc', 'desc'], true) ? $sortDirection : 'desc';

        return $query
            ->orderBy($sortBy, $sortDirection)
            ->orderByDesc('id')
            ->paginate(min(max($perPage, 1), 100));
    }

    /**
     * {@inheritDoc}
     */
    public function allWithTrashed(): Collection
    {
        return $this->model->newQuery()->withTrashed()
            ->with([
                'penempatanPKL',
                'penempatanPKL.siswa',
                'penempatanPKL.guru',
                'penempatanPKL.dudi',
                'penempatanPKL.periodePKL',
                'dinilaiOleh',
            ])
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function restore(Penilaian $penilaian): bool
    {
        return (bool) $penilaian->restore();
    }

    /**
     * {@inheritDoc}
     */
    public function forceDelete(Penilaian $penilaian): bool
    {
        return (bool) $penilaian->forceDelete();
    }
}
