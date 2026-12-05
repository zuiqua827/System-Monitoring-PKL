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

                return $this->aktivitasRepository->create([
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
                    'status' => AktivitasStatus::DRAFT->value,
                    'terlambat_diisi' => $terlambatDiisi,
                    'alasan_terlambat' => $terlambatDiisi ? ($data['alasan_terlambat'] ?? null) : null,
                ]);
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
        return $this->aktivitasRepository->delete($aktivitas);
    }

    /**
     * {@inheritDoc}
     */
    public function restore(Aktivitas $aktivitas): bool
    {
        return $this->aktivitasRepository->restore($aktivitas);
    }

    /**
     * {@inheritDoc}
     */
    public function forceDelete(Aktivitas $aktivitas): bool
    {
        // Delete associated photo
        if ($aktivitas->foto_kegiatan) {
            Storage::disk('public')->delete($aktivitas->foto_kegiatan);
        }

        return $this->aktivitasRepository->forceDelete($aktivitas);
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

        return (int) $this->transaction(function () use ($dudiId, $ids, $status, $catatan, $validatorUserId): int {
            return Aktivitas::query()
                ->whereIn('id', $ids)
                ->where('status', AktivitasStatus::MENUNGGU_VALIDASI->value)
                ->whereHas('penempatanPKL', function ($q) use ($dudiId): void {
                    $q->where('dudi_id', $dudiId);
                })
                ->update([
                    'status' => $status,
                    'catatan_reviewer' => $catatan,
                    'rejected_reason' => $status === AktivitasStatus::DITOLAK->value ? $catatan : null,
                    'approved_by' => $validatorUserId,
                    'approved_at' => now(),
                ]);
        });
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

