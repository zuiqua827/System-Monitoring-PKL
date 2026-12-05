<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Dudi;
use App\Models\User;
use App\Repositories\Interfaces\DudiRepositoryInterface;
use App\Repositories\Interfaces\SiPintuRepositoryInterface;
use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Services\Interfaces\DudiServiceInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Service layer for DUDI business logic.
 *
 * Handles all business operations for DUDI module.
 * Controller should NOT contain business logic — it delegates to this service.
 *
 * Key difference from simple modules (Jurusan, Kelas, PeriodePKL):
 * DUDI has a belongsTo relationship with User.
 * Creating/updating/deleting DUDI also affects the associated User account.
 */
class DudiService extends Service implements DudiServiceInterface
{
    public function __construct(
        private readonly DudiRepositoryInterface $dudiRepository,
        private readonly UserRepositoryInterface $userRepository,
        private readonly SiPintuRepositoryInterface $siPintuRepository,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function getPaginated(
        ?string $keyword = null,
        string $sortBy = 'nama_perusahaan',
        string $sortDirection = 'asc',
        int $perPage = 15,
    ): LengthAwarePaginator {
        return $this->dudiRepository->search($keyword, $sortBy, $sortDirection, $perPage);
    }

    /**
     * {@inheritDoc}
     */
    public function findOrFail(int $id): Dudi
    {
        /** @var Dudi|null $dudi */
        $dudi = $this->dudiRepository->find($id);

        if ($dudi === null) {
            throw new ModelNotFoundException('DUDI tidak ditemukan.');
        }

        return $dudi;
    }

    /**
     * {@inheritDoc}
     *
     * Business Rules:
     * 1. Create User account with role "DUDI"
     * 2. Use provided password or generate a random one-time password (hashed via Hash::make, must_change_password = true)
     * 3. Create Dudi record linked to the new User
     * 4. All within a single database transaction
     */
    public function store(array $data): Dudi
    {
        $hasExplicitPassword = isset($data['password']) && is_string($data['password']) && $data['password'] !== '';
        $plainPassword = $hasExplicitPassword
            ? (string) $data['password']
            : Str::password(16);
        $mustChangePassword = ! $hasExplicitPassword;

        /** @var Dudi $dudi */
        $dudi = $this->transaction(function () use ($data, $plainPassword, $mustChangePassword): Model {
            $existingUser = User::withTrashed()->where('email', $data['email'])->first();
            if ($existingUser !== null) {
                if ($existingUser->trashed()) {
                    $existingUser->restore();
                }
                $existingUser->update([
                    'name' => $data['nama_perusahaan'],
                    'password' => Hash::make($plainPassword),
                    'must_change_password' => $mustChangePassword,
                    'email_verified_at' => $existingUser->email_verified_at ?? now(),
                ]);
                if (! $existingUser->hasRole(UserRole::DUDI->value)) {
                    $existingUser->assignRole(UserRole::DUDI->value);
                }

                $existingDudi = Dudi::withTrashed()->where('user_id', $existingUser->id)->first();
                if ($existingDudi !== null) {
                    if ($existingDudi->trashed()) {
                        $existingDudi->restore();
                    }
                    $existingDudi->update([
                        'nama_perusahaan' => $data['nama_perusahaan'],
                        'penanggung_jawab' => $data['penanggung_jawab'],
                        'email_perusahaan' => $data['email_perusahaan'] ?? $data['email'] ?? null,
                        'no_telepon' => $data['no_telepon'],
                        'alamat' => $data['alamat'],
                        'kecamatan' => $data['kecamatan'] ?? null,
                        'kabupaten' => $data['kabupaten'] ?? null,
                        'provinsi' => $data['provinsi'] ?? null,
                        'latitude' => $data['latitude'] ?? null,
                        'longitude' => $data['longitude'] ?? null,
                        'status_aktif' => $data['status_aktif'] ?? true,
                        'sync_status' => $existingDudi->sipintu_id !== null ? Dudi::SYNC_SYNCED : Dudi::SYNC_PENDING,
                    ]);

                    return $existingDudi;
                }
            }

            // 1. Create active User account so students can immediately be placed and check in
            /** @var \App\Models\User $user */
            $user = $this->userRepository->create([
                'name' => $data['nama_perusahaan'],
                'email' => $data['email'],
                'password' => Hash::make($plainPassword),
                'must_change_password' => $mustChangePassword,
                'email_verified_at' => now(),
            ]);

            // 2. Assign DUDI role via Spatie
            $user->assignRole(UserRole::DUDI->value);

            // 3. Create Dudi record linked to the User with sync_status = 'pending'
            return $this->dudiRepository->create([
                'user_id' => $user->id,
                'sync_status' => Dudi::SYNC_PENDING,
                'last_synced_at' => null,
                'sync_error' => null,
                'nama_perusahaan' => $data['nama_perusahaan'],
                'penanggung_jawab' => $data['penanggung_jawab'],
                'email_perusahaan' => $data['email_perusahaan'] ?? $data['email'] ?? null,
                'no_telepon' => $data['no_telepon'],
                'alamat' => $data['alamat'],
                'kecamatan' => $data['kecamatan'] ?? null,
                'kabupaten' => $data['kabupaten'] ?? null,
                'provinsi' => $data['provinsi'] ?? null,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'status_aktif' => $data['status_aktif'] ?? true,
            ]);
        });

        if (! $hasExplicitPassword && app()->bound('session.store')) {
            session()->flash('generated_dudi_password', $plainPassword);
        }

        return $dudi;
    }

    /**
     * {@inheritDoc}
     *
     * Business Rules:
     * 1. Update Dudi record
     * 2. Sync User name and email if changed
     * 3. All within a single database transaction
     */
    public function update(Dudi $dudi, array $data): Dudi
    {
        /** @var Dudi $updated */
        $updated = $this->transaction(function () use ($dudi, $data): Model {
            // 1. Update the associated User account if one exists
            if ($dudi->user !== null) {
                $userUpdateData = ['name' => $data['nama_perusahaan']];

                if (isset($data['email'])) {
                    $userUpdateData['email'] = $data['email'];
                }

                $this->userRepository->update($dudi->user, $userUpdateData);
            }

            // 2. Update Dudi record
            $dudiUpdateData = [
                'nama_perusahaan' => $data['nama_perusahaan'],
                'penanggung_jawab' => $data['penanggung_jawab'],
                'no_telepon' => $data['no_telepon'],
                'alamat' => $data['alamat'],
                'kecamatan' => $data['kecamatan'] ?? null,
                'kabupaten' => $data['kabupaten'] ?? null,
                'provinsi' => $data['provinsi'] ?? null,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'status_aktif' => $data['status_aktif'] ?? true,
            ];

            if (isset($data['email'])) {
                $dudiUpdateData['email_perusahaan'] = $data['email'];
            }

            return $this->dudiRepository->update($dudi, $dudiUpdateData);
        });

        return $updated;
    }

    /**
     * {@inheritDoc}
     *
     * Soft deletes both the Dudi record and its associated User.
     */
    public function destroy(Dudi $dudi): bool
    {
        return $this->transaction(function () use ($dudi): bool {
            $dudi->user?->delete();

            return $this->dudiRepository->delete($dudi);
        });
    }

    /**
     * {@inheritDoc}
     *
     * Restores both the Dudi record and its associated User.
     */
    public function restore(Dudi $dudi): bool
    {
        return $this->transaction(function () use ($dudi): bool {
            $dudi->user()->withTrashed()->first()?->restore();

            return $this->dudiRepository->restore($dudi);
        });
    }

    /**
     * {@inheritDoc}
     *
     * Permanently deletes both the Dudi record and its associated User.
     */
    public function forceDelete(Dudi $dudi): bool
    {
        return $this->transaction(function () use ($dudi): bool {
            $activePenempatanCount = $dudi->penempatan()->whereNull('deleted_at')->count();
            if ($activePenempatanCount > 0) {
                throw new \RuntimeException("DUDI \"{$dudi->nama_perusahaan}\" tidak dapat dihapus permanen karena masih memiliki {$activePenempatanCount} data Penempatan PKL aktif.");
            }

            // All remaining penempatan are soft-deleted, safe to cascade
            $trashedPenempatan = $dudi->penempatan()->onlyTrashed()->get();
            $penempatanService = app(\App\Services\Interfaces\PenempatanPKLServiceInterface::class);
            foreach ($trashedPenempatan as $penempatan) {
                $penempatanService->forceDelete($penempatan);
            }

            $result = $this->dudiRepository->forceDelete($dudi);

            // User cascade delete is handled by foreign key (cascadeOnDelete)
            $dudi->user()->withTrashed()->first()?->forceDelete();

            return $result;
        });
    }

    /**
     * {@inheritDoc}
     */
    public function syncToSipintu(Dudi $dudi): array
    {
        $dudi->loadMissing('user');
        $email = $dudi->email_perusahaan ?? $dudi->user?->email ?? $dudi->sipintu_email;

        $payload = [
            'sipintu_id' => $dudi->sipintu_id,
            'nama_perusahaan' => $dudi->nama_perusahaan,
            'penanggung_jawab' => $dudi->penanggung_jawab,
            'email' => $email,
            'no_telepon' => $dudi->no_telepon,
            'alamat' => $dudi->alamat,
            'kecamatan' => $dudi->kecamatan,
            'kabupaten' => $dudi->kabupaten,
            'provinsi' => $dudi->provinsi,
            'status_aktif' => (bool) $dudi->status_aktif,
        ];

        try {
            $remote = $this->siPintuRepository->upsertDudi($payload);
            $remoteSipintuId = $remote['sipintu_id'];

            // Guard against duplicate sipintu_id across different local DUDI rows
            $duplicateOwner = Dudi::withTrashed()
                ->where('sipintu_id', $remoteSipintuId)
                ->where('id', '!=', $dudi->id)
                ->first();

            if ($duplicateOwner !== null) {
                $msg = "Konflik: ID SiPintu {$remoteSipintuId} sudah tertaut pada DUDI lokal \"{$duplicateOwner->nama_perusahaan}\".";
                $dudi->update([
                    'sync_status' => Dudi::SYNC_FAILED,
                    'sync_error' => $msg,
                ]);

                return [
                    'success' => false,
                    'status' => Dudi::SYNC_FAILED,
                    'sipintu_id' => $dudi->sipintu_id,
                    'message' => $msg,
                ];
            }

            $now = now();
            $updateFields = [
                'sipintu_id' => $remoteSipintuId,
                'sync_status' => Dudi::SYNC_SYNCED,
                'last_synced_at' => $now,
                'sipintu_synced_at' => $now,
                'sync_error' => null,
            ];

            if (! empty($remote['sipintu_user_id']) && $dudi->sipintu_user_id === null) {
                $userIdTaken = Dudi::withTrashed()
                    ->where('sipintu_user_id', $remote['sipintu_user_id'])
                    ->where('id', '!=', $dudi->id)
                    ->exists();
                if (! $userIdTaken) {
                    $updateFields['sipintu_user_id'] = $remote['sipintu_user_id'];
                }
            }

            if (! empty($remote['email']) && $dudi->sipintu_email === null) {
                $updateFields['sipintu_email'] = $remote['email'];
            }

            $dudi->update($updateFields);

            return [
                'success' => true,
                'status' => Dudi::SYNC_SYNCED,
                'sipintu_id' => $remoteSipintuId,
                'message' => "DUDI \"{$dudi->nama_perusahaan}\" berhasil disinkronkan ke SiPintu (ID: {$remoteSipintuId}).",
            ];
        } catch (\Throwable $e) {
            $errMsg = $e->getMessage();
            $dudi->update([
                'sync_status' => Dudi::SYNC_FAILED,
                'sync_error' => $errMsg,
            ]);

            return [
                'success' => false,
                'status' => Dudi::SYNC_FAILED,
                'sipintu_id' => $dudi->sipintu_id,
                'message' => $errMsg,
            ];
        }
    }

    /**
     * {@inheritDoc}
     */
    public function syncPendingDudisToSipintu(): array
    {
        $candidates = Dudi::query()
            ->with('user')
            ->whereIn('sync_status', [Dudi::SYNC_PENDING, Dudi::SYNC_FAILED])
            ->orderBy('id')
            ->get();

        $total = $candidates->count();
        $synced = 0;
        $failed = 0;
        $errors = [];

        foreach ($candidates as $dudi) {
            $result = $this->syncToSipintu($dudi);
            if ($result['success']) {
                $synced++;
            } else {
                $failed++;
                $errors[] = [
                    'dudi_id' => $dudi->id,
                    'nama' => $dudi->nama_perusahaan,
                    'error' => $result['message'],
                ];
            }
        }

        return [
            'total' => $total,
            'synced' => $synced,
            'failed' => $failed,
            'errors' => $errors,
        ];
    }
}
