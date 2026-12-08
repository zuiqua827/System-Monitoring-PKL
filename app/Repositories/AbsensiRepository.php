<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Absensi;
use App\Repositories\Interfaces\AbsensiRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * @extends EloquentRepository<Absensi>
 */
class AbsensiRepository extends EloquentRepository implements AbsensiRepositoryInterface
{
    public function __construct(Absensi $model)
    {
        parent::__construct($model);
    }

    /**
     * {@inheritDoc}
     */
    public function search(
        ?string $keyword = null,
        ?string $tanggal = null,
        ?string $status = null,
        ?int $periodeId = null,
        string $sortBy = 'tanggal',
        string $sortDirection = 'desc',
        int $perPage = 15,
    ): LengthAwarePaginator {
        $query = $this->newQuery()->withTrashed()
            ->with([
                'penempatanPKL',
                'penempatanPKL.siswa',
                'penempatanPKL.guru',
                'penempatanPKL.dudi',
                'penempatanPKL.periodePKL',
            ]);

        // Search keyword (siswa, guru, dudi)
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
                });
            });
        }

        // Filter by tanggal
        if ($tanggal !== null && $tanggal !== '') {
            $query->whereDate('tanggal', $tanggal);
        }

        // Filter by status
        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        // Filter by periode
        if ($periodeId !== null) {
            $query->whereHas('penempatanPKL', function ($pq) use ($periodeId): void {
                $pq->where('periode_pkl_id', $periodeId);
            });
        }

        // Sorting - safe whitelist
        $allowedSorts = ['tanggal', 'status', 'jam_masuk', 'jam_keluar', 'created_at'];
        $sortBy = in_array($sortBy, $allowedSorts, true) ? $sortBy : 'tanggal';
        $sortDirection = in_array($sortDirection, ['asc', 'desc'], true) ? $sortDirection : 'desc';

        return $query
            ->orderBy($sortBy, $sortDirection)
            ->orderByDesc('id')
            ->paginate(min(max($perPage, 1), 100));
    }

    /**
     * {@inheritDoc}
     */
    public function getByPenempatan(int $penempatanPklId): Collection
    {
        return $this->newQuery()
            ->with([
                'penempatanPKL',
                'penempatanPKL.siswa',
                'penempatanPKL.guru',
                'penempatanPKL.dudi',
                'penempatanPKL.periodePKL',
            ])
            ->where('penempatan_pkl_id', $penempatanPklId)
            ->orderBy('tanggal', 'desc')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function findTodayByPenempatan(int $penempatanPklId): ?Absensi
    {
        $timezone = (string) config('pkl.absensi.timezone', config('app.timezone', 'Asia/Jakarta'));
        $today = Carbon::today($timezone)->toDateString();
        $yesterday = Carbon::yesterday($timezone)->toDateString();

        // 1. Prioritize an open active session (checked in, not yet checked out, and not auto-closed)
        // from today or yesterday (overnight shift)
        /** @var Absensi|null $openSession */
        $openSession = $this->newQuery()
            ->with(['shift'])
            ->where('penempatan_pkl_id', $penempatanPklId)
            ->where(function ($q) use ($today, $yesterday): void {
                $q->whereDate('tanggal', $today)
                    ->orWhereDate('tanggal', $yesterday);
            })
            ->whereNotNull('jam_masuk')
            ->whereNull('jam_keluar')
            ->where('lupa_checkout', false)
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->first();

        if ($openSession !== null) {
            return $openSession;
        }

        // 2. Otherwise return today's record (e.g. already checked out, or izin/sakit/alpha)
        /** @var Absensi|null $absensi */
        $absensi = $this->newQuery()
            ->with(['shift'])
            ->where('penempatan_pkl_id', $penempatanPklId)
            ->whereDate('tanggal', $today)
            ->first();

        return $absensi;
    }

    /**
     * {@inheritDoc}
     */
    public function lockTodayByPenempatan(int $penempatanPklId): ?Absensi
    {
        $timezone = (string) config('pkl.absensi.timezone', config('app.timezone', 'Asia/Jakarta'));
        $today = Carbon::today($timezone)->toDateString();
        $yesterday = Carbon::yesterday($timezone)->toDateString();

        // 1. Lock an open active session from today or yesterday (supports overnight check-out past 00:00)
        // while excluding sessions already closed as lupa_checkout
        /** @var Absensi|null $openSession */
        $openSession = $this->newQuery()
            ->where('penempatan_pkl_id', $penempatanPklId)
            ->where(function ($q) use ($today, $yesterday): void {
                $q->whereDate('tanggal', $today)
                    ->orWhereDate('tanggal', $yesterday);
            })
            ->whereNotNull('jam_masuk')
            ->whereNull('jam_keluar')
            ->where('lupa_checkout', false)
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();

        if ($openSession !== null) {
            return $openSession;
        }

        // 2. Fall back to locking today's record so duplicate check-out errors are accurate
        /** @var Absensi|null $absensi */
        $absensi = $this->newQuery()
            ->where('penempatan_pkl_id', $penempatanPklId)
            ->whereDate('tanggal', $today)
            ->lockForUpdate()
            ->first();

        return $absensi;
    }

    /**
     * {@inheritDoc}
     */
    public function findByPenempatanAndTanggal(int $penempatanPklId, string|\DateTimeInterface $tanggal): ?Absensi
    {
        /** @var Absensi|null $absensi */
        $absensi = $this->newQuery()
            ->where('penempatan_pkl_id', $penempatanPklId)
            ->whereDate('tanggal', $tanggal)
            ->first();

        return $absensi;
    }

    /**
     * {@inheritDoc}
     */
    public function getBySiswa(int $siswaId): Collection
    {
        return $this->newQuery()
            ->with([
                'penempatanPKL',
                'penempatanPKL.siswa',
                'penempatanPKL.guru',
                'penempatanPKL.dudi',
                'penempatanPKL.periodePKL',
            ])
            ->whereHas('penempatanPKL', function ($q) use ($siswaId): void {
                $q->where('siswa_id', $siswaId);
            })
            ->orderBy('tanggal', 'desc')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function getBySiswaPaginated(
        int $siswaId,
        ?string $tanggal = null,
        ?string $status = null,
        string $sortBy = 'tanggal',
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
                'shift',
            ])
            ->whereHas('penempatanPKL', function ($q) use ($siswaId): void {
                $q->where('siswa_id', $siswaId);
            });

        if ($tanggal !== null && $tanggal !== '') {
            $query->whereDate('tanggal', $tanggal);
        }

        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        $allowedSorts = ['tanggal', 'status', 'jam_masuk', 'jam_keluar', 'created_at'];
        $sortBy = in_array($sortBy, $allowedSorts, true) ? $sortBy : 'tanggal';
        $sortDirection = in_array($sortDirection, ['asc', 'desc'], true) ? $sortDirection : 'desc';

        return $query
            ->orderBy($sortBy, $sortDirection)
            ->orderByDesc('id')
            ->paginate(min(max($perPage, 1), 100));
    }

