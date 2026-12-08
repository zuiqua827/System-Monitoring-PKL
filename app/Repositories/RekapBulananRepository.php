<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Absensi;
use App\Models\Aktivitas;
use App\Models\PenempatanPKL;
use App\Models\Siswa;
use App\Repositories\Interfaces\RekapBulananRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class RekapBulananRepository implements RekapBulananRepositoryInterface
{
    /**
     * {@inheritDoc}
     */
    public function getAbsensiBySiswaAndDateRange(
        int $siswaId,
        string $startDate,
        string $endDate,
        ?int $guruId = null,
        ?int $dudiId = null,
    ): Collection {
        return Absensi::query()
            ->with(['penempatanPKL'])
            ->whereHas('penempatanPKL', function ($query) use ($siswaId, $guruId, $dudiId): void {
                $query->where('siswa_id', $siswaId)
                    ->where('status', '!=', 'dibatalkan')
                    ->when($guruId !== null, fn ($q) => $q->where('guru_id', $guruId))
                    ->when($dudiId !== null, fn ($q) => $q->where('dudi_id', $dudiId));
            })
            ->whereDate('tanggal', '>=', $startDate)
            ->whereDate('tanggal', '<=', $endDate)
            ->orderBy('tanggal', 'asc')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function getAktivitasBySiswaAndDateRange(
        int $siswaId,
        string $startDate,
        string $endDate,
        ?int $guruId = null,
        ?int $dudiId = null,
    ): Collection {
        return Aktivitas::query()
            ->with([
                'approvedBy:id,name',
                'validatedBy:id,name',
                'penempatanPKL.guru:id,nama',
                'penempatanPKL.dudi:id,nama_perusahaan',
            ])
            ->whereHas('penempatanPKL', function ($query) use ($siswaId, $guruId, $dudiId): void {
                $query->where('siswa_id', $siswaId)
                    ->where('status', '!=', 'dibatalkan')
                    ->when($guruId !== null, fn ($q) => $q->where('guru_id', $guruId))
                    ->when($dudiId !== null, fn ($q) => $q->where('dudi_id', $dudiId));
            })
            ->whereDate('tanggal', '>=', $startDate)
            ->whereDate('tanggal', '<=', $endDate)
            ->orderBy('tanggal', 'asc')
            ->orderBy('jam_mulai', 'asc')
            ->orderBy('id', 'asc')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function getEligibleSiswaForGuru(int $guruId): Collection
    {
        $penempatans = PenempatanPKL::query()
            ->with(['siswa.kelas.jurusan'])
            ->where('guru_id', $guruId)
            ->where('status', '!=', 'dibatalkan')
            ->whereNotNull('siswa_id')
            ->get();

        return $this->extractSortedUniqueSiswa($penempatans);
    }

    /**
     * {@inheritDoc}
     */
    public function getEligibleSiswaForDudi(int $dudiId): Collection
    {
        $penempatans = PenempatanPKL::query()
            ->with(['siswa.kelas.jurusan'])
            ->where('dudi_id', $dudiId)
            ->where('status', '!=', 'dibatalkan')
            ->whereNotNull('siswa_id')
            ->get();

        return $this->extractSortedUniqueSiswa($penempatans);
    }

    /**
     * Extract unique sorted Siswa models from placement rows.
     *
     * @param Collection<int, PenempatanPKL> $penempatans
     * @return Collection<int, Siswa>
     */
    private function extractSortedUniqueSiswa(Collection $penempatans): Collection
    {
        $siswaList = $penempatans
            ->pluck('siswa')
            ->filter()
            ->unique('id')
            ->sortBy('nama', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        return new Collection($siswaList->all());
    }
}
