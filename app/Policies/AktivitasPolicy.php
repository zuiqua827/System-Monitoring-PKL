<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Aktivitas;
use App\Models\User;

/**
 * Policy for Aktivitas (Daily Activity) authorization using Spatie Permission.
 *
 * Super Admin: full access via before()
 * Guru: view and validate aktivitas of students under their guidance
 * Siswa: manage own aktivitas (create, edit draft, delete draft, view own)
 */
class AktivitasPolicy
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
     * Determine whether the user can view any aktivitas.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('aktivitas.view')
            || $user->hasRole('Guru')
            || $user->hasRole('Siswa')
            || $user->hasRole('DUDI');
    }

    /**
     * Determine whether the user can view the aktivitas.
     */
    public function view(User $user, Aktivitas $aktivitas): bool
    {
        // Guru can only view aktivitas of non-canceled students under their guidance
        if ($user->hasRole('Guru')) {
            $guru = $user->guru;
            $penempatan = $aktivitas->penempatanPKL;
            return $guru !== null
                && $penempatan !== null
                && $penempatan->status !== 'dibatalkan'
                && $penempatan->guru_id === $guru->id;
        }

        // Siswa can only view own aktivitas
        if ($user->hasRole('Siswa')) {
            $siswa = $user->siswa;
            return $siswa !== null && $aktivitas->penempatanPKL?->siswa_id === $siswa->id;
        }

        // DUDI can only view aktivitas of non-canceled students in their company
        if ($user->hasRole('DUDI')) {
            $dudi = $user->getEffectiveDudi();
            $penempatan = $aktivitas->penempatanPKL;

            return $dudi !== null
                && $penempatan !== null
                && $penempatan->status !== 'dibatalkan'
                && $penempatan->dudi_id === $dudi->id;
        }

        return $user->hasPermissionTo('aktivitas.view');
    }

    /**
     * Determine whether the user can create aktivitas.
     */
    public function create(User $user): bool
    {
        if ($user->hasPermissionTo('aktivitas.create')) {
            return true;
        }

        // Siswa can create aktivitas
        return $user->hasRole('Siswa') && $user->siswa !== null;
    }

    /**
     * Determine whether the user can update the aktivitas.
     */
    public function update(User $user, Aktivitas $aktivitas): bool
    {
        // Siswa can edit own aktivitas only when status is draft or rejected (ditolak)
        if ($user->hasRole('Siswa')) {
            $siswa = $user->siswa;
            return $siswa !== null
                && $aktivitas->penempatanPKL?->siswa_id === $siswa->id
                && in_array($aktivitas->status, ['draft', 'ditolak'], true);
        }

        return $user->hasPermissionTo('aktivitas.update');
    }

    /**
     * Determine whether the user can delete the aktivitas.
     */
    public function delete(User $user, Aktivitas $aktivitas): bool
    {
        // Siswa can only delete own aktivitas that are still in draft
        if ($user->hasRole('Siswa')) {
            $siswa = $user->siswa;
            return $siswa !== null
                && $aktivitas->penempatanPKL?->siswa_id === $siswa->id
                && $aktivitas->status === 'draft';
        }

        return $user->hasPermissionTo('aktivitas.delete');
    }

    /**
     * Determine whether the user can restore the aktivitas.
     */
    public function restore(User $user, Aktivitas $aktivitas): bool
    {
        return $user->hasPermissionTo('aktivitas.restore');
    }

    /**
     * Determine whether the user can permanently delete the aktivitas.
     */
    public function forceDelete(User $user, Aktivitas $aktivitas): bool
    {
        return $user->hasPermissionTo('aktivitas.forceDelete');
    }

    /**
     * Determine whether the user can submit aktivitas for validation.
     */
    public function submit(User $user, Aktivitas $aktivitas): bool
    {
        // Siswa can submit own draft or revised (rejected) aktivitas
        if ($user->hasRole('Siswa') && $user->siswa) {
            return $aktivitas->penempatanPKL?->siswa_id === $user->siswa->id
                && in_array($aktivitas->status, ['draft', 'ditolak'], true);
        }

        return false;
    }

    /**
     * Determine whether the user can validate (approve/reject) aktivitas.
     */
    public function validate(User $user, Aktivitas $aktivitas): bool
    {
        // Guru can validate aktivitas of students under their guidance
        if ($user->hasRole('Guru') && $user->guru) {
            return $aktivitas->penempatanPKL?->guru_id === $user->guru->id
                && $aktivitas->status === 'menunggu_validasi';
        }

        // DUDI can validate aktivitas of non-canceled students placed in their company
        if ($user->hasRole('DUDI')) {
            $dudi = $user->getEffectiveDudi();
            $penempatan = $aktivitas->penempatanPKL;

            return $dudi !== null
                && $penempatan !== null
                && $penempatan->status !== 'dibatalkan'
                && $penempatan->dudi_id === $dudi->id
                && $aktivitas->status === 'menunggu_validasi';
        }

        return false;
    }
}

