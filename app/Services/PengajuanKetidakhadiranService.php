<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\StatusValidasi;
use App\Models\Absensi;
use App\Models\PengajuanKetidakhadiran;
use App\Repositories\Interfaces\AbsensiRepositoryInterface;
use App\Repositories\Interfaces\PengajuanKetidakhadiranRepositoryInterface;
use App\Services\Interfaces\PengajuanKetidakhadiranServiceInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class PengajuanKetidakhadiranService extends Service implements PengajuanKetidakhadiranServiceInterface
{
    public function __construct(
        private readonly PengajuanKetidakhadiranRepositoryInterface $pengajuanRepository,
        private readonly AbsensiRepositoryInterface $absensiRepository
    ) {}

    /**
     * {@inheritDoc}
     */
    public function getPaginated(array $filters = []): LengthAwarePaginator
    {
        return $this->pengajuanRepository->getPaginated();
    }

    /**
     * {@inheritDoc}
     */
    public function findOrFail(int $id): PengajuanKetidakhadiran
    {
        /** @var PengajuanKetidakhadiran|null $pengajuan */
        $pengajuan = $this->pengajuanRepository->find($id);

        if ($pengajuan === null) {
            throw new ModelNotFoundException('Pengajuan tidak ditemukan.');
        }

        return $pengajuan;
    }

    /**
     * {@inheritDoc}
     */
    public function getSiswaPengajuanPaginated(int $siswaId, array $filters = []): LengthAwarePaginator
    {
        return $this->pengajuanRepository->getBySiswaPaginated(
            siswaId: $siswaId,
            status: $filters['status'] ?? null,
            sortBy: $filters['sort_by'] ?? 'tanggal',
            sortDirection: $filters['sort_direction'] ?? 'desc',
            perPage: (int) ($filters['per_page'] ?? 15),
        );
    }

    /**
     * {@inheritDoc}
     */
    public function getDudiPengajuanPaginated(int $dudiId, array $filters = []): LengthAwarePaginator
    {
        return $this->pengajuanRepository->getByDudiPaginated(
            dudiId: $dudiId,
            status: $filters['status'] ?? null,
            search: $filters['search'] ?? null,
            sortBy: $filters['sort_by'] ?? 'tanggal',
            sortDirection: $filters['sort_direction'] ?? 'desc',
            perPage: (int) ($filters['per_page'] ?? 15),
        );
    }

    /**
     * {@inheritDoc}
     */
    public function store(array $data): PengajuanKetidakhadiran
    {
        return $this->storePengajuan($data);
    }

    /**
     * {@inheritDoc}
     */
    public function storePengajuan(array $data): PengajuanKetidakhadiran
    {
        $timezone = (string) config('pkl.absensi.timezone', 'Asia/Jakarta');
        $penempatanId = (int) $data['penempatan_pkl_id'];
        $tanggalStr = Carbon::parse((string) $data['tanggal'], $timezone)->toDateString();

        $alreadyCheckedIn = Absensi::query()
            ->where('penempatan_pkl_id', $penempatanId)
            ->whereDate('tanggal', $tanggalStr)
            ->whereNotNull('jam_masuk')
            ->where('status_validasi', '!=', StatusValidasi::DITOLAK->value)
            ->exists();

        if ($alreadyCheckedIn) {
            throw new RuntimeException('Anda sudah melakukan Check In pada tanggal tersebut, sehingga tidak dapat mengajukan ketidakhadiran.');
        }

        $alreadyLeaveInAbsensi = Absensi::query()
            ->where('penempatan_pkl_id', $penempatanId)
            ->whereDate('tanggal', $tanggalStr)
            ->whereIn('status', ['izin', 'sakit'])
            ->where('status_validasi', '!=', StatusValidasi::DITOLAK->value)
            ->exists();

        if ($alreadyLeaveInAbsensi) {
            throw new RuntimeException('Anda sudah tercatat Izin/Sakit pada tanggal tersebut.');
        }

        $oldLampiranToDelete = null;

        /** @var PengajuanKetidakhadiran $pengajuan */
        $pengajuan = $this->transaction(function () use ($data, $penempatanId, $tanggalStr, &$oldLampiranToDelete): Model {
            /** @var PengajuanKetidakhadiran|null $existing */
            $existing = PengajuanKetidakhadiran::withTrashed()
                ->where('penempatan_pkl_id', $penempatanId)
                ->whereDate('tanggal', $tanggalStr)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if (!$existing->trashed() && in_array($existing->status, ['menunggu', 'disetujui'], true)) {
                    $label = $existing->status === 'disetujui'
                        ? 'sudah disetujui'
                        : 'sedang menunggu persetujuan DUDI';
                    throw new RuntimeException("Anda sudah memiliki pengajuan yang {$label} untuk tanggal tersebut.");
                }

                if ($existing->trashed()) {
                    $existing->restore();
                }

                $newLampiran = $data['lampiran'] ?? null;
                if ($newLampiran !== null && $existing->lampiran && $existing->lampiran !== $newLampiran) {
                    $oldLampiranToDelete = $existing->lampiran;
                }

                return $this->pengajuanRepository->update($existing, [
                    'jenis' => $data['jenis'],
                    'alasan' => trim((string) $data['alasan']),
                    'lampiran' => $newLampiran ?? $existing->lampiran,
                    'status' => 'menunggu',
                    'validated_by' => null,
                    'validated_at' => null,
                    'catatan_validasi' => null,
                ]);
            }

            return $this->pengajuanRepository->create([
                'penempatan_pkl_id' => $penempatanId,
                'tanggal' => $tanggalStr,
                'jenis' => $data['jenis'],
                'alasan' => trim((string) $data['alasan']),
                'lampiran' => $data['lampiran'] ?? null,
                'status' => 'menunggu',
            ]);
        });

        if ($oldLampiranToDelete !== null) {
            Storage::disk('public')->delete($oldLampiranToDelete);
        }

        try {
            $pengajuan->loadMissing(['penempatanPKL.siswa', 'penempatanPKL.dudi']);
            app(PklNotificationService::class)->notifyDudiMentors(
                $pengajuan->penempatanPKL?->dudi,
                'Pengajuan Ketidakhadiran Baru',
                'Siswa ' . ($pengajuan->penempatanPKL?->siswa?->nama ?? '-') . ' mengajukan ' . ucfirst((string) $pengajuan->jenis) . ' untuk tanggal ' . $pengajuan->tanggal->format('d/m/Y') . '.',
                'info',
                ['jenis' => 'ketidakhadiran_baru', 'pengajuan_id' => $pengajuan->id],
            );
        } catch (\Throwable $e) {
            Log::warning('Notifikasi pengajuan ketidakhadiran gagal dikirim: ' . $e->getMessage());
        }

        return $pengajuan;
    }

    /**
     * {@inheritDoc}
     */
    public function process(PengajuanKetidakhadiran $pengajuan, string $status, ?string $catatan, int $validatorId): PengajuanKetidakhadiran
    {
        $timezone = (string) config('pkl.absensi.timezone', 'Asia/Jakarta');

        /** @var PengajuanKetidakhadiran $updated */
        $updated = $this->transaction(function () use ($pengajuan, $status, $catatan, $validatorId, $timezone): Model {
            /** @var PengajuanKetidakhadiran|null $locked */
            $locked = PengajuanKetidakhadiran::query()
                ->whereKey($pengajuan->id)
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                throw new ModelNotFoundException('Pengajuan tidak ditemukan.');
            }

            if ($locked->status !== 'menunggu') {
                throw new RuntimeException('Pengajuan ini sudah diproses.');
            }

            $processed = $this->pengajuanRepository->update($locked, [
                'status' => $status,
                'catatan_validasi' => $catatan,
                'validated_by' => $validatorId,
                'validated_at' => Carbon::now($timezone),
            ]);

            // Jika disetujui, sinkronkan record ke tabel absensi dengan status_validasi DISETUJUI
            if ($status === 'disetujui') {
                $tanggalStr = $processed->tanggal->format('Y-m-d');

                /** @var Absensi|null $existingAbsensi */
                $existingAbsensi = Absensi::withTrashed()
                    ->where('penempatan_pkl_id', (int) $processed->penempatan_pkl_id)
                    ->whereDate('tanggal', $tanggalStr)
                    ->lockForUpdate()
                    ->first();

                $payload = [
                    'status' => $processed->jenis,
                    'jam_masuk' => null,
                    'jam_keluar' => null,
                    'lupa_checkout' => false,
                    'status_validasi' => StatusValidasi::DISETUJUI->value,
                    'validated_by' => $validatorId,
                    'validated_at' => Carbon::now($timezone),
                    'catatan_validasi' => $catatan,
                    'keterangan' => 'Disetujui dari pengajuan ' . $processed->jenis . ': ' . $processed->alasan,
                ];

                if ($existingAbsensi !== null) {
                    if ($existingAbsensi->trashed()) {
                        $existingAbsensi->restore();
                    } elseif ($existingAbsensi->jam_masuk !== null && $existingAbsensi->status_validasi !== StatusValidasi::DITOLAK->value) {
                        throw new RuntimeException('Siswa sudah memiliki presensi masuk (Check In) pada tanggal tersebut sehingga pengajuan tidak dapat disetujui.');
                    }

                    $this->absensiRepository->update($existingAbsensi, $payload);
                } else {
                    $this->absensiRepository->create(array_merge($payload, [
                        'penempatan_pkl_id' => $processed->penempatan_pkl_id,
                        'tanggal' => $tanggalStr,
                    ]));
                }
            }

            return $processed;
        });

        try {
            $updated->loadMissing(['penempatanPKL.siswa.user']);
            $siswaUser = $updated->penempatanPKL?->siswa?->user;
            $statusLabel = $status === 'disetujui' ? 'Disetujui' : 'Ditolak';
            $pesan = 'Pengajuan ' . ucfirst((string) $updated->jenis) . ' Anda untuk tanggal ' . $updated->tanggal->format('d/m/Y') . " telah {$statusLabel} oleh pembimbing DUDI."
                . ($catatan ? " Catatan: {$catatan}" : '');

            app(PklNotificationService::class)->notifyUser(
                $siswaUser,
                "Pengajuan Ketidakhadiran {$statusLabel}",
                $pesan,
                $status === 'disetujui' ? 'success' : 'warning',
                ['jenis' => 'ketidakhadiran_diproses', 'pengajuan_id' => $updated->id, 'status' => $status],
            );
        } catch (\Throwable $e) {
            Log::warning('Notifikasi hasil ketidakhadiran gagal dikirim: ' . $e->getMessage());
        }

        return $updated;
    }

    /**
     * {@inheritDoc}
     */
    public function cancelBySiswa(PengajuanKetidakhadiran $pengajuan): bool
    {
        if ($pengajuan->status !== 'menunggu') {
            throw new RuntimeException('Hanya pengajuan yang masih Menunggu persetujuan yang dapat dibatalkan.');
        }

        $lampiranPath = $pengajuan->lampiran;

        $deleted = $this->transaction(function () use ($pengajuan): bool {
            /** @var PengajuanKetidakhadiran|null $locked */
            $locked = PengajuanKetidakhadiran::query()
                ->whereKey($pengajuan->id)
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                return false;
            }

            if ($locked->status !== 'menunggu') {
                throw new RuntimeException('Hanya pengajuan yang masih Menunggu persetujuan yang dapat dibatalkan.');
            }

            return $this->pengajuanRepository->forceDelete($locked);
        });

        if ($deleted && $lampiranPath) {
            Storage::disk('local')->delete($lampiranPath);
            Storage::disk('public')->delete($lampiranPath);
        }

        return $deleted;
    }

    /**
     * {@inheritDoc}
     */
    public function update(Model $model, array $data): Model
    {
        return $this->pengajuanRepository->update($model, $data);
    }

    /**
     * {@inheritDoc}
     */
    public function destroy(Model $model): bool
    {
        if ($model->lampiran) {
            Storage::disk('local')->delete($model->lampiran);
            Storage::disk('public')->delete($model->lampiran);
        }
        return $this->pengajuanRepository->delete($model);
    }

    /**
     * {@inheritDoc}
     */
    public function restore(Model $model): bool
    {
        return $this->pengajuanRepository->restore($model);
    }

    /**
     * {@inheritDoc}
     */
    public function forceDelete(Model $model): bool
    {
        if ($model->lampiran) {
            Storage::disk('local')->delete($model->lampiran);
            Storage::disk('public')->delete($model->lampiran);
        }
        return $this->pengajuanRepository->forceDelete($model);
    }
}