/**
     * {@inheritDoc}
     */
    public function getByDudiPaginated(
        int $dudiId,
        ?string $keyword = null,
        ?string $tanggal = null,
        ?string $status = null,
        ?int $periodeId = null,
        string $sortBy = 'tanggal',
        string $sortDirection = 'desc',
        int $perPage = 15,
        ?string $statusValidasi = null,
    ): LengthAwarePaginator {
        $query = $this->newQuery()
            ->with([
                'penempatanPKL',
                'penempatanPKL.siswa.kelas.jurusan',
                'penempatanPKL.guru',
                'penempatanPKL.dudi',
                'penempatanPKL.periodePKL',
                'validatedBy',
            ])
            ->whereHas('penempatanPKL', function ($q) use ($dudiId): void {
                $q->where('dudi_id', $dudiId)
                  ->where('status', '!=', 'dibatalkan');
            });

        if ($statusValidasi !== null && $statusValidasi !== '') {
            $query->where('status_validasi', $statusValidasi);
        }

        if ($keyword !== null && $keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->whereHas('penempatanPKL.siswa', function ($sq) use ($keyword): void {
                    $sq->where('nama', 'like', "%{$keyword}%")
                       ->orWhere('nis', 'like', "%{$keyword}%");
                });
            });
        }

        if ($tanggal !== null && $tanggal !== '') {
            $query->whereDate('tanggal', $tanggal);
        }

        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        if ($periodeId !== null) {
            $query->whereHas('penempatanPKL', function ($pq) use ($periodeId): void {
                $pq->where('periode_pkl_id', $periodeId);
            });
        }

        $allowedSorts = ['tanggal', 'status', 'jam_masuk', 'jam_keluar', 'created_at'];
        $sortBy = in_array($sortBy, $allowedSorts, true) ? $sortBy : 'tanggal';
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
        ?string $tanggal = null,
        ?string $status = null,
        ?int $periodeId = null,
        string $sortBy = 'tanggal',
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

        if ($tanggal !== null && $tanggal !== '') {
            $query->whereDate('tanggal', $tanggal);
        }

        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        if ($periodeId !== null) {
            $query->whereHas('penempatanPKL', function ($pq) use ($periodeId): void {
                $pq->where('periode_pkl_id', $periodeId);
            });
        }

        $allowedSorts = ['tanggal', 'status', 'jam_masuk', 'jam_keluar', 'created_at'];
        $sortBy = in_array($sortBy, $allowedSorts, true) ? $sortBy : 'tanggal';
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
            ])
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function restore(Absensi $absensi): bool
    {
        return (bool) $absensi->restore();
    }

    /**
     * {@inheritDoc}
     */
    public function forceDelete(Absensi $absensi): bool
    {
        return (bool) $absensi->forceDelete();
    }
}

