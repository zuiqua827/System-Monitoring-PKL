<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Dudi;
use App\Models\Siswa;
use Illuminate\Database\Eloquent\Collection;

/**
 * Checks master data completeness for PKL operations.
 */
class DataReadinessService
{
    /**
     * Students without an active PenempatanPKL on an active PeriodePKL.
     *
     * @return Collection<int, Siswa>
     */
    public function getSiswaTanpaPenempatanAktif(): Collection
    {
        return Siswa::with(['kelas.jurusan', 'user'])
            ->whereDoesntHave('penempatan', function ($q): void {
                $q->where('status', 'aktif')
                    ->whereHas('periodePKL', function ($pq): void {
                        $pq->whereRaw('LOWER(status) = ?', ['aktif']);
                    });
            })
            ->orderBy('nama')
            ->get();
    }

    /**
     * DUDI records without a valid DUDI User account.
     *
     * @return Collection<int, Dudi>
     */
    public function getDudiTanpaAkun(): Collection
    {
        return Dudi::with('user')
            ->where(function ($q): void {
                $q->whereNull('user_id')
                    ->orWhereDoesntHave('user', function ($uq): void {
                        $uq->role(UserRole::DUDI->value);
                    });
            })
            ->orderBy('nama_perusahaan')
            ->get();
    }

    /**
     * DUDI records missing GPS coordinates (null or 0.0).
     *
     * @return Collection<int, Dudi>
     */
    public function getDudiTanpaKoordinat(): Collection
    {
        return Dudi::query()
            ->where(function ($q): void {
                $q->whereNull('latitude')
                    ->orWhereNull('longitude')
                    ->orWhere('latitude', 0)
                    ->orWhere('longitude', 0);
            })
            ->orderBy('nama_perusahaan')
            ->get();
    }
}
