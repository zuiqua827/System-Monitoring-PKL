<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PenempatanPKL;
use App\Models\User;

/**
 * Policy for PenempatanPKL authorization using Spatie Permission.
 *
 * Uses permission-based checks via Spatie's hasPermissionTo().
 * Super Admin bypasses all permission checks via before().
 */
class PenempatanPKLPolicy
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
     * Determine whether the user can view any penempatan PKL.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('penempatan.view');
    }

    /**
     * Determine whether the user can view the penempatan PKL.
     */
    public function view(User $user, PenempatanPKL $penempatanPkl): bool
    {
        return $user->hasPermissionTo('penempatan.view');
    }

    /**
     * Determine whether the user can create penempatan PKL.
     */
    public function create(User $user): bool
    {
        return $user->hasPermissionTo('penempatan.create');
    }

    /**
     * Determine whether the user can update the penempatan PKL.
     */
    public function update(User $user, PenempatanPKL $penempatanPkl): bool
    {
        return $user->hasPermissionTo('penempatan.update');
    }

    /**
     * Determine whether the user can delete the penempatan PKL.
     */
    public function delete(User $user, PenempatanPKL $penempatanPkl): bool
    {
        return $user->hasPermissionTo('penempatan.delete');
    }

    /**
     * Determine whether the user can restore the penempatan PKL.
     */
    public function restore(User $user, PenempatanPKL $penempatanPkl): bool
    {
        return $user->hasPermissionTo('penempatan.restore');
    }

    /**
     * Determine whether the user can permanently delete the penempatan PKL.
     */
    public function forceDelete(User $user, PenempatanPKL $penempatanPkl): bool
    {
        return $user->hasPermissionTo('penempatan.forceDelete');
    }

    /**
     * Otorisasi Check In bagi Siswa pada data Penempatan PKL aktif miliknya.
     *
     * Alasan Teknis Penempatan di Policy Ini:
     * - Pada Siswa\AbsensiController::checkIn(), pemanggilan `$this->authorize('checkIn', $penempatanAktif)`
     *   mengirimkan instance model PenempatanPKL sebagai argumen kedua.
     * - Laravel secara otomatis mencari policy yang terdaftar untuk model tersebut, yaitu PenempatanPKLPolicy.
     *
     * Validasi Kepemilikan (Ownership Check):
     * - Memastikan bahwa record penempatan PKL tersebut benar-benar milik siswa yang sedang login ($siswa->id === $penempatanPkl->siswa_id).
     */
    public function checkIn(User $user, PenempatanPKL $penempatanPkl): bool
    {

        if ($user->hasRole('Super Admin')) {
            return true;
        }

        if ($user->hasRole('Siswa')) {
            $siswa = $user->siswa;
            if ($siswa !== null) {
                return $penempatanPkl->siswa_id === $siswa->id;
            }
        }

        return false;
    }

    /**
     * Determine whether the user can manage work mode (WFO/WFH) and geofence location settings.
     *
     * Allowed:
     * - Super Admin (also via before())
     * - Guru Pembimbing assigned directly to the placement
     *
     * Forbidden:
     * - Siswa, DUDI, and unrelated Guru accounts
     */
    public function manageLocation(User $user, PenempatanPKL $penempatanPkl): bool
    {
        if ($user->hasRole('Super Admin')) {
            return true;
        }

        if ($user->hasRole('Guru')) {
            $guru = $user->guru;
            if ($guru !== null) {
                return $penempatanPkl->guru_id === $guru->id
                    && $penempatanPkl->status !== 'dibatalkan';
            }
        }

        return false;
    }

    /**
     * Check Out ability for Siswa on their active PenempatanPKL.
     *
     * Delegates to checkIn since ownership check is identical.
     */
    public function checkOut(User $user, PenempatanPKL $penempatanPkl): bool
    {
        return $this->checkIn($user, $penempatanPkl);
    }
}
