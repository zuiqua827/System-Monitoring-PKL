<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AktivitasStatus;
use App\Models\Aktivitas;
use App\Repositories\Interfaces\AktivitasRepositoryInterface;
use App\Services\Interfaces\AktivitasServiceInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Service layer for Aktivitas (Daily Activity) business logic.
 */
class AktivitasService extends Service implements AktivitasServiceInterface
{
    public function __construct(
        private readonly AktivitasRepositoryInterface $aktivitasRepository,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function getPaginated(array $filters = []): LengthAwarePaginator
    {
        return $this->aktivitasRepository->search(
            keyword: $filters['search'] ?? null,
            tanggal: $filters['tanggal'] ?? null,
            status: $filters['status'] ?? null,
            periodeId: isset($filters['periode_id']) ? (int) $filters['periode_id'] : null,
            guruId: isset($filters['guru_id']) ? (int) $filters['guru_id'] : null,
            siswaId: isset($filters['siswa_id']) ? (int) $filters['siswa_id'] : null,
            sortBy: $filters['sort_by'] ?? 'tanggal',
            sortDirection: $filters['sort_direction'] ?? 'desc',
            perPage: isset($filters['per_page']) ? (int) $filters['per_page'] : 15,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function findOrFail(int $id): Aktivitas
    {
        /** @var Aktivitas|null $aktivitas */
        $aktivitas = $this->aktivitasRepository->find($id);

        if ($aktivitas === null) {
            throw new ModelNotFoundException('Aktivitas tidak ditemukan.');
        }

        return $aktivitas;
    }

    /**
     * {@inheritDoc}
     */
    public function store(array $data): Aktivitas
    {
        $fotoPath = null;
        if (isset($data['foto_kegiatan']) && $data['foto_kegiatan'] instanceof \Illuminate\Http\UploadedFile) {
            $fotoPath = $data['foto_kegiatan']->store('aktivitas', 'public');
        }

        try {
            /** @var Aktivitas $aktivitas */
            $aktivitas = $this->transaction(function () use ($data, $fotoPath): Model {
                $timezone = (string) config('pkl.absensi.timezone', 'Asia/Jakarta');
                $tanggalAktivitas = \Illuminate\Support\Carbon::parse($data['tanggal'], $timezone);
                $terlambatDiisi = $tanggalAktivitas->lt(\Illuminate\Support\Carbon::today($timezone));

                $initialStatus = isset($data['status']) && in_array($data['status'], AktivitasStatus::values(), true)
                    ? $data['status']
                    : AktivitasStatus::DRAFT->value;

                $payload = [
                    'penempatan_pkl_id' => $data['penempatan_pkl_id'],
                    'tanggal' => $data['tanggal'],
                    'jam_mulai' => $data['jam_mulai'] ?? null,
                    'jam_selesai' => $data['jam_selesai'] ?? null,
                    'judul' => $data['judul'],
                    'deskripsi' => $data['deskripsi'] ?? '',
                    'hasil' => $data['hasil'] ?? null,
                    'kendala' => $data['kendala'] ?? null,
                    'solusi' => $data['solusi'] ?? null,
                    'foto_kegiatan' => $fotoPath,
                    'status' => $initialStatus,
                    'terlambat_diisi' => $terlambatDiisi,
                    'alasan_terlambat' => $terlambatDiisi ? ($data['alasan_terlambat'] ?? null) : null,
                ];

                if ($initialStatus === AktivitasStatus::DISETUJUI->value) {
                    $payload['validated_by'] = Auth::id();
                    $payload['validated_at'] = now();
                }

                return $this->aktivitasRepository->create($payload);
            });
        } catch (\Throwable $e) {
            if ($fotoPath !== null) {
                Storage::disk('public')->delete($fotoPath);
            }

            throw $e;
        }

        return $aktivitas;
    }

    /**
     * {@inheritDoc}
     */
    public function update(Aktivitas $aktivitas, array $data): Aktivitas
    {
        if (!$aktivitas->exists) {
            throw new ModelNotFoundException('Data aktivitas tidak valid atau tidak ditemukan.');
        }

        $oldFotoPath = $aktivitas->foto_kegiatan;
        $newFotoPath = null;

        if (isset($data['foto_kegiatan']) && $data['foto_kegiatan'] instanceof \Illuminate\Http\UploadedFile) {
            $newFotoPath = $data['foto_kegiatan']->store('aktivitas', 'public');
        }

        try {
            /** @var Aktivitas $updated */
            $updated = $this->transaction(function () use ($aktivitas, $data, $newFotoPath): Model {
                $updateData = [
                    'tanggal' => $data['tanggal'] ?? $aktivitas->tanggal,
                    'jam_mulai' => $data['jam_mulai'] ?? null,
                    'jam_selesai' => $data['jam_selesai'] ?? null,
                    'judul' => $data['judul'],
                    'deskripsi' => $data['deskripsi'] ?? '',
                    'hasil' => $data['hasil'] ?? null,
                    'kendala' => $data['kendala'] ?? null,
                    'solusi' => $data['solusi'] ?? null,
                    'alasan_terlambat' => $data['alasan_terlambat'] ?? $aktivitas->alasan_terlambat,
                ];

                if (isset($data['penempatan_pkl_id'])) {
                    $updateData['penempatan_pkl_id'] = (int) $data['penempatan_pkl_id'];
                }

                if (array_key_exists('catatan_reviewer', $data)) {
                    $updateData['catatan_reviewer'] = $data['catatan_reviewer'];
                }

                if (array_key_exists('catatan_guru', $data)) {
                    $updateData['catatan_guru'] = $data['catatan_guru'];
                }

                if (isset($data['status']) && in_array($data['status'], AktivitasStatus::values(), true) && $data['status'] !== $aktivitas->status) {
                    $updateData['status'] = $data['status'];
                    if ($data['status'] === AktivitasStatus::DISETUJUI->value) {
                        $updateData['validated_by'] = Auth::id();
                        $updateData['validated_at'] = now();
                    } elseif ($data['status'] === AktivitasStatus::DITOLAK->value) {
                        $catatanPenolakan = $data['catatan_guru'] ?? $data['catatan_reviewer'] ?? $aktivitas->rejected_reason;
                        $updateData['rejected_reason'] = $catatanPenolakan;
                        $updateData['validated_by'] = Auth::id();
                        $updateData['validated_at'] = now();
                    }
                }

                if ($newFotoPath !== null) {
                    $updateData['foto_kegiatan'] = $newFotoPath;
                }

                return $this->aktivitasRepository->update($aktivitas, $updateData);
            });
        } catch (\Throwable $e) {
            if ($newFotoPath !== null) {
                Storage::disk('public')->delete($newFotoPath);
            }

            throw $e;
        }

        // Delete old photo only after DB transaction commits successfully
        if ($newFotoPath !== null && $oldFotoPath) {
            Storage::disk('public')->delete($oldFotoPath);
        }

        return $updated;
    }

    /**
     * {@inheritDoc}
     */
    public function destroy(Aktivitas $aktivitas): bool
    {
        if (!$aktivitas->exists) {
            throw new ModelNotFoundException('Data aktivitas tidak ditemukan.');
        }

        return (bool) $this->transaction(function () use ($aktivitas): bool {
            $deleted = $this->aktivitasRepository->delete($aktivitas);
            if (!$deleted) {
                throw new \RuntimeException('Gagal menghapus data aktivitas.');
            }

            return true;
        });
    }

    /**
     * {@inheritDoc}
     */
    public function restore(Aktivitas $aktivitas): bool
    {
        if (!$aktivitas->exists) {
            throw new ModelNotFoundException('Data aktivitas tidak ditemukan.');
        }

        return (bool) $this->transaction(function () use ($aktivitas): bool {
            return $this->aktivitasRepository->restore($aktivitas);
        });
    }

    /**
     * {@inheritDoc}
     */
    public function forceDelete(Aktivitas $aktivitas): bool
    {
        if (!$aktivitas->exists) {
            throw new ModelNotFoundException('Data aktivitas tidak ditemukan.');
        }

        $fotoPath = $aktivitas->foto_kegiatan;

        $deleted = (bool) $this->transaction(function () use ($aktivitas): bool {
            $aktivitas->komentar()->withTrashed()->forceDelete();

            return $this->aktivitasRepository->forceDelete($aktivitas);
        });

        if ($deleted && $fotoPath) {
            Storage::disk('public')->delete($fotoPath);
        }

        return $deleted;
    }

    /**
     * {@inheritDoc}
     */
    public function getSiswaAktivitasPaginated(int $siswaId, array $filters = []): LengthAwarePaginator
    {
        return $this->aktivitasRepository->getBySiswaPaginated(
            siswaId: $siswaId,
            tanggal: $filters['tanggal'] ?? null,
            status: $filters['status'] ?? null,
            sortBy: $filters['sort_by'] ?? 'tanggal',
            sortDirection: $filters['sort_direction'] ?? 'desc',
            perPage: isset($filters['per_page']) ? (int) $filters['per_page'] : 15,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function getGuruAktivitasPaginated(int $guruId, array $filters = []): LengthAwarePaginator
    {
        return $this->aktivitasRepository->getByGuruPaginated(
            guruId: $guruId,
            keyword: $filters['search'] ?? null,
            tanggal: $filters['tanggal'] ?? null,
            status: $filters['status'] ?? null,
            periodeId: isset($filters['periode_id']) ? (int) $filters['periode_id'] : null,
            sortBy: $filters['sort_by'] ?? 'tanggal',
            sortDirection: $filters['sort_direction'] ?? 'desc',
            perPage: isset($filters['per_page']) ? (int) $filters['per_page'] : 15,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function getDudiAktivitasPaginated(int $dudiId, array $filters = []): LengthAwarePaginator
    {
        return $this->aktivitasRepository->getByDudiPaginated(
            dudiId: $dudiId,
            keyword: $filters['search'] ?? null,
            tanggal: $filters['tanggal'] ?? null,
            status: $filters['status'] ?? null,
            periodeId: isset($filters['periode_id']) ? (int) $filters['periode_id'] : null,
            sortBy: $filters['sort_by'] ?? 'tanggal',
            sortDirection: $filters['sort_direction'] ?? 'desc',
            perPage: isset($filters['per_page']) ? (int) $filters['per_page'] : 15,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function submit(Aktivitas $aktivitas): Aktivitas
    {
        /** @var Aktivitas $updated */
        $updated = $this->transaction(function () use ($aktivitas): Model {
            if (!in_array($aktivitas->status, [AktivitasStatus::DRAFT->value, AktivitasStatus::DITOLAK->value], true)) {
                throw new \RuntimeException('Aktivitas sudah dikirim dan tidak dapat dikirim ulang.');
            }

            return $this->aktivitasRepository->update($aktivitas, [
                'status' => AktivitasStatus::MENUNGGU_VALIDASI->value,
                'dikirim_pada' => now(),
            ]);
        });

        $updated->loadMissing(['penempatanPKL.siswa', 'penempatanPKL.dudi']);
        app(PklNotificationService::class)->notifyDudiMentors(
            $updated->penempatanPKL?->dudi,
            'Aktivitas Menunggu Validasi',
            'Siswa ' . ($updated->penempatanPKL?->siswa?->nama ?? '-') . ' mengirim kegiatan "' . $updated->judul . '" untuk divalidasi.',
            'info',
            ['jenis' => 'aktivitas_menunggu_validasi', 'aktivitas_id' => $updated->id],
        );

        return $updated;
    }

    /**
     * {@inheritDoc}
     */
    public function validateAktivitas(Aktivitas $aktivitas, array $data): Aktivitas
    {
        /** @var Aktivitas $updated */
        $updated = $this->transaction(function () use ($aktivitas, $data): Model {
            if ($aktivitas->status !== AktivitasStatus::MENUNGGU_VALIDASI->value) {
                throw new \RuntimeException('Status aktivitas harus "Menunggu Validasi" untuk divalidasi.');
            }

            $status = $data['status'];
            if (!in_array($status, [AktivitasStatus::DISETUJUI->value, AktivitasStatus::DITOLAK->value], true)) {
                throw new \RuntimeException('Status validasi harus "Disetujui" atau "Ditolak".');
            }

            $user = Auth::user();
            $catatan = $data['catatan_reviewer'] ?? $data['catatan_guru'] ?? null;
            $isDudi = $user !== null && $user->hasRole('DUDI');

            $riwayat = is_array($aktivitas->riwayat_penolakan) ? $aktivitas->riwayat_penolakan : [];
            if ($status === AktivitasStatus::DITOLAK->value) {
                $riwayat[] = [
                    'tanggal' => now()->toIso8601String(),
                    'oleh' => $user?->name ?? ($isDudi ? 'DUDI' : 'Guru'),
                    'role' => $isDudi ? 'DUDI' : 'Guru',
                    'catatan' => $catatan,
                ];
            }

            $payload = [
                'status' => $status,
                'rejected_reason' => $status === AktivitasStatus::DITOLAK->value ? $catatan : $aktivitas->rejected_reason,
                'riwayat_penolakan' => $riwayat !== [] ? $riwayat : null,
            ];

            if ($isDudi) {
                $payload['catatan_reviewer'] = $catatan;
                $payload['approved_by'] = $user->id;
                $payload['approved_at'] = now();
            } else {
                $payload['catatan_guru'] = $catatan;
                $payload['validated_by'] = Auth::id();
                $payload['validated_at'] = now();
            }

            return $this->aktivitasRepository->update($aktivitas, $payload);
        });

        if ($updated->status === AktivitasStatus::DITOLAK->value) {
            $updated->loadMissing(['penempatanPKL.siswa.user']);
            app(PklNotificationService::class)->notifyUser(
                $updated->penempatanPKL?->siswa?->user,
                'Aktivitas Ditolak',
                'Aktivitas "' . $updated->judul . '" ditolak. Alasan: ' . ($updated->rejected_reason ?? '-'),
                'danger',
                ['jenis' => 'aktivitas_ditolak', 'aktivitas_id' => $updated->id],
            );
        }

        return $updated;
    }

    /**
     * {@inheritDoc}
     */
    public function updateStatusByAdmin(Aktivitas $aktivitas, array $data): Aktivitas
    {
        if (!$aktivitas->exists) {
            throw new ModelNotFoundException('Data aktivitas tidak ditemukan.');
        }

        if ($aktivitas->trashed()) {
            throw new \RuntimeException('Aktivitas yang sudah dihapus tidak dapat diubah statusnya. Pulihkan terlebih dahulu.');
        }

        /** @var Aktivitas $updated */
        $updated = $this->transaction(function () use ($aktivitas, $data): Model {
            $status = (string) ($data['status'] ?? '');
            if (!in_array($status, AktivitasStatus::values(), true)) {
                throw new \RuntimeException('Status aktivitas tidak valid.');
            }

            $user = Auth::user();
            $catatan = $data['catatan'] ?? $data['catatan_guru'] ?? $data['catatan_reviewer'] ?? null;
            $riwayat = is_array($aktivitas->riwayat_penolakan) ? $aktivitas->riwayat_penolakan : [];

            $payload = [
                'status' => $status,
            ];

            if ($catatan !== null && $catatan !== '') {
                $payload['catatan_guru'] = $catatan;
            }

            if ($status === AktivitasStatus::DISETUJUI->value) {
                $payload['validated_by'] = $user?->id;
                $payload['validated_at'] = now();
            } elseif ($status === AktivitasStatus::DITOLAK->value) {
                $payload['validated_by'] = $user?->id;
                $payload['validated_at'] = now();
                $payload['rejected_reason'] = $catatan ?: ($aktivitas->rejected_reason ?? 'Ditolak oleh Super Admin.');
                $riwayat[] = [
                    'tanggal' => now()->toIso8601String(),
                    'oleh' => $user?->name ?? 'Super Admin',
                    'role' => 'Super Admin',
                    'catatan' => $payload['rejected_reason'],
                ];
                $payload['riwayat_penolakan'] = $riwayat;
            } elseif ($status === AktivitasStatus::MENUNGGU_VALIDASI->value && $aktivitas->dikirim_pada === null) {
                $payload['dikirim_pada'] = now();
            }

            return $this->aktivitasRepository->update($aktivitas, $payload);
        });

        if ($updated->status === AktivitasStatus::DITOLAK->value) {
            $updated->loadMissing([
                'penempatanPKL' => fn ($q) => $q->withTrashed(),
                'penempatanPKL.siswa' => fn ($q) => $q->withTrashed(),
                'penempatanPKL.siswa.user' => fn ($q) => $q->withTrashed(),
            ]);
            $targetUser = $updated->penempatanPKL?->siswa?->user;
            if ($targetUser !== null && !$targetUser->trashed()) {
                app(PklNotificationService::class)->notifyUser(
                    $targetUser,
                    'Aktivitas Ditolak',
                    'Aktivitas "' . $updated->judul . '" ditolak oleh Admin. Alasan: ' . ($updated->rejected_reason ?? '-'),
                    'danger',
                    ['jenis' => 'aktivitas_ditolak', 'aktivitas_id' => $updated->id],
                );
            }
        }

        return $updated;
    }

    /**
     * {@inheritDoc}
     */
    public function bulkValidateByDudi(
        int $dudiId,
        array $aktivitasIds,
        string $status,
        ?string $catatan,
        int $validatorUserId,
    ): int {
        if (!in_array($status, [AktivitasStatus::DISETUJUI->value, AktivitasStatus::DITOLAK->value], true)) {
            throw new \RuntimeException('Status validasi harus "Disetujui" atau "Ditolak".');
        }

        $ids = array_values(array_unique(array_map('intval', $aktivitasIds)));
        if ($ids === []) {
            return 0;
        }

        $rejectedItems = collect();

        $updatedCount = (int) $this->transaction(function () use ($dudiId, $ids, $status, $catatan, $validatorUserId, &$rejectedItems): int {
            if ($status === AktivitasStatus::DISETUJUI->value) {
                return Aktivitas::query()
                    ->whereIn('id', $ids)
                    ->where('status', AktivitasStatus::MENUNGGU_VALIDASI->value)
                    ->whereHas('penempatanPKL', function ($q) use ($dudiId): void {
                        $q->where('dudi_id', $dudiId)
                            ->where('status', '!=', 'dibatalkan');
                    })
                    ->update([
                        'status' => $status,
                        'catatan_reviewer' => $catatan,
                        'rejected_reason' => null,
                        'approved_by' => $validatorUserId,
                        'approved_at' => now(),
                    ]);
            }

            $validator = \App\Models\User::find($validatorUserId);
            $validatorName = $validator?->name ?? 'DUDI';
            $items = Aktivitas::query()
                ->with(['penempatanPKL.siswa.user'])
                ->whereIn('id', $ids)
                ->where('status', AktivitasStatus::MENUNGGU_VALIDASI->value)
                ->whereHas('penempatanPKL', function ($q) use ($dudiId): void {
                    $q->where('dudi_id', $dudiId)
                        ->where('status', '!=', 'dibatalkan');
                })
                ->get();

            foreach ($items as $item) {
                $riwayat = is_array($item->riwayat_penolakan) ? $item->riwayat_penolakan : [];
                $riwayat[] = [
                    'tanggal' => now()->toIso8601String(),
                    'oleh' => $validatorName,
                    'role' => 'DUDI',
                    'catatan' => $catatan,
                ];

                $item->update([
                    'status' => $status,
                    'catatan_reviewer' => $catatan,
                    'rejected_reason' => $catatan,
                    'riwayat_penolakan' => $riwayat,
                    'approved_by' => $validatorUserId,
                    'approved_at' => now(),
                ]);
            }

            $rejectedItems = $items;

            return $items->count();
        });

        if ($status === AktivitasStatus::DITOLAK->value && $rejectedItems->isNotEmpty()) {
            $notificationService = app(PklNotificationService::class);
            foreach ($rejectedItems as $rejected) {
                $notificationService->notifyUser(
                    $rejected->penempatanPKL?->siswa?->user,
                    'Aktivitas Ditolak',
                    'Aktivitas "' . $rejected->judul . '" ditolak. Alasan: ' . ($rejected->rejected_reason ?? '-'),
                    'danger',
                    ['jenis' => 'aktivitas_ditolak', 'aktivitas_id' => $rejected->id],
                );
            }
        }

        return $updatedCount;
    }

    /**
     * {@inheritDoc}
     */
    public function getDudiWeeklyRecap(
        int $dudiId,
        string $weekStart,
        string $weekEnd,
        ?int $siswaId = null,
        ?string $status = null,
    ): array {
        $activities = $this->aktivitasRepository->getDudiWeeklyActivities(
            dudiId: $dudiId,
            weekStart: $weekStart,
            weekEnd: $weekEnd,
            siswaId: $siswaId,
            status: $status,
        );

        $grouped = [];
        $menungguCount = 0;
        $disetujuiCount = 0;
        $ditolakCount = 0;

        foreach ($activities as $item) {
            if ($item->status === AktivitasStatus::MENUNGGU_VALIDASI->value) {
                $menungguCount++;
            } elseif ($item->status === AktivitasStatus::DISETUJUI->value) {
                $disetujuiCount++;
            } elseif ($item->status === AktivitasStatus::DITOLAK->value) {
                $ditolakCount++;
            }

            $penempatan = $item->penempatanPKL;
            $siswa = $penempatan?->siswa;
            $key = $siswa ? (string) $siswa->id : 'unknown_' . ($penempatan?->id ?? 0);

            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'siswa' => $siswa,
                    'penempatan' => $penempatan,
                    'items' => collect(),
                    'counts' => [
                        'total' => 0,
                        'menunggu_validasi' => 0,
                        'disetujui' => 0,
                        'ditolak' => 0,
                    ],
                ];
            }

            $grouped[$key]['items']->push($item);
            $grouped[$key]['counts']['total']++;
            if (isset($grouped[$key]['counts'][$item->status])) {
                $grouped[$key]['counts'][$item->status]++;
            }
        }

        return [
            'activities' => $activities,
            'grouped_by_student' => array_values($grouped),
            'summary' => [
                'total' => $activities->count(),
                'menunggu_validasi' => $menungguCount,
                'disetujui' => $disetujuiCount,
                'ditolak' => $ditolakCount,
                'total_siswa' => count($grouped),
            ],
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function bulkValidateWeekByDudi(
        int $dudiId,
        string $weekStart,
        string $weekEnd,
        string $status,
        ?string $catatan,
        int $validatorUserId,
        ?int $siswaId = null,
    ): int {
        $ids = Aktivitas::query()
            ->where('status', AktivitasStatus::MENUNGGU_VALIDASI->value)
            ->whereDate('tanggal', '>=', $weekStart)
            ->whereDate('tanggal', '<=', $weekEnd)
            ->whereHas('penempatanPKL', function ($q) use ($dudiId, $siswaId): void {
                $q->where('dudi_id', $dudiId)
                    ->where('status', '!=', 'dibatalkan');

                if ($siswaId !== null) {
                    $q->where('siswa_id', $siswaId);
                }
            })
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        if ($ids === []) {
            return 0;
        }

        return $this->bulkValidateByDudi($dudiId, $ids, $status, $catatan, $validatorUserId);
    }

    /**
     * {@inheritDoc}
     */
    public function hasCheckedInToday(int $penempatanPklId): bool
    {
        $timezone = (string) config('pkl.absensi.timezone', 'Asia/Jakarta');

        return $this->hasCheckedInOnDate($penempatanPklId, now($timezone)->toDateString());
    }

    public function hasCheckedInOnDate(int $penempatanPklId, string $date): bool
    {
        /** @var \App\Models\Absensi|null $absensi */
        $absensi = \App\Models\Absensi::query()
            ->where('penempatan_pkl_id', $penempatanPklId)
            ->whereDate('tanggal', $date)
            ->whereNotNull('jam_masuk')
            ->first();

        return $absensi !== null;
    }
}

