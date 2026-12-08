<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Absensi;
use App\Models\PenempatanPKL;
use App\Models\User;

/**
 * Policy for Absensi authorization using Spatie Permission.
 *
 * Hak akses:
 * - Super Admin: CRUD penuh
 * - Guru: Lihat absensi siswa bimbingan, validasi absensi
 * - Siswa: Check In, Check Out, lihat absensi sendiri
 *
 * NOTE: checkIn() and checkOut() are defined in PenempatanPKLPolicy,
 * because Siswa\AbsensiController::checkIn() and ::checkOut()
 * call `authorize('checkIn', $penempatanAktif)` where $penempatanAktif
 * is a PenempatanPKL model, causing Laravel to resolve PenempatanPKLPolicy.
 */
class AbsensiPolicy
{
    /**
     * Super Admin bypass — grant all abilities.
     */
    public function before(User $user, string $ability): bool|null
    {
        if ($user->hasRole('Super Admin')) {
            return true;
        }

        return null;
    }

    /**
     * Determine whether the user can view any absensi.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('absensi.view')
            || $user->hasRole('Guru')
            || $user->hasRole('Siswa')
            || $user->hasRole('DUDI');
    }

    /**
     * Determine whether the user can view the absensi.
     */
    public function view(User $user, Absensi $absensi): bool
    {
        // Guru can only view absensi of non-canceled students under their guidance
        if ($user->hasRole('Guru')) {
            $guru = $user->guru;
            $penempatan = $absensi->penempatanPKL;
            return $guru !== null
                && $penempatan !== null
                && $penempatan->status !== 'dibatalkan'
                && $penempatan->guru_id === $guru->id;
        }

        // Siswa can only view their own absensi
        if ($user->hasRole('Siswa')) {
            $siswa = $user->siswa;
            return $siswa !== null && $absensi->penempatanPKL?->siswa_id === $siswa->id;
        }

        // DUDI can only view absensi of non-canceled students in their company (primary or mentor)
        if ($user->hasRole('DUDI')) {
            $dudi = $user->getEffectiveDudi();
            $penempatan = $absensi->penempatanPKL;

            return $dudi !== null
                && $penempatan !== null
                && $penempatan->status !== 'dibatalkan'
                && $penempatan->dudi_id === $dudi->id;
        }

        return $user->hasPermissionTo('absensi.view');
    }

    /**
     * Menentukan apakah pengguna diizinkan membuat record absensi baru secara manual (Admin CRUD).
     *
     * Catatan Otorisasi:
     * - Super Admin dibypass langsung oleh metode before() di atas.
     * - Guru, DUDI, dan Siswa bernilai false karena tidak boleh membuat record absensi manual sembarangan.
     * - Alur Check-In mandiri Siswa diatur secara terpisah pada PenempatanPKLPolicy@checkIn.
     */
    public function create(User $user): bool
    {
        return false;
    }


    /**
     * Determine whether the user can update the absensi (admin CRUD).
     */
    public function update(User $user, Absensi $absensi): bool
    {
        return false;
    }

    /**
     * Determine whether the user can delete the absensi.
     */
    public function delete(User $user, Absensi $absensi): bool
    {
        return false;
    }

    /**
     * Determine whether the user can restore the absensi.
     */
    public function restore(User $user, Absensi $absensi): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the absensi.
     */
    public function forceDelete(User $user, Absensi $absensi): bool
    {
        return false;
    }

    /**
     * Verify/validate absensi ability for Guru and DUDI.
     */
    public function verify(User $user, Absensi $absensi): bool
    {
        if ($user->hasRole('Super Admin')) {
            return true;
        }

        if ($user->hasRole('Guru')) {
            $guru = $user->guru;
            $penempatan = $absensi->penempatanPKL;
            if ($guru !== null && $penempatan !== null && $penempatan->status !== 'dibatalkan') {
                return $penempatan->guru_id === $guru->id;
            }
        }

        if ($user->hasRole('DUDI')) {
            $dudi = $user->getEffectiveDudi();
            $penempatan = $absensi->penempatanPKL;
            if ($dudi !== null && $penempatan !== null && $penempatan->status !== 'dibatalkan') {
                return $penempatan->dudi_id === $dudi->id;
            }
        }

        return false;
    }
}
