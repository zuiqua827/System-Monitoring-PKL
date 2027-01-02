<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AbsensiStatus;
use App\Enums\StatusValidasi;
use App\Enums\ValidasiStatus;
use App\Models\Absensi;
use App\Models\AuditLog;
use App\Models\PenempatanPKL;
use App\Repositories\Interfaces\AbsensiRepositoryInterface;
use App\Services\Interfaces\AbsensiServiceInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;

/**
 * Service layer for Absensi business logic.
 *
 * Handles:
 * - CRUD operations
 * - Check In with GPS validation and radius check
 * - Check Out with GPS update
 * - Base64 photo handling
 * - Haversine distance calculation
 */
class AbsensiService extends Service implements AbsensiServiceInterface
{
    /**
     * Maximum allowed radius in meters (100m as per requirement).
     */
    private const MAX_RADIUS_METERS = 100;

    /**
     * Stored in the existing keterangan field because the attendance status
     * column cannot be changed without a database migration.
     */
    private const SANGAT_TERLAMBAT = 'Sangat Terlambat';


    public function __construct(
        private readonly AbsensiRepositoryInterface $absensiRepository,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function getPaginated(array $filters = []): LengthAwarePaginator
    {
        return $this->absensiRepository->search(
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
    public function findOrFail(int $id): Absensi
    {
        /** @var Absensi|null $absensi */
        $absensi = $this->absensiRepository->find($id);

        if ($absensi === null) {
            throw new ModelNotFoundException('Absensi tidak ditemukan.');
        }

        return $absensi;
    }

    /**
     * {@inheritDoc}
     */
    public function store(array $data): Absensi
    {
        /** @var Absensi $absensi */
        $absensi = $this->transaction(function () use ($data): Model {
            if (!isset($data['tanggal'])) {
                $data['tanggal'] = Carbon::today($this->resolveTimezone())->toDateString();
            }

// Handle base64 photo if present
            $fotoPath = null;
            if (!empty($data['foto_base64'])) {
                $fotoPath = $this->saveBase64Photo($data['foto_base64'], 'absensi/foto_masuk');
            }

            return $this->absensiRepository->create([
                'penempatan_pkl_id' => $data['penempatan_pkl_id'],
                'tanggal' => $data['tanggal'],
                'jam_masuk' => $data['jam_masuk'] ?? null,
                'jam_keluar' => $data['jam_keluar'] ?? $data['jam_pulang'] ?? null,
                'status' => $data['status'] ?? AbsensiStatus::HADIR->value,
                'lokasi_masuk' => $data['lokasi_masuk'] ?? null,
                'lokasi_pulang' => $data['lokasi_pulang'] ?? null,
                'foto_masuk' => $fotoPath ?? ($data['foto_masuk'] ?? null),
                'foto_pulang' => $data['foto_pulang'] ?? null,
                'keterangan' => $data['keterangan'] ?? null,
                'latitude_masuk' => $data['latitude_masuk'] ?? null,
                'longitude_masuk' => $data['longitude_masuk'] ?? null,
                'latitude_keluar' => $data['latitude_keluar'] ?? null,
                'longitude_keluar' => $data['longitude_keluar'] ?? null,
                'accuracy' => $data['accuracy'] ?? null,
                'device' => $data['device'] ?? request()->userAgent(),
            ]);
        });

        return $absensi;
    }

    /**
     * {@inheritDoc}
     */
    public function update(Absensi $absensi, array $data): Absensi
    {
        /** @var Absensi $updated */
        $updated = $this->transaction(function () use ($absensi, $data): Model {
            $oldValues = $absensi->only(['status', 'status_validasi', 'jam_masuk', 'jam_keluar', 'keterangan']);

            $updateData = [
                'penempatan_pkl_id' => $data['penempatan_pkl_id'] ?? $absensi->penempatan_pkl_id,
                'tanggal' => $data['tanggal'] ?? $absensi->tanggal,
'jam_masuk' => $data['jam_masuk'] ?? $absensi->jam_masuk,
                'jam_keluar' => $data['jam_keluar'] ?? $data['jam_pulang'] ?? $absensi->jam_keluar,
                'status' => $data['status'] ?? $absensi->status,
                'lokasi_masuk' => $data['lokasi_masuk'] ?? $absensi->lokasi_masuk,
                'lokasi_pulang' => $data['lokasi_pulang'] ?? $absensi->lokasi_pulang,
                'keterangan' => $data['keterangan'] ?? $absensi->keterangan,
                'latitude_masuk' => $data['latitude_masuk'] ?? $absensi->latitude_masuk,
                'longitude_masuk' => $data['longitude_masuk'] ?? $absensi->longitude_masuk,
                'latitude_keluar' => $data['latitude_keluar'] ?? $absensi->latitude_keluar,
                'longitude_keluar' => $data['longitude_keluar'] ?? $absensi->longitude_keluar,
                'accuracy' => $data['accuracy'] ?? $absensi->accuracy,
                'device' => $data['device'] ?? $absensi->device,
            ];

            // Handle foto replacement
            if (!empty($data['foto_base64'])) {
                // Delete old photo
                $this->deletePhoto($absensi->foto_masuk);
                $updateData['foto_masuk'] = $this->saveBase64Photo($data['foto_base64'], 'absensi/foto_masuk');
            } elseif (isset($data['foto_masuk'])) {
                $updateData['foto_masuk'] = $data['foto_masuk'];
            }

            if (isset($data['foto_pulang'])) {
                $updateData['foto_pulang'] = $data['foto_pulang'];
            }

            /** @var Absensi $saved */
            $saved = $this->absensiRepository->update($absensi, $updateData);

            $this->recordAuditLog(
                'absensi.update',
                $saved,
                $oldValues,
                $saved->only(['status', 'status_validasi', 'jam_masuk', 'jam_keluar', 'keterangan']),
            );

            return $saved;
        });

        return $updated;
    }

    /**
     * {@inheritDoc}
     */
    public function destroy(Absensi $absensi): bool
    {
        return $this->absensiRepository->delete($absensi);
    }

    /**
     * {@inheritDoc}
     */
    public function restore(Absensi $absensi): bool
    {
        return $this->absensiRepository->restore($absensi);
    }

    /**
     * {@inheritDoc}
     */
    public function forceDelete(Absensi $absensi): bool
    {
        $this->deletePhoto($absensi->foto_masuk);
        $this->deletePhoto($absensi->foto_pulang);

        return $this->absensiRepository->forceDelete($absensi);
    }

    /**
     * {@inheritDoc}
     *
     * Business logic:
     * - Server-authoritative timestamp (Asia/Jakarta)
     * - Check only one check-in per day with DB transaction + lockForUpdate
     * - Validate GPS radius & record anomaly flags
     * - Store compressed photo on private disk (+ EXIF check for gallery uploads)
     */
    public function checkIn(int $penempatanPklId, array $data): Absensi
    {
        $timezone = (string) config('pkl.absensi.timezone', 'Asia/Jakarta');
        $waktuPresensi = Carbon::now($timezone);

        // Quick pre-check before processing GPS/photo
        $existingToday = $this->absensiRepository->findByPenempatanAndTanggal(
            $penempatanPklId,
            $waktuPresensi->toDateString(),
        );

        if ($existingToday !== null) {
            if (in_array($existingToday->status, [AbsensiStatus::IZIN->value, AbsensiStatus::SAKIT->value], true)) {
                throw new \RuntimeException('Anda tercatat ' . ucfirst($existingToday->status) . ' hari ini sehingga tidak perlu melakukan Check In.');
            }
            throw new \RuntimeException('Anda sudah melakukan Check In hari ini.');
        }

        $activeLeaveToday = \App\Models\PengajuanKetidakhadiran::where('penempatan_pkl_id', $penempatanPklId)
            ->whereDate('tanggal', $waktuPresensi->toDateString())
            ->whereIn('status', ['disetujui', 'menunggu'])
            ->first();

        if ($activeLeaveToday !== null) {
            if ($activeLeaveToday->status === 'disetujui') {
                throw new \RuntimeException('Pengajuan ' . ucfirst((string) $activeLeaveToday->jenis) . ' Anda hari ini sudah disetujui sehingga tidak dapat melakukan Check In.');
            }

            throw new \RuntimeException('Anda memiliki pengajuan ' . ucfirst((string) $activeLeaveToday->jenis) . ' yang sedang menunggu persetujuan pada tanggal ini. Batalkan pengajuan terlebih dahulu jika ingin melakukan Check In.');
        }

        $openSession = $this->absensiRepository->findTodayByPenempatan($penempatanPklId);
        if ($openSession !== null && $openSession->jam_masuk !== null && $openSession->jam_keluar === null) {
            throw new \RuntimeException('Anda masih memiliki sesi presensi aktif yang belum Check Out. Silakan lakukan Check Out terlebih dahulu.');
        }

        // Validate GPS radius against DUDI location
        $gpsCheck = $this->validateGpsRadius($penempatanPklId, $data);

        // Get penempatan and DUDI's configured schedule (with optional shift).
        /** @var PenempatanPKL|null $penempatan */
        $penempatan = PenempatanPKL::with(['dudi.operationalHours', 'periodePKL', 'shift'])->find($penempatanPklId);
        if ($penempatan === null || $penempatan->dudi === null) {
            throw new \RuntimeException('Jadwal masuk DUDI tidak ditemukan.');
        }

        if (strtolower((string) $penempatan->status) !== 'aktif'
            || ($penempatan->periodePKL !== null && strtolower((string) $penempatan->periodePKL->status) !== 'aktif')) {
            throw new \RuntimeException('Penempatan atau periode PKL Anda sudah tidak aktif.');
        }

        $effectiveMulai = $penempatan->tanggal_mulai ?? $penempatan->periodePKL?->tanggal_mulai;
        $effectiveSelesai = $penempatan->tanggal_selesai ?? $penempatan->periodePKL?->tanggal_selesai;
        $todayDate = $waktuPresensi->toDateString();

        if (($effectiveMulai !== null && $todayDate < $effectiveMulai->toDateString())
            || ($effectiveSelesai !== null && $todayDate > $effectiveSelesai->toDateString())) {
            throw new \RuntimeException('Periode PKL Anda telah berakhir atau belum dimulai.');
        }

        $modeKerja = method_exists($penempatan, 'getEffectiveModeKerja') ? $penempatan->getEffectiveModeKerja() : null;

        $dudi = $penempatan->dudi;
        $activeShift = $this->resolveActiveShift($penempatan, $data);
        $schedule = $this->resolveScheduleTimes($dudi, $activeShift, $waktuPresensi);

        $effectiveDate = $penempatan->periodePKL?->getEffectiveLatenessDate()
            ?? (string) config('pkl.penilaian.effective_lateness_date', '2026-12-14');

        if ($todayDate < $effectiveDate) {
            $status = AbsensiStatus::HADIR->value;
            $keterangan = 'Tepat Waktu (Masa Transisi Sebelum Tanggal Efektif)';
        } elseif (! ($schedule['is_configured'] ?? true)) {
            $status = AbsensiStatus::HADIR->value;
            $keterangan = 'Jadwal operasional DUDI belum diatur (otomatis Tepat Waktu)';
        } else {
            [$status, $keterangan] = $this->determineCheckInStatus(
                $waktuPresensi,
                $schedule['jam_masuk'],
                $schedule['batas_terlambat'],
                $schedule['batas_sangat_terlambat'],
            );
        }

        $fotoPath = null;
        $userAgent = request()->userAgent();
        $browser = $data['browser'] ?? ($userAgent !== null ? substr($userAgent, 0, 255) : null);

        try {
            /** @var Absensi $absensi */
            $absensi = $this->transaction(function () use (
                $penempatanPklId,
                $data,
                $waktuPresensi,
                $status,
                $keterangan,
                $modeKerja,
                $activeShift,
                $browser,
                $userAgent,
                $gpsCheck,
                &$fotoPath,
            ): Model {
                // Lock row for today's date to prevent race condition on double-click / multi-tab
                $lockedExisting = Absensi::query()
                    ->where('penempatan_pkl_id', $penempatanPklId)
                    ->whereDate('tanggal', $waktuPresensi->toDateString())
                    ->lockForUpdate()
                    ->first();

                if ($lockedExisting !== null) {
                    if (in_array($lockedExisting->status, [AbsensiStatus::IZIN->value, AbsensiStatus::SAKIT->value], true)) {
                        throw new \RuntimeException('Anda tercatat ' . ucfirst($lockedExisting->status) . ' hari ini sehingga tidak perlu melakukan Check In.');
                    }
                    throw new \RuntimeException('Anda sudah melakukan Check In hari ini.');
                }

                // Store compressed photo on private disk after all validation passes
                $photoResult = $this->storePresensiPhoto($data, 'foto_masuk', 'absensi/foto_masuk', $waktuPresensi);
                $fotoPath = $photoResult['path'];

                $catatanList = array_filter([
                    $gpsCheck['catatan'],
                    $photoResult['catatan'],
                ]);

                $defaultLokasiMasuk = (!empty($data['latitude']) && !empty($data['longitude']))
                    ? $data['latitude'] . ', ' . $data['longitude']
                    : null;

                return $this->absensiRepository->create([
                    'penempatan_pkl_id' => $penempatanPklId,
                    'shift_id' => $activeShift?->id,
                    'tanggal' => $waktuPresensi->toDateString(),
                    'jam_masuk' => $waktuPresensi->format('H:i:s'),
                    'status' => $status,
                    'mode_kerja' => $modeKerja,
                    'status_validasi' => ValidasiStatus::MENUNGGU_VALIDASI->value,
                    'keterangan' => $keterangan,
                    'lokasi_masuk' => !empty($data['lokasi_masuk']) ? $data['lokasi_masuk'] : $defaultLokasiMasuk,
                    'foto_masuk' => $fotoPath,
                    'latitude_masuk' => $data['latitude'] ?? null,
                    'longitude_masuk' => $data['longitude'] ?? null,
                    'radius' => $gpsCheck['radius'],
                    'jarak' => $gpsCheck['jarak'],
                    'lokasi_valid' => $gpsCheck['lokasi_valid'],
                    'validasi_lokasi_aktif' => $gpsCheck['validasi_lokasi_aktif'],
                    'di_luar_radius' => $gpsCheck['di_luar_radius'],
                    'gps_tidak_tersedia' => $gpsCheck['gps_tidak_tersedia'],
                    'foto_mencurigakan' => $photoResult['mencurigakan'],
                    'catatan_keamanan' => $catatanList !== [] ? implode(' | ', $catatanList) : null,
                    'accuracy' => $data['accuracy'] ?? null,
                    'ip_address' => $data['ip_address'] ?? request()->ip(),
                    'browser' => $browser,
                    'device' => $data['device'] ?? $userAgent,
                ]);
            });
        } catch (QueryException $e) {
            $this->deletePhoto($fotoPath);

            // The unique index on (penempatan_pkl_id, tanggal) is the final
            // protection against simultaneous duplicate Check In submissions.
            throw new \RuntimeException('Anda sudah melakukan Check In hari ini.', previous: $e);
        } catch (\Throwable $e) {
            $this->deletePhoto($fotoPath);

            throw $e;
        }

        $absensi->loadMissing(['penempatanPKL.siswa', 'penempatanPKL.dudi']);
        app(PklNotificationService::class)->notifyDudiMentors(
            $absensi->penempatanPKL?->dudi,
            'Kehadiran Menunggu Validasi',
            'Siswa ' . ($absensi->penempatanPKL?->siswa?->nama ?? '-') . ' telah melakukan Check In tanggal ' . $absensi->tanggal->format('d/m/Y') . ' dan menunggu validasi.',
            'info',
            ['jenis' => 'absensi_menunggu_validasi', 'absensi_id' => $absensi->id],
        );

        return $absensi;
    }

    /**
     * {@inheritDoc}
     *
     * Business logic:
     * - Server-authoritative timestamp (Asia/Jakarta)
     * - Can only check out if already checked in (with lockForUpdate)
     * - Cannot check out twice
     * - Validate GPS radius on check-out when configured
     * - Store compressed photo on private disk (+ EXIF check for gallery uploads)
     */
    public function checkOut(int $penempatanPklId, array $data): Absensi
    {
        $timezone = (string) config('pkl.absensi.timezone', 'Asia/Jakarta');
        $waktuPresensi = Carbon::now($timezone);
        $fotoPath = null;

        try {
            /** @var Absensi $updated */
            $updated = $this->transaction(function () use ($penempatanPklId, $data, $waktuPresensi, &$fotoPath): Model {
                // Locking makes two concurrent Check Out attempts run one at a
                // time, so the second attempt receives the correct message.
                $todayAbsensi = $this->absensiRepository->lockTodayByPenempatan($penempatanPklId);

                if ($todayAbsensi === null || $todayAbsensi->jam_masuk === null) {
                    throw new \RuntimeException('Silakan lakukan Check In terlebih dahulu.');
                }

                if ($todayAbsensi->jam_keluar !== null || $todayAbsensi->lupa_checkout) {
                    throw new \RuntimeException('Anda sudah melakukan Check Out hari ini.');
                }

                $enforceCheckoutRadius = (bool) config('pkl.absensi.enforce_checkout_radius', true);
                $gpsCheck = $this->validateGpsRadius($penempatanPklId, $data, $enforceCheckoutRadius);

                $photoResult = $this->storePresensiPhoto($data, 'foto_pulang', 'absensi/foto_pulang', $waktuPresensi);
                $fotoPath = $photoResult['path'];

                $catatanList = array_filter([
                    $todayAbsensi->catatan_keamanan,
                    $gpsCheck['di_luar_radius'] ? 'Check Out di luar radius' : null,
                    $gpsCheck['gps_tidak_tersedia'] ? 'GPS tidak tersedia saat Check Out' : null,
                    $photoResult['catatan'],
                ]);

                $defaultLokasiPulang = (!empty($data['latitude']) && !empty($data['longitude']))
                    ? $data['latitude'] . ', ' . $data['longitude']
                    : null;

                return $this->absensiRepository->update($todayAbsensi, [
                    'jam_keluar' => $waktuPresensi->format('H:i:s'),
                    'lokasi_pulang' => !empty($data['lokasi_pulang']) ? $data['lokasi_pulang'] : $defaultLokasiPulang,
                    'foto_pulang' => $fotoPath,
                    'latitude_keluar' => $data['latitude'] ?? null,
                    'longitude_keluar' => $data['longitude'] ?? null,
                    'accuracy' => $data['accuracy'] ?? $todayAbsensi->accuracy,
                    'lokasi_valid' => $todayAbsensi->lokasi_valid && $gpsCheck['lokasi_valid'],
                    'di_luar_radius' => $todayAbsensi->di_luar_radius || $gpsCheck['di_luar_radius'],
                    'gps_tidak_tersedia' => $todayAbsensi->gps_tidak_tersedia || $gpsCheck['gps_tidak_tersedia'],
                    'foto_mencurigakan' => $todayAbsensi->foto_mencurigakan || $photoResult['mencurigakan'],
                    'catatan_keamanan' => $catatanList !== [] ? implode(' | ', array_unique($catatanList)) : null,
                ]);
            });
        } catch (\Throwable $e) {
            $this->deletePhoto($fotoPath);

            throw $e;
        }

        return $updated;
    }

    /**
     * {@inheritDoc}
     */
    public function getTodayAbsensi(int $penempatanPklId): ?Absensi
    {
        return $this->absensiRepository->findTodayByPenempatan($penempatanPklId);
    }

    /**
     * {@inheritDoc}
     */
    public function getSiswaAbsensiPaginated(int $siswaId, array $filters = []): LengthAwarePaginator
    {
        return $this->absensiRepository->getBySiswaPaginated(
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
    public function getGuruAbsensiPaginated(int $guruId, array $filters = []): LengthAwarePaginator
    {
        return $this->absensiRepository->getByGuruPaginated(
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
    public function getDudiAbsensiPaginated(int $dudiId, array $filters = []): LengthAwarePaginator
    {
        return $this->absensiRepository->getByDudiPaginated(
            dudiId: $dudiId,
            keyword: $filters['search'] ?? null,
            tanggal: $filters['tanggal'] ?? null,
            status: $filters['status'] ?? null,
            periodeId: isset($filters['periode_id']) ? (int) $filters['periode_id'] : null,
            sortBy: $filters['sort_by'] ?? 'tanggal',
            sortDirection: $filters['sort_direction'] ?? 'desc',
            perPage: isset($filters['per_page']) ? (int) $filters['per_page'] : 15,
            statusValidasi: $filters['status_validasi'] ?? null,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function validateAbsensi(Absensi $absensi, array $data): Absensi
    {
        /** @var Absensi $updated */
        $updated = $this->transaction(function () use ($absensi, $data): Model {
            $oldValues = $absensi->only(['status', 'keterangan', 'status_validasi']);

            $status = $data['status'] ?? $absensi->status;
            $validatorId = \Illuminate\Support\Facades\Auth::id();

            /** @var Absensi $saved */
            $saved = $this->absensiRepository->update($absensi, [
                'status' => $status,
                'keterangan' => $data['keterangan'] ?? $absensi->keterangan,
                'status_validasi' => StatusValidasi::DISETUJUI->value,
                'validated_by' => $validatorId ?? $absensi->validated_by,
                'validated_at' => now(),
            ]);

            $this->recordAuditLog(
                'absensi.guru_verify',
                $saved,
                $oldValues,
                $saved->only(['status', 'keterangan', 'status_validasi']),
            );

            return $saved;
        });

        return $updated;
    }

    /**
     * {@inheritDoc}
     */
    public function verifyByDudi(Absensi $absensi, array $data, int $validatorUserId): Absensi
    {
        $statusValidasi = $data['status_validasi'];
        if (!in_array($statusValidasi, [StatusValidasi::DISETUJUI->value, StatusValidasi::DITOLAK->value], true)) {
            throw new \RuntimeException('Status validasi harus Disetujui atau Ditolak.');
        }

        /** @var Absensi $updated */
        $updated = $this->transaction(function () use ($absensi, $data, $statusValidasi, $validatorUserId): Model {
            $riwayat = is_array($absensi->riwayat_penolakan) ? $absensi->riwayat_penolakan : [];
            if ($statusValidasi === StatusValidasi::DITOLAK->value) {
                $validator = \App\Models\User::find($validatorUserId);
                $riwayat[] = [
                    'tanggal' => now()->toIso8601String(),
                    'oleh' => $validator?->name ?? 'DUDI',
                    'role' => 'DUDI',
                    'catatan' => $data['catatan_validasi'] ?? null,
                ];
            }

            return $this->absensiRepository->update($absensi, [
                'status_validasi' => $statusValidasi,
                'catatan_validasi' => $data['catatan_validasi'] ?? null,
                'riwayat_penolakan' => $riwayat !== [] ? $riwayat : null,
                'validated_by' => $validatorUserId,
                'validated_at' => now(),
            ]);
        });

        if ($statusValidasi === StatusValidasi::DITOLAK->value) {
            $updated->loadMissing(['penempatanPKL.siswa.user']);
            app(PklNotificationService::class)->notifyUser(
                $updated->penempatanPKL?->siswa?->user,
                'Kehadiran Ditolak DUDI',
                'Kehadiran tanggal ' . $updated->tanggal->format('d/m/Y') . ' ditolak oleh DUDI. Alasan: ' . ($updated->catatan_validasi ?? '-'),
                'danger',
                ['jenis' => 'absensi_ditolak', 'absensi_id' => $updated->id],
            );
        }

        return $updated;
    }

    /**
     * {@inheritDoc}
     */
    public function resubmitRejectedBySiswa(Absensi $absensi, array $data): Absensi
    {
        if ($absensi->status_validasi !== StatusValidasi::DITOLAK->value) {
            throw new \RuntimeException('Hanya kehadiran yang berstatus Ditolak yang dapat dikirim ulang.');
        }

        $timezone = $this->resolveTimezone();
        $waktuRevisi = Carbon::now($timezone);
        $gpsCheck = $this->validateGpsRadius($absensi->penempatan_pkl_id, $data);

        $fotoPath = null;

        try {
            /** @var Absensi $updated */
            $updated = $this->transaction(function () use ($absensi, $data, $waktuRevisi, $gpsCheck, &$fotoPath): Model {
                $photoResult = $this->storePresensiPhoto($data, 'foto_masuk', 'absensi/foto_masuk', $waktuRevisi);
                $fotoPath = $photoResult['path'];

                $catatanList = array_filter([
                    $gpsCheck['catatan'],
                    $photoResult['catatan'],
                ]);

                $defaultLokasiMasuk = (!empty($data['latitude']) && !empty($data['longitude']))
                    ? $data['latitude'] . ', ' . $data['longitude']
                    : $absensi->lokasi_masuk;

                $updatePayload = [
                    'status_validasi' => StatusValidasi::MENUNGGU_VALIDASI->value,
                    'latitude_masuk' => $data['latitude'] ?? $absensi->latitude_masuk,
                    'longitude_masuk' => $data['longitude'] ?? $absensi->longitude_masuk,
                    'lokasi_masuk' => !empty($data['lokasi_masuk']) ? $data['lokasi_masuk'] : $defaultLokasiMasuk,
                    'radius' => $gpsCheck['radius'],
                    'jarak' => $gpsCheck['jarak'],
                    'lokasi_valid' => $gpsCheck['lokasi_valid'],
                    'validasi_lokasi_aktif' => $gpsCheck['validasi_lokasi_aktif'],
                    'di_luar_radius' => $gpsCheck['di_luar_radius'],
                    'gps_tidak_tersedia' => $gpsCheck['gps_tidak_tersedia'],
                    'foto_mencurigakan' => $photoResult['mencurigakan'],
                    'catatan_keamanan' => $catatanList !== [] ? implode(' | ', $catatanList) : null,
                    'accuracy' => $data['accuracy'] ?? $absensi->accuracy,
                ];

                if ($fotoPath !== null) {
                    $this->deletePhoto($absensi->foto_masuk);
                    $updatePayload['foto_masuk'] = $fotoPath;
                }

                return $this->absensiRepository->update($absensi, $updatePayload);
            });
        } catch (\Throwable $e) {
            $this->deletePhoto($fotoPath);
            throw $e;
        }

        $updated->loadMissing(['penempatanPKL.siswa', 'penempatanPKL.dudi']);
        app(PklNotificationService::class)->notifyDudiMentors(
            $updated->penempatanPKL?->dudi,
            'Revisi Kehadiran Menunggu Validasi',
            'Siswa ' . ($updated->penempatanPKL?->siswa?->nama ?? '-') . ' mengirim ulang kehadiran tanggal ' . $updated->tanggal->format('d/m/Y') . '.',
            'info',
            ['jenis' => 'absensi_revisi', 'absensi_id' => $updated->id],
        );

        return $updated;
    }

    /**
     * {@inheritDoc}
     */
    public function validateByDudi(Absensi $absensi, array $data, int $validatorUserId): Absensi
    {
        return $this->verifyByDudi($absensi, $data, $validatorUserId);
    }

    /**
     * Record audit trail for changes made by Guru or Admin.
     *
     * @param array<string, mixed> $oldValues
     * @param array<string, mixed> $newValues
     */
    private function recordAuditLog(string $action, Absensi $absensi, array $oldValues, array $newValues): void
    {
        $req = request();

        AuditLog::create([
            'user_id' => \Illuminate\Support\Facades\Auth::id(),
            'action' => $action,
            'table_name' => $absensi->getTable(),
            'record_id' => $absensi->id,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $req?->ip(),
            'method' => $req?->method(),
            'url' => $req?->fullUrl(),
            'user_agent' => $req?->userAgent(),
        ]);
    }

    /**
     * {@inheritDoc}
     */
    public function bulkValidateByDudi(
        int $dudiId,
        array $absensiIds,
        string $statusValidasi,
        ?string $catatan,
        int $validatorUserId,
    ): int {
        if (!in_array($statusValidasi, [ValidasiStatus::DISETUJUI->value, ValidasiStatus::DITOLAK->value], true)) {
            throw new \RuntimeException('Status validasi harus Disetujui atau Ditolak.');
        }

        $ids = array_values(array_unique(array_map('intval', $absensiIds)));
        if ($ids === []) {
            return 0;
        }

        return (int) $this->transaction(function () use ($dudiId, $ids, $statusValidasi, $catatan, $validatorUserId): int {
            return Absensi::query()
                ->whereIn('id', $ids)
                ->whereHas('penempatanPKL', function ($q) use ($dudiId): void {
                    $q->where('dudi_id', $dudiId);
                })
                ->update([
                    'status_validasi' => $statusValidasi,
                    'catatan_validasi' => $catatan,
                    'validated_by' => $validatorUserId,
                    'validated_at' => now(),
                ]);
        });
    }

    /**
     * Validate GPS radius using Haversine formula.
     *
     * @param int $penempatanPklId The penempatan PKL ID
     * @param array<string, mixed> $data The request data containing latitude/longitude
     * @return array{radius: int, jarak: float|null, lokasi_valid: bool, di_luar_radius: bool, gps_tidak_tersedia: bool, catatan: string|null}
     * @throws \RuntimeException If outside radius or GPS required but not available
     */
    /**
     * Validate student GPS coordinates and evaluate geofence distance (SRS FR-02).
     *
     * Rules:
     * 1. Student coordinates (latitude & longitude) are required and must not be null/empty.
     * 2. If the placement is in WFH mode, validate against approved WFH coordinates/radius when configured.
     * 3. If DUDI coordinates are null or (0, 0), safely skip radius blocking (fallback aman) while
     *    still storing the student's actual coordinates on the attendance record.
     * 4. If DUDI/WFH coordinates are configured and placement `validasi_lokasi` is active, enforce
     *    distance check when `enforce_radius` is enabled.
     *
     * @param  array<string, mixed>  $data
     * @return array{radius: int|null, jarak: float|null, lokasi_valid: bool, validasi_lokasi_aktif: bool, di_luar_radius: bool, gps_tidak_tersedia: bool, catatan: string|null}
     */
    private function validateGpsRadius(int $penempatanPklId, array $data, ?bool $enforceRadiusOverride = null): array
    {
        $maxRadius = (int) config('pkl.absensi.max_radius_meters', self::MAX_RADIUS_METERS);
        $enforceRadius = $enforceRadiusOverride ?? (bool) config('pkl.absensi.enforce_radius', true);

        $hasUserCoords = array_key_exists('latitude', $data)
            && array_key_exists('longitude', $data)
            && $data['latitude'] !== null
            && $data['longitude'] !== null
            && $data['latitude'] !== ''
            && $data['longitude'] !== ''
            && is_numeric($data['latitude'])
            && is_numeric($data['longitude']);

        // FR-02: Prevent attendance submission when student coordinates are empty/null
        if (!$hasUserCoords) {
            throw new \RuntimeException('Koordinat lokasi GPS wajib dikirim. Pastikan izin lokasi GPS aktif dan lokasi sudah terkunci.');
        }

        /** @var PenempatanPKL|null $penempatan */
        $penempatan = PenempatanPKL::with('dudi')->find($penempatanPklId);

        if ($penempatan === null || $penempatan->dudi === null) {
            return [
                'radius' => null,
                'jarak' => null,
                'lokasi_valid' => true,
                'validasi_lokasi_aktif' => false,
                'di_luar_radius' => false,
                'gps_tidak_tersedia' => false,
                'catatan' => null,
            ];
        }

        $userLat = (float) $data['latitude'];
        $userLng = (float) $data['longitude'];
        $modeKerja = method_exists($penempatan, 'getEffectiveModeKerja')
            ? $penempatan->getEffectiveModeKerja()
            : 'WFO';
        $validasiPenempatanAktif = (bool) ($penempatan->validasi_lokasi ?? true);

        if ($modeKerja === 'WFH') {
            $allowedRadius = method_exists($penempatan, 'getEffectiveWfhRadius')
                ? $penempatan->getEffectiveWfhRadius()
                : $maxRadius;
            $rawLat = $penempatan->wfh_latitude;
            $rawLng = $penempatan->wfh_longitude;
        } else {
            $allowedRadius = $maxRadius;
            $rawLat = $penempatan->dudi->latitude;
            $rawLng = $penempatan->dudi->longitude;
        }

        $targetLat = $rawLat !== null ? (float) $rawLat : 0.0;
        $targetLng = $rawLng !== null ? (float) $rawLng : 0.0;
        $hasTargetCoords = $rawLat !== null && $rawLng !== null && ($targetLat !== 0.0 || $targetLng !== 0.0);

        // Safe fallback when DUDI (or WFH) coordinates have not been configured yet:
        // Do NOT block the student; record their GPS coordinates cleanly.
        if (!$hasTargetCoords) {
            return [
                'radius' => null,
                'jarak' => null,
                'lokasi_valid' => true,
                'validasi_lokasi_aktif' => false,
                'di_luar_radius' => false,
                'gps_tidak_tersedia' => false,
                'catatan' => null,
            ];
        }

        // Calculate distance using Haversine formula
        $distance = $this->haversineDistance($userLat, $userLng, $targetLat, $targetLng);
        $roundedDistance = round($distance, 2);

        // If admin/guru explicitly disabled geofence for this placement, allow and log distance
        if (!$validasiPenempatanAktif) {
            return [
                'radius' => $allowedRadius,
                'jarak' => $roundedDistance,
                'lokasi_valid' => true,
                'validasi_lokasi_aktif' => false,
                'di_luar_radius' => false,
                'gps_tidak_tersedia' => false,
                'catatan' => null,
            ];
        }

        // Check if within configured geofence radius (with bounded device GPS accuracy tolerance)
        $reportedAccuracy = isset($data['accuracy']) && is_numeric($data['accuracy'])
            ? max(0.0, (float) $data['accuracy'])
            : 0.0;
        $maxAccuracyBuffer = max(0, (int) config('pkl.absensi.max_accuracy_tolerance_meters', 50));
        $accuracyBuffer = min($reportedAccuracy, (float) $maxAccuracyBuffer);
        $effectiveAllowedRadius = $allowedRadius + $accuracyBuffer;

        if ($distance > $effectiveAllowedRadius) {
            $jarakText = number_format($distance, 0, ',', '.');
            if ($enforceRadius) {
                throw new \RuntimeException(
                    "Anda berada {$jarakText} m dari lokasi, maksimal {$allowedRadius} m."
                );
            }

            return [
                'radius' => $allowedRadius,
                'jarak' => $roundedDistance,
                'lokasi_valid' => false,
                'validasi_lokasi_aktif' => true,
                'di_luar_radius' => true,
                'gps_tidak_tersedia' => false,
                'catatan' => "Presensi di luar radius ({$jarakText} m, maksimal {$allowedRadius} m).",
            ];
        }

        return [
            'radius' => $allowedRadius,
            'jarak' => $roundedDistance,
            'lokasi_valid' => true,
            'validasi_lokasi_aktif' => true,
            'di_luar_radius' => false,
            'gps_tidak_tersedia' => false,
            'catatan' => null,
        ];
    }

    /**
     * Calculate distance between two GPS coordinates using Haversine formula.
     */
    private function haversineDistance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000; // Earth's radius in meters

        $latDelta = deg2rad($lat2 - $lat1);
        $lonDelta = deg2rad($lon2 - $lon1);

        $a = sin($latDelta / 2) * sin($latDelta / 2) +
            cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
            sin($lonDelta / 2) * sin($lonDelta / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }

    /**
     * Centralized check-in attendance status calculation (SRS FR-06).
     *
     * Rules (based on active shift or regular DUDI schedule):
     * - waktuPresensi <= batasTerlambat (jam_masuk + toleransi_menit) -> Hadir (Tepat Waktu)
     * - waktuPresensi >= batasSangatTerlambat -> Terlambat (Sangat Terlambat)
     * - batasTerlambat < waktuPresensi < batasSangatTerlambat -> Terlambat
     */
    public function determineCheckInStatus(
        CarbonInterface $waktuPresensi,
        mixed $jamMasukDudi,
        ?string $batasTerlambatStr = null,
        ?string $batasSangatTerlambatStr = null
    ): array {
        $timezone = $this->resolveTimezone();
        $jamMasukRaw = ($jamMasukDudi === null || $jamMasukDudi === '') ? '08:00:00' : $jamMasukDudi;
        $jamMasuk = $jamMasukRaw instanceof \DateTimeInterface
            ? $jamMasukRaw->format('H:i:s')
            : Carbon::parse((string) $jamMasukRaw, $timezone)->format('H:i:s');

        $jamMasukCarbon = Carbon::createFromFormat(
            'Y-m-d H:i:s',
            $waktuPresensi->toDateString() . ' ' . $jamMasuk,
            $timezone,
        );

        // Compute tolerance cutoff (jam_masuk + toleransi_menit / batas_terlambat)
        $batasTerlambatCarbon = $jamMasukCarbon->copy();
        if ($batasTerlambatStr !== null && trim($batasTerlambatStr) !== '') {
            $parsedBatas = Carbon::createFromFormat(
                'Y-m-d H:i:s',
                $waktuPresensi->toDateString() . ' ' . Carbon::parse($batasTerlambatStr, $timezone)->format('H:i:s'),
                $timezone,
            );
            if ($parsedBatas !== false) {
                if ($jamMasukCarbon->hour >= 20 && $parsedBatas->hour < 6) {
                    $parsedBatas = $parsedBatas->addDay();
                }
                if ($parsedBatas->gte($jamMasukCarbon)) {
                    $batasTerlambatCarbon = $parsedBatas;
                }
            }
        }

        $batasSangatTerlambatStr = $batasSangatTerlambatStr ?: '09:00:00';
        $batasSangatTerlambatCarbon = Carbon::createFromFormat(
            'Y-m-d H:i:s',
            $waktuPresensi->toDateString() . ' ' . Carbon::parse($batasSangatTerlambatStr, $timezone)->format('H:i:s'),
            $timezone,
        );
        if ($batasSangatTerlambatCarbon !== false && $jamMasukCarbon->hour >= 20 && $batasSangatTerlambatCarbon->hour < 6) {
            $batasSangatTerlambatCarbon = $batasSangatTerlambatCarbon->addDay();
        }

        // Safeguard if batas_sangat_terlambat is set earlier than or equal to batasTerlambat
        if ($batasSangatTerlambatCarbon === false || $batasSangatTerlambatCarbon->lte($batasTerlambatCarbon)) {
            $batasSangatTerlambatCarbon = $jamMasukCarbon->copy()->addMinutes(60);
        }

        // 1. Hadir (Tepat Waktu): check_in_time <= jam_masuk + toleransi_menit
        if ($waktuPresensi->lte($batasTerlambatCarbon)) {
            return [AbsensiStatus::HADIR->value, null];
        }

        // 2. Sangat Terlambat: check_in_time >= batas_sangat_terlambat
        if ($waktuPresensi->gte($batasSangatTerlambatCarbon)) {
            return [AbsensiStatus::TERLAMBAT->value, self::SANGAT_TERLAMBAT];
        }

        // 3. Terlambat: setelah batas toleransi dan sebelum batas_sangat_terlambat
        return [AbsensiStatus::TERLAMBAT->value, null];
    }

    /**
     * Determine check-out status based on DUDI's scheduled departure time.
     *
     * Rules:
     * - waktuCheckOut === null -> Belum Check Out
     * - waktuCheckOut >= jamPulang -> Tepat Waktu
     * - waktuCheckOut < jamPulang -> Pulang Sebelum Waktu
     *
     * @return array{status: string, key: string, badge_color: string, dot_color: string}
     */
    public function determineCheckOutStatus(
        ?CarbonInterface $waktuCheckOut,
        mixed $jamPulangDudi,
        ?string $dateString = null
    ): array {
        if ($waktuCheckOut === null) {
            return [
                'status' => 'Belum Check Out',
                'key' => 'belum_checkout',
                'badge_color' => 'bg-blue-100 text-blue-800',
                'dot_color' => 'bg-blue-500',
            ];
        }

        $timezone = $this->resolveTimezone();
        $date = $dateString ?? $waktuCheckOut->toDateString();

        $jamPulangRaw = ($jamPulangDudi === null || trim((string) $jamPulangDudi) === '') ? '16:00:00' : $jamPulangDudi;
        $jamPulang = $jamPulangRaw instanceof \DateTimeInterface
            ? $jamPulangRaw->format('H:i:s')
            : Carbon::parse((string) $jamPulangRaw, $timezone)->format('H:i:s');

        $jamPulangCarbon = Carbon::createFromFormat(
            'Y-m-d H:i:s',
            $date . ' ' . $jamPulang,
            $timezone,
        );

        // Jika check_out >= jam_pulang -> Tepat Waktu
        if ($waktuCheckOut->gte($jamPulangCarbon)) {
            return [
                'status' => 'Tepat Waktu',
                'key' => 'tepat_waktu',
                'badge_color' => 'bg-emerald-100 text-emerald-800',
                'dot_color' => 'bg-emerald-500',
            ];
        }

        // Jika check_out < jam_pulang -> Pulang Sebelum Waktu
        return [
            'status' => 'Pulang Sebelum Waktu',
            'key' => 'pulang_sebelum_waktu',
            'badge_color' => 'bg-amber-100 text-amber-800',
            'dot_color' => 'bg-amber-500',
        ];
    }

    /**
     * Resolve authoritative schedule thresholds (Shift when active, otherwise regular DUDI).
     *
     * @return array{jam_masuk: string, jam_pulang: string, batas_terlambat: string, batas_sangat_terlambat: string, is_overnight: bool, shift_name: string|null}
     */
    private function resolveScheduleTimes(
        ?\App\Models\Dudi $dudi,
        ?\App\Models\DudiShift $shift,
        ?\Carbon\CarbonInterface $date = null,
    ): array {
        $timezone = $this->resolveTimezone();
        $targetDate = $date
            ? Carbon::instance($date)->timezone($timezone)
            : Carbon::now($timezone);

        if ($shift !== null) {
            return [
                'jam_masuk' => $shift->getNormalizedJamMasuk(),
                'jam_pulang' => $shift->getNormalizedJamPulang(),
                'batas_terlambat' => $shift->getEffectiveBatasTerlambat(),
                'batas_sangat_terlambat' => $shift->getEffectiveBatasSangatTerlambat(),
                'is_overnight' => (bool) $shift->is_overnight,
                'shift_name' => $shift->nama_shift,
                'is_configured' => true,
            ];
        }

        if ($dudi !== null) {
            $dudi->loadMissing('operationalHours');
            $effective = $dudi->resolveEffectiveScheduleForDate($targetDate);

            return [
                'jam_masuk' => $effective['jam_masuk'],
                'jam_pulang' => $effective['jam_pulang'],
                'batas_terlambat' => $effective['batas_terlambat'],
                'batas_sangat_terlambat' => $effective['batas_sangat_terlambat'],
                'is_overnight' => false,
                'shift_name' => null,
                'is_configured' => $effective['is_configured'],
            ];
        }

        return [
            'jam_masuk' => '08:00:00',
            'jam_pulang' => '16:00:00',
            'batas_terlambat' => '08:15:00',
            'batas_sangat_terlambat' => '09:00:00',
            'is_overnight' => false,
            'shift_name' => null,
            'is_configured' => false,
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function resolveAttendanceBadge(?Absensi $absensi, ?\App\Models\Dudi $dudi = null): array
    {
        if ($absensi === null) {
            return [
                'label' => 'Belum Presensi Hari Ini',
                'badge_color' => 'bg-amber-100 text-amber-800',
                'dot_color' => 'bg-amber-500',
            ];
        }

        if ($absensi->status !== null && $absensi->status !== '') {
            return AbsensiStatus::resolveDisplayBadge($absensi->status, $absensi->keterangan);
        }

        if ($absensi->jam_masuk === null) {
            return [
                'label' => 'Belum Check In',
                'badge_color' => 'bg-amber-100 text-amber-800',
                'dot_color' => 'bg-amber-500',
            ];
        }

        $timezone = $this->resolveTimezone();
        $today = Carbon::today($timezone)->toDateString();
        $dateString = $absensi->tanggal
            ? ($absensi->tanggal instanceof \DateTimeInterface ? $absensi->tanggal->format('Y-m-d') : (string) $absensi->tanggal)
            : $today;

        $dudi = $dudi ?? $absensi->penempatanPKL?->dudi ?? $absensi->penempatan?->dudi;
        $shift = $absensi->shift ?? ($dudi?->is_shift ? $absensi->penempatanPKL?->shift : null);
        $checkInCarbon = $this->parseTimeToCarbon($absensi->jam_masuk, $dateString, $timezone);
        $schedule = $this->resolveScheduleTimes($dudi, $shift, $checkInCarbon ?? Carbon::parse($dateString, $timezone));

        if ($checkInCarbon === null) {
            return AbsensiStatus::resolveDisplayBadge($absensi->status, $absensi->keterangan);
        }

        [$statusVal, $keteranganVal] = $this->determineCheckInStatus(
            $checkInCarbon,
            $schedule['jam_masuk'],
            $schedule['batas_terlambat'],
            $schedule['batas_sangat_terlambat'],
        );

        return AbsensiStatus::resolveDisplayBadge($statusVal, $keteranganVal);
    }

    /**
     * {@inheritDoc}
     */
    public function getPresensiStatusDetails(?Absensi $absensi, ?\App\Models\Dudi $dudi = null): array
    {
        $timezone = $this->resolveTimezone();
        $today = Carbon::today($timezone)->toDateString();
        $dateString = $absensi?->tanggal
            ? ($absensi->tanggal instanceof \DateTimeInterface ? $absensi->tanggal->format('Y-m-d') : (string) $absensi->tanggal)
            : $today;

        // Resolve DUDI and optional Shift schedule (backward compatible for non-shift DUDI)
        $dudi = $dudi ?? $absensi?->penempatanPKL?->dudi ?? $absensi?->penempatan?->dudi;
        $shift = $absensi?->shift ?? ($dudi?->is_shift ? $absensi?->penempatanPKL?->shift : null);
        $schedule = $this->resolveScheduleTimes($dudi, $shift, Carbon::parse($dateString, $timezone));

        $overallBadge = $this->resolveAttendanceBadge($absensi, $dudi);

        // Check In Details
        $checkInCarbon = $absensi?->jam_masuk
            ? $this->parseTimeToCarbon($absensi->jam_masuk, $dateString, $timezone)
            : null;

        $checkInTimeFormatted = $checkInCarbon ? $checkInCarbon->format('H:i') : null;
        if ($checkInCarbon !== null) {
            $checkInStatus = $overallBadge['label'];
            $checkInColor = $overallBadge['badge_color'];
            $checkInDotColor = $overallBadge['dot_color'];
        } elseif ($absensi !== null && in_array($absensi->status, [AbsensiStatus::IZIN->value, AbsensiStatus::SAKIT->value, AbsensiStatus::ALPHA->value], true)) {
            $checkInStatus = $overallBadge['label'];
            $checkInColor = $overallBadge['badge_color'];
            $checkInDotColor = $overallBadge['dot_color'];
        } else {
            $checkInStatus = 'Belum Check In';
            $checkInColor = 'bg-amber-100 text-amber-800';
            $checkInDotColor = 'bg-amber-500';
        }

        // Check Out Details
        $checkOutCarbon = $absensi?->jam_keluar
            ? $this->parseTimeToCarbon($absensi->jam_keluar, $dateString, $timezone)
            : null;

        $targetPulangDate = $dateString;
        if ($schedule['is_overnight'] && $schedule['jam_pulang'] <= $schedule['jam_masuk']) {
            $targetPulangDate = Carbon::parse($dateString, $timezone)->addDay()->toDateString();
            if ($checkOutCarbon !== null && $checkInCarbon !== null && $checkOutCarbon->lt($checkInCarbon)) {
                $checkOutCarbon = $checkOutCarbon->copy()->addDay();
            }
        }

        $checkOutTimeFormatted = $checkOutCarbon ? $checkOutCarbon->format('H:i') : null;
        $checkOutResult = $this->determineCheckOutStatus($checkOutCarbon, $schedule['jam_pulang'], $targetPulangDate);

        return [
            'overall' => $overallBadge,
            'check_in' => [
                'time' => $checkInTimeFormatted,
                'status' => $checkInStatus,
                'badge_color' => $checkInColor,
                'dot_color' => $checkInDotColor,
                'is_valid' => $checkInCarbon !== null,
            ],
            'check_out' => [
                'time' => $checkOutTimeFormatted,
                'status' => $checkOutResult['status'],
                'badge_color' => $checkOutResult['badge_color'],
                'dot_color' => $checkOutResult['dot_color'],
                'is_valid' => $checkOutCarbon !== null,
            ],
            'schedule' => [
                'shift_name' => $schedule['shift_name'],
                'jam_masuk' => substr($schedule['jam_masuk'], 0, 5),
                'batas_terlambat' => substr($schedule['batas_terlambat'], 0, 5),
                'jam_pulang' => substr($schedule['jam_pulang'], 0, 5),
                'timezone' => $timezone,
            ],
        ];
    }

    /**
     * Resolve active shift for a placement when DUDI enables shift scheduling.
     * Returns null for regular (non-shift) DUDIs so existing behavior is 100% preserved.
     *
     * @param  array<string, mixed>  $data
     */
    private function resolveActiveShift(PenempatanPKL $penempatan, array $data = []): ?\App\Models\DudiShift
    {
        $dudi = $penempatan->dudi;
        if ($dudi === null || ! (bool) $dudi->is_shift) {
            return null;
        }

        if (! empty($data['shift_id'])) {
            $requestedShift = \App\Models\DudiShift::query()
                ->where('id', (int) $data['shift_id'])
                ->where('dudi_id', $dudi->id)
                ->where('is_active', true)
                ->first();

            if ($requestedShift !== null) {
                return $requestedShift;
            }
        }

        $assignedShift = $penempatan->shift;
        if ($assignedShift !== null && $assignedShift->dudi_id === $dudi->id && $assignedShift->is_active) {
            return $assignedShift;
        }

        return null;
    }

    /**
     * Resolve the authoritative attendance timezone.
     */
    private function resolveTimezone(): string
    {
        return (string) config('pkl.absensi.timezone', config('app.timezone', 'Asia/Jakarta'));
    }

    /**
     * Build an O(1) lookup set of configured holiday dates (Y-m-d => true)
     * from config('pkl.hari_libur') and the hari_libur table.
     *
     * @return array<string, true>
     */
    private function getHolidayDateMap(?string $startDate = null, ?string $endDate = null): array
    {
        $holidays = [];

        $configHolidays = config('pkl.hari_libur', []);
        if (is_array($configHolidays)) {
            foreach ($configHolidays as $d) {
                if (is_string($d) && $d !== '') {
                    $holidays[$d] = true;
                }
            }
        }

        $query = \App\Models\HariLibur::query();
        if ($startDate !== null) {
            $query->whereDate('tanggal', '>=', $startDate);
        }
        if ($endDate !== null) {
            $query->whereDate('tanggal', '<=', $endDate);
        }

        foreach ($query->pluck('tanggal') as $dateVal) {
            $dStr = $dateVal instanceof \DateTimeInterface
                ? $dateVal->format('Y-m-d')
                : Carbon::parse((string) $dateVal)->format('Y-m-d');
            $holidays[$dStr] = true;
        }

        return $holidays;
    }

    /**
     * Parse date value cleanly to YYYY-MM-DD in the given timezone.
     */
    private function normalizeDateToYmd(mixed $date, string $timezone): string
    {
        if ($date instanceof \DateTimeInterface) {
            return $date->format('Y-m-d');
        }

        return Carbon::parse((string) $date, $timezone)->format('Y-m-d');
    }

    /**
     * Safely parse mixed time format to a Carbon instance anchored to $dateString.
     */
    private function parseTimeToCarbon(mixed $time, string $dateString, string $timezone): ?Carbon
    {
        if ($time === null || $time === '') {
            return null;
        }

        if ($time instanceof \DateTimeInterface) {
            return Carbon::createFromFormat('Y-m-d H:i:s', $dateString . ' ' . $time->format('H:i:s'), $timezone);
        }

        $str = trim((string) $time);
        if (preg_match('/^\d{4}-\d{2}-\d{2}\s+(\d{2}:\d{2}(?::\d{2})?)/', $str, $matches)) {
            $str = $matches[1];
        }

        if (preg_match('/^\d{2}:\d{2}$/', $str)) {
            $str .= ':00';
        }

        try {
            if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $str)) {
                return Carbon::createFromFormat('Y-m-d H:i:s', $dateString . ' ' . $str, $timezone);
            }

            $parsed = Carbon::parse($str, $timezone);

            return Carbon::createFromFormat('Y-m-d H:i:s', $dateString . ' ' . $parsed->format('H:i:s'), $timezone);
        } catch (\Throwable) {
            return null;
        }
    }


    /**
     * Store a camera or fallback-upload photo on private disk with server-side compression/resizing
     * and EXIF suspiciousness detection for gallery uploads.
     *
     * @param array<string, mixed> $data
     * @return array{path: string|null, mencurigakan: bool, catatan: string|null}
     */
    private function storePresensiPhoto(
        array $data,
        string $fileField,
        string $directory,
        CarbonInterface $waktuPresensi,
    ): array {
        $disk = (string) config('pkl.absensi.photo_disk', 'local');

        if (!empty($data['foto_base64']) && is_string($data['foto_base64'])) {
            $path = $this->saveBase64Photo($data['foto_base64'], $directory, $disk);

            return [
                'path' => $path,
                'mencurigakan' => false,
                'catatan' => null,
            ];
        }

        $file = $data[$fileField] ?? null;
        if (!$file instanceof UploadedFile) {
            return [
                'path' => null,
                'mencurigakan' => false,
                'catatan' => null,
            ];
        }

        if (!config('pkl.absensi.allow_gallery_upload', false)) {
            throw new \RuntimeException('Upload foto dari galeri tidak diizinkan. Silakan gunakan kamera langsung.');
        }

        $exifCheck = $this->checkUploadedPhotoExif($file, $waktuPresensi);
        $rawContent = file_get_contents($file->getRealPath());
        if ($rawContent === false) {
            throw new \RuntimeException('Gagal membaca file foto presensi.');
        }

        $compressedBytes = $this->compressAndResizeImage($rawContent);
        $filename = uniqid('absensi_', true) . '.jpg';
        $filePath = $directory . '/' . $filename;

        if (!Storage::disk($disk)->put($filePath, $compressedBytes)) {
            throw new \RuntimeException('Gagal menyimpan foto Presensi.');
        }

        return [
            'path' => $filePath,
            'mencurigakan' => $exifCheck['mencurigakan'],
            'catatan' => $exifCheck['catatan'],
        ];
    }

    /**
     * Inspect EXIF metadata on uploaded gallery photos.
     *
     * @return array{mencurigakan: bool, catatan: string|null}
     */
    private function checkUploadedPhotoExif(UploadedFile $file, CarbonInterface $waktuPresensi): array
    {
        if (!function_exists('exif_read_data')) {
            return [
                'mencurigakan' => true,
                'catatan' => 'Foto unggahan galeri tidak dapat diverifikasi EXIF-nya.',
            ];
        }

        $exif = @exif_read_data($file->getRealPath());
        if (!is_array($exif)) {
            return [
                'mencurigakan' => true,
                'catatan' => 'Foto unggahan tidak memiliki metadata EXIF.',
            ];
        }

        $exifDateStr = $exif['DateTimeOriginal'] ?? $exif['DateTimeDigitized'] ?? $exif['DateTime'] ?? null;
        if (!is_string($exifDateStr) || trim($exifDateStr) === '') {
            return [
                'mencurigakan' => true,
                'catatan' => 'Foto unggahan tidak memiliki tanggal pengambilan (EXIF).',
            ];
        }

        try {
            // Standard EXIF format: YYYY:MM:DD HH:MM:SS
            $normalized = preg_replace('/^(\d{4}):(\d{2}):(\d{2})/', '$1-$2-$3', $exifDateStr);
            $exifDate = Carbon::parse((string) $normalized, $waktuPresensi->getTimezone());
            if ($exifDate->toDateString() !== $waktuPresensi->toDateString()) {
                return [
                    'mencurigakan' => true,
                    'catatan' => 'Tanggal EXIF foto (' . $exifDate->toDateString() . ') tidak sesuai hari ini.',
                ];
            }
        } catch (\Throwable) {
            return [
                'mencurigakan' => true,
                'catatan' => 'Format tanggal EXIF foto tidak valid.',
            ];
        }

        return [
            'mencurigakan' => false,
            'catatan' => null,
        ];
    }

    private function deletePhoto(?string $path): void
    {
        if ($path === null) {
            return;
        }

        $disk = (string) config('pkl.absensi.photo_disk', 'local');
        Storage::disk($disk)->delete($path);
        if ($disk !== 'public') {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * Save a base64 encoded photo to private storage after resizing and compressing.
     */
    private function saveBase64Photo(string $base64Data, string $path = 'absensi', ?string $disk = null): string
    {
        $disk ??= (string) config('pkl.absensi.photo_disk', 'local');

        // Remove data:image/...;base64, prefix if present
        if (str_contains($base64Data, 'base64,')) {
            $base64Data = substr($base64Data, strpos($base64Data, 'base64,') + 7);
        }

        $imageData = base64_decode($base64Data, true);

        if ($imageData === false || @getimagesizefromstring($imageData) === false) {
            throw new \RuntimeException('Gagal mendekode foto.');
        }

        $maxBytes = (int) config('pkl.absensi.max_photo_size_kb', 5120) * 1024;
        if (strlen($imageData) > $maxBytes) {
            throw new \RuntimeException('Ukuran foto melebihi batas maksimal.');
        }

        $compressedBytes = $this->compressAndResizeImage($imageData);

        $filename = uniqid('absensi_', true) . '.jpg';
        $filePath = $path . '/' . $filename;

        if (!Storage::disk($disk)->put($filePath, $compressedBytes)) {
            throw new \RuntimeException('Gagal menyimpan foto Presensi.');
        }

        return $filePath;
    }

    /**
     * Resize image proportionally to max dimension and compress as JPEG.
     */
    private function compressAndResizeImage(string $rawImageBytes): string
    {
        if (!function_exists('imagecreatefromstring')) {
            return $rawImageBytes;
        }

        $src = @imagecreatefromstring($rawImageBytes);
        if ($src === false) {
            throw new \RuntimeException('Gagal memproses file gambar.');
        }

        $origWidth = imagesx($src);
        $origHeight = imagesy($src);
        $maxDim = max(320, (int) config('pkl.absensi.photo_max_dimension', 1280));
        $quality = max(30, min(95, (int) config('pkl.absensi.photo_quality', 80)));

        $targetWidth = $origWidth;
        $targetHeight = $origHeight;

        if ($origWidth > $maxDim || $origHeight > $maxDim) {
            if ($origWidth >= $origHeight) {
                $targetWidth = $maxDim;
                $targetHeight = max(1, (int) round($origHeight * ($maxDim / $origWidth)));
            } else {
                $targetHeight = $maxDim;
                $targetWidth = max(1, (int) round($origWidth * ($maxDim / $origHeight)));
            }
        }

        $dst = imagecreatetruecolor($targetWidth, $targetHeight);
        if ($dst === false) {
            imagedestroy($src);
            return $rawImageBytes;
        }

        // White background for transparent PNGs
        $white = imagecolorallocate($dst, 255, 255, 255);
        if ($white !== false) {
            imagefilledrectangle($dst, 0, 0, $targetWidth, $targetHeight, $white);
        }

        imagecopyresampled($dst, $src, 0, 0, 0, 0, $targetWidth, $targetHeight, $origWidth, $origHeight);

        ob_start();
        imagejpeg($dst, null, $quality);
        $output = ob_get_clean();

        imagedestroy($src);
        imagedestroy($dst);

        return is_string($output) && $output !== '' ? $output : $rawImageBytes;
    }

    /**
     * {@inheritDoc}
     */
    public function getHariWajibPKL(PenempatanPKL $penempatan, $startDate = null, $endDate = null): array
    {
        $timezone = $this->resolveTimezone();
        $formalMulai = $penempatan->tanggal_mulai ?? $penempatan->periodePKL?->tanggal_mulai;
        $formalSelesai = $penempatan->tanggal_selesai ?? $penempatan->periodePKL?->tanggal_selesai;

        if (!$formalMulai && !$startDate) {
            return [];
        }

        $effectiveMulai = $formalMulai
            ? Carbon::parse($this->normalizeDateToYmd($formalMulai, $timezone), $timezone)->startOfDay()
            : Carbon::parse($this->normalizeDateToYmd($startDate, $timezone), $timezone)->startOfDay();

        $effectiveSelesai = $formalSelesai
            ? Carbon::parse($this->normalizeDateToYmd($formalSelesai, $timezone), $timezone)->endOfDay()
            : ($endDate ? Carbon::parse($this->normalizeDateToYmd($endDate, $timezone), $timezone)->endOfDay() : (clone $effectiveMulai)->addMonths(3)->endOfDay());

        if ($startDate !== null) {
            $rangeStart = Carbon::parse($this->normalizeDateToYmd($startDate, $timezone), $timezone)->startOfDay();
            if ($rangeStart->gt($effectiveMulai)) {
                $effectiveMulai = $rangeStart;
            }
        }

        if ($endDate !== null) {
            $rangeEnd = Carbon::parse($this->normalizeDateToYmd($endDate, $timezone), $timezone)->endOfDay();
            if ($rangeEnd->lt($effectiveSelesai)) {
                $effectiveSelesai = $rangeEnd;
            }
        }

        if ($effectiveMulai->gt($effectiveSelesai)) {
            return [];
        }

        $dudi = $penempatan->dudi;
        $holidays = $this->getHolidayDateMap($effectiveMulai->format('Y-m-d'), $effectiveSelesai->format('Y-m-d'));
        $cur = clone $effectiveMulai;
        $wajibDates = [];

        while ($cur->lte($effectiveSelesai)) {
            $dStr = $cur->format('Y-m-d');
            $isHoliday = isset($holidays[$dStr]);
            $isOp = !$isHoliday && ($dudi ? $dudi->isHariOperasionalOnDate($cur) : $cur->isWeekday());
            if ($isOp) {
                $wajibDates[] = $dStr;
            }
            $cur->addDay();
        }

        return $wajibDates;
    }

    // ============================================================
    // SINGLE SOURCE OF TRUTH (SSOT) PERHITUNGAN ABSENSI
    // ============================================================
    // Perhitungan absensi dipusatkan pada service ini agar
    // seluruh fitur menggunakan sumber perhitungan yang konsisten,
    // seperti rekap bulanan, laporan PKL, dan penilaian.
    //
    // Alur Kerja:
    // 1. Menentukan rentang tanggal efektif PKL berdasarkan hari operasional DUDI.
    // 2. Mengambil record absensi riil (hadir, terlambat, sangat terlambat).
    // 3. Mengambil data pengajuan ketidakhadiran yang disetujui DUDI (izin, sakit).
    // 4. Hari kerja yang terlewat tanpa check-in/pengajuan dihitung sebagai 'bolos/alpha'.
    // ============================================================

    /**
     * {@inheritDoc}
     */
    public function calculateAttendance(PenempatanPKL|int $penempatan, $startDate = null, $endDate = null): array
    {

        $emptyRekap = [
            'total_hari' => 0,
            'hari_berjalan' => 0,
            'hadir' => [],
            'terlambat' => [],
            'sangat_terlambat' => [],
            'izin' => [],
            'sakit' => [],
            'alpha' => [],
            'bolos' => [],
            'by_date' => [],
            'status' => 'periode_tidak_valid',
            'summary' => [
                'hadir' => 0,
                'terlambat' => 0,
                'sangat_terlambat' => 0,
                'izin' => 0,
                'sakit' => 0,
                'alfa' => 0,
                'alpha' => 0,
                'total_hadir' => 0,
                'total_hari' => 0,
                'total_hari_wajib' => 0,
                'hari_berjalan' => 0,
                'hari_libur_dikecualikan' => 0,
                'hadir_pct' => 0.0,
                'sakit_pct' => 0.0,
                'izin_pct' => 0.0,
                'alpha_pct' => 0.0,
            ],
        ];

        if (!$penempatan instanceof PenempatanPKL) {
            $penempatan = PenempatanPKL::with(['dudi.operationalHours', 'periodePKL', 'shift', 'siswa.kelas.jurusan', 'guru'])->find($penempatan);
        } else {
            $penempatan->loadMissing(['dudi.operationalHours', 'periodePKL', 'shift']);
        }

        if (!$penempatan || $penempatan->status === 'dibatalkan') {
            return $emptyRekap;
        }

        $timezone = $this->resolveTimezone();
        $today = Carbon::today($timezone);
        $yesterday = (clone $today)->subDay();

        $formalMulai = $penempatan->tanggal_mulai ?? $penempatan->periodePKL?->tanggal_mulai;
        $formalSelesai = $penempatan->tanggal_selesai ?? $penempatan->periodePKL?->tanggal_selesai;

        $absensiQuery = Absensi::where('penempatan_pkl_id', $penempatan->id)
            ->with(['shift'])
            ->orderBy('tanggal', 'asc')
            ->orderBy('id', 'asc');

        if ($startDate !== null) {
            $absensiQuery->whereDate('tanggal', '>=', $this->normalizeDateToYmd($startDate, $timezone));
        }
        if ($endDate !== null) {
            $absensiQuery->whereDate('tanggal', '<=', $this->normalizeDateToYmd($endDate, $timezone));
        }

        $absensis = $this->indexAttendanceByDate($absensiQuery->get(), $timezone);

        $pengajuanQuery = \App\Models\PengajuanKetidakhadiran::where('penempatan_pkl_id', $penempatan->id)
            ->where('status', 'disetujui');

        if ($startDate !== null) {
            $pengajuanQuery->whereDate('tanggal', '>=', $this->normalizeDateToYmd($startDate, $timezone));
        }
        if ($endDate !== null) {
            $pengajuanQuery->whereDate('tanggal', '<=', $this->normalizeDateToYmd($endDate, $timezone));
        }

        $pengajuan = $pengajuanQuery->get()->keyBy(function ($item) {
            return $item->tanggal ? $item->tanggal->format('Y-m-d') : '';
        });

        // Determine effective overall start and end dates
        $earliestAbsensi = $absensis->keys()->filter()->min();
        $latestAbsensi = $absensis->keys()->filter()->max();
        $formalMulaiStr = $formalMulai ? $this->normalizeDateToYmd($formalMulai, $timezone) : null;
        $formalSelesaiStr = $formalSelesai ? $this->normalizeDateToYmd($formalSelesai, $timezone) : null;

        if ($earliestAbsensi !== null) {
            $earliestCarbon = Carbon::parse($earliestAbsensi, $timezone)->startOfDay();
            if ($formalMulaiStr === null || Carbon::parse($formalMulaiStr, $timezone)->gt($today) || $earliestCarbon->lt(Carbon::parse($formalMulaiStr, $timezone))) {
                $effectiveMulai = $earliestCarbon;
            } else {
                $effectiveMulai = Carbon::parse($formalMulaiStr, $timezone)->startOfDay();
            }
        } else {
            $effectiveMulai = $formalMulaiStr !== null ? Carbon::parse($formalMulaiStr, $timezone)->startOfDay() : clone $today;
        }

        if ($latestAbsensi !== null) {
            $latestCarbon = Carbon::parse($latestAbsensi, $timezone)->endOfDay();
            if ($formalSelesaiStr !== null && $latestCarbon->gt(Carbon::parse($formalSelesaiStr, $timezone))) {
                $effectiveSelesai = $latestCarbon;
            } else {
                $effectiveSelesai = $formalSelesaiStr !== null ? Carbon::parse($formalSelesaiStr, $timezone)->endOfDay() : (clone $effectiveMulai)->addMonths(3)->endOfDay();
            }
        } else {
            $effectiveSelesai = $formalSelesaiStr !== null ? Carbon::parse($formalSelesaiStr, $timezone)->endOfDay() : (clone $effectiveMulai)->addMonths(3)->endOfDay();
        }

        // Window clamping based on optional $startDate and $endDate
        $windowStart = clone $effectiveMulai;
        if ($startDate !== null) {
            $filterStart = Carbon::parse($this->normalizeDateToYmd($startDate, $timezone), $timezone)->startOfDay();
            if ($filterStart->gt($windowStart)) {
                $windowStart = $filterStart;
            }
        }

        $windowEnd = clone $effectiveSelesai;
        if ($endDate !== null) {
            $filterEnd = Carbon::parse($this->normalizeDateToYmd($endDate, $timezone), $timezone)->endOfDay();
            if ($filterEnd->lt($windowEnd)) {
                $windowEnd = $filterEnd;
            }
        }

        $dudi = $penempatan->dudi;
        $holidays = $windowStart->lte($windowEnd)
            ? $this->getHolidayDateMap($windowStart->format('Y-m-d'), $windowEnd->format('Y-m-d'))
            : [];

        // Only TERVERIFIKASI reconciliations affect official attendance & scoring (never unverified!)
        $reconciledLiburDates = [];
        if ($windowStart->lte($windowEnd)) {
            $reconciledRows = \App\Models\AbsensiReconciliation::query()
                ->where('penempatan_pkl_id', $penempatan->id)
                ->where('status_verifikasi', \App\Models\AbsensiReconciliation::STATUS_TERVERIFIKASI)
                ->where('proposed_action', \App\Models\AbsensiReconciliation::ACTION_TANDAI_LIBUR)
                ->whereDate('tanggal', '>=', $windowStart->format('Y-m-d'))
                ->whereDate('tanggal', '<=', $windowEnd->format('Y-m-d'))
                ->pluck('tanggal');

            foreach ($reconciledRows as $rDate) {
                $reconciledLiburDates[$this->normalizeDateToYmd($rDate, $timezone)] = true;
            }
        }

        $hadirList = [];
        $terlambatList = [];
        $sangatTerlambatList = [];
        $izinList = [];
        $sakitList = [];
        $alphaList = [];
        $bolosDates = [];
        $byDate = [];

        $onlyValidated = (bool) config('pkl.rekap.only_validated', false);

        // 1. First, process all actual recorded attendance in the database within window
        foreach ($absensis as $dateStr => $ab) {
            if ($dateStr === '') {
                continue;
            }
            $abDate = Carbon::parse($dateStr, $timezone);
            if ($abDate->lt($windowStart) || $abDate->gt($windowEnd)) {
                continue;
            }

            $ab->setRelation('penempatanPKL', $penempatan);

            $resolved = $this->resolvePhysicalAttendanceStatus($ab, $penempatan, $timezone);
            $normalizedStatus = $resolved['status'];
            $isSangatTerlambat = $resolved['is_sangat_terlambat'];

            $isRejected = $ab->status_validasi === StatusValidasi::DITOLAK->value;
            $isValidated = !$isRejected && (!$onlyValidated || ($ab->status_validasi === StatusValidasi::DISETUJUI->value));

            if ($normalizedStatus === AbsensiStatus::HADIR->value) {
                if ($isValidated) {
                    $hadirList[] = $ab;
                    $byDate[$dateStr] = [
                        'date' => $dateStr,
                        'status' => 'hadir',
                        'status_label' => 'Hadir',
                        'absensi' => $ab,
                        'pengajuan' => null,
                        'is_virtual' => false,
                    ];
                } else {
                    if ($isRejected && $pengajuan->has($dateStr)) {
                        continue;
                    }
                    $byDate[$dateStr] = [
                        'date' => $dateStr,
                        'status' => $isRejected ? 'ditolak' : 'menunggu_validasi',
                        'status_label' => $isRejected ? 'Ditolak' : 'Menunggu Validasi',
                        'absensi' => $ab,
                        'pengajuan' => null,
                        'is_virtual' => false,
                    ];
                }
            } elseif ($normalizedStatus === AbsensiStatus::TERLAMBAT->value) {
                if ($isValidated) {
                    if ($isSangatTerlambat) {
                        $sangatTerlambatList[] = $ab;
                    } else {
                        $terlambatList[] = $ab;
                    }
                    $byDate[$dateStr] = [
                        'date' => $dateStr,
                        'status' => 'terlambat',
                        'status_label' => 'Terlambat',
                        'absensi' => $ab,
                        'pengajuan' => null,
                        'is_virtual' => false,
                        'is_sangat_terlambat' => $isSangatTerlambat,
                    ];
                } else {
                    if ($isRejected && $pengajuan->has($dateStr)) {
                        continue;
                    }
                    $byDate[$dateStr] = [
                        'date' => $dateStr,
                        'status' => $isRejected ? 'ditolak' : 'menunggu_validasi',
                        'status_label' => $isRejected ? 'Ditolak' : 'Menunggu Validasi',
                        'absensi' => $ab,
                        'pengajuan' => null,
                        'is_virtual' => false,
                    ];
                }
            } elseif ($normalizedStatus === AbsensiStatus::IZIN->value) {
                $izinList[] = $ab;
                $byDate[$dateStr] = [
                    'date' => $dateStr,
                    'status' => 'izin',
                    'status_label' => 'Izin',
                    'absensi' => $ab,
                    'pengajuan' => null,
                    'is_virtual' => false,
                ];
            } elseif ($normalizedStatus === AbsensiStatus::SAKIT->value) {
                $sakitList[] = $ab;
                $byDate[$dateStr] = [
                    'date' => $dateStr,
                    'status' => 'sakit',
                    'status_label' => 'Sakit',
                    'absensi' => $ab,
                    'pengajuan' => null,
                    'is_virtual' => false,
                ];
            } elseif ($normalizedStatus === AbsensiStatus::ALPHA->value) {
                // Approved ketidakhadiran (Izin/Sakit) ALWAYS takes precedence over stale alpha/alfa rows
                // (e.g. when MarkAlfaAbsensi created an alpha row before DUDI approved a late leave request).
                if ($pengajuan->has($dateStr)) {
                    continue;
                }

                // If the date is now a holiday/non-operational/before effective_from or reconciled as Libur, exclude stale auto-alfa
                $isHolidayDate = isset($holidays[$dateStr]) || isset($reconciledLiburDates[$dateStr]);
                $isOpDate = !$isHolidayDate && ($dudi ? $dudi->isHariOperasionalOnDate($abDate) : $abDate->isWeekday());
                if (!$isOpDate) {
                    $byDate[$dateStr] = [
                        'date' => $dateStr,
                        'status' => 'libur',
                        'status_label' => 'Libur / Dikecualikan',
                        'absensi' => $ab,
                        'pengajuan' => null,
                        'is_virtual' => false,
                    ];
                    continue;
                }

                $alphaList[] = $ab;
                if (!in_array($dateStr, $bolosDates, true)) {
                    $bolosDates[] = $dateStr;
                }
                $byDate[$dateStr] = [
                    'date' => $dateStr,
                    'status' => 'alpha',
                    'status_label' => 'Alfa',
                    'absensi' => $ab,
                    'pengajuan' => null,
                    'is_virtual' => false,
                ];
            }
        }

        // 2. Identify unrecorded past operational days (Concluded days only: <= min(yesterday, windowEnd))
        if ($windowStart->lte($windowEnd)) {
            $pastLimit = $yesterday->lt($windowEnd) ? clone $yesterday : clone $windowEnd;

            if ($windowStart->lte($pastLimit)) {
                $cur = clone $windowStart;
                while ($cur->lte($pastLimit)) {
                    $dStr = $cur->format('Y-m-d');
                    $isHoliday = isset($holidays[$dStr]) || isset($reconciledLiburDates[$dStr]);
                    $isOp = !$isHoliday && ($dudi ? $dudi->isHariOperasionalOnDate($cur) : $cur->isWeekday());

                    if ($isOp && !isset($byDate[$dStr])) {
                        if ($pengajuan->has($dStr)) {
                            $p = $pengajuan->get($dStr);
                            $jenis = $p->jenis === 'sakit' ? 'sakit' : 'izin';

                            $virtualLeave = new Absensi([
                                'penempatan_pkl_id' => $penempatan->id,
                                'tanggal' => $dStr,
                                'status' => $jenis,
                                'jam_masuk' => null,
                                'jam_keluar' => null,
                                'keterangan' => 'Pengajuan Disetujui: ' . ($p->alasan ?? $p->keterangan ?? ucfirst($jenis)),
                            ]);
                            $virtualLeave->setRelation('penempatanPKL', $penempatan);

                            if ($jenis === 'sakit') {
                                $sakitList[] = $virtualLeave;
                            } else {
                                $izinList[] = $virtualLeave;
                            }

                            $byDate[$dStr] = [
                                'date' => $dStr,
                                'status' => $jenis,
                                'status_label' => ucfirst($jenis),
                                'absensi' => $virtualLeave,
                                'pengajuan' => $p,
                                'is_virtual' => true,
                            ];
                        } else {
                            // Concluded operational day without check-in or approved leave => ALFA / BOLOS
                            $virtualAlfa = new Absensi([
                                'penempatan_pkl_id' => $penempatan->id,
                                'tanggal' => $dStr,
                                'status' => 'alpha',
                                'jam_masuk' => null,
                                'jam_keluar' => null,
                                'keterangan' => 'Tanpa Keterangan (Alfa)',
                            ]);
                            $virtualAlfa->setRelation('penempatanPKL', $penempatan);

                            $alphaList[] = $virtualAlfa;
                            if (!in_array($dStr, $bolosDates, true)) {
                                $bolosDates[] = $dStr;
                            }

                            $byDate[$dStr] = [
                                'date' => $dStr,
                                'status' => 'alpha',
                                'status_label' => 'Alfa',
                                'absensi' => $virtualAlfa,
                                'pengajuan' => null,
                                'is_virtual' => true,
                            ];
                        }
                    }
                    $cur->addDay();
                }
            }
        }

        // 3. Process approved leaves that fall on ongoing or future operational days in window
        foreach ($pengajuan as $dStr => $p) {
            if (!isset($byDate[$dStr])) {
                $pDate = Carbon::parse($dStr, $timezone);
                if ($pDate->gte($windowStart) && $pDate->lte($windowEnd)) {
                    $jenis = $p->jenis === 'sakit' ? 'sakit' : 'izin';
                    $virtualLeave = new Absensi([
                        'penempatan_pkl_id' => $penempatan->id,
                        'tanggal' => $dStr,
                        'status' => $jenis,
                        'jam_masuk' => null,
                        'jam_keluar' => null,
                        'keterangan' => 'Pengajuan Disetujui: ' . ($p->alasan ?? $p->keterangan ?? ucfirst($jenis)),
                    ]);
                    $virtualLeave->setRelation('penempatanPKL', $penempatan);

                    if ($jenis === 'sakit') {
                        $sakitList[] = $virtualLeave;
                    } else {
                        $izinList[] = $virtualLeave;
                    }

                    $byDate[$dStr] = [
                        'date' => $dStr,
                        'status' => $jenis,
                        'status_label' => ucfirst($jenis),
                        'absensi' => $virtualLeave,
                        'pengajuan' => $p,
                        'is_virtual' => true,
                    ];
                }
            }
        }

        // 4. Calculate total operational days in window & elapsed days
        $totalHariWajib = 0;
        $hariBerjalan = 0;
        $hariLiburDikecualikanCount = 0;

        if ($windowStart->lte($windowEnd)) {
            $cur = clone $windowStart;
            while ($cur->lte($windowEnd)) {
                $dStr = $cur->format('Y-m-d');
                $isHoliday = isset($holidays[$dStr]) || isset($reconciledLiburDates[$dStr]);
                $isOp = !$isHoliday && ($dudi ? $dudi->isHariOperasionalOnDate($cur) : $cur->isWeekday());
                if ($isOp) {
                    $totalHariWajib++;
                    if ($cur->lte($today)) {
                        $hariBerjalan++;
                    }
                } else {
                    $hariLiburDikecualikanCount++;
                }
                $cur->addDay();
            }
        }

        sort($bolosDates);

        $hadirCount = count($hadirList);
        $terlambatRegulerCount = count($terlambatList);
        $sangatTerlambatCount = count($sangatTerlambatList);
        $totalTerlambatCount = $terlambatRegulerCount + $sangatTerlambatCount;
        $izinCount = count($izinList);
        $sakitCount = count($sakitList);
        $alphaCount = count($bolosDates);
        $totalKehadiran = $hadirCount + $totalTerlambatCount;
        $totalEvaluated = $totalKehadiran + $izinCount + $sakitCount + $alphaCount;

        return [
            'status' => 'valid',
            'summary' => [
                'hadir' => $hadirCount,
                'terlambat' => $totalTerlambatCount,
                'terlambat_reguler' => $terlambatRegulerCount,
                'sangat_terlambat' => $sangatTerlambatCount,
                'izin' => $izinCount,
                'sakit' => $sakitCount,
                'alfa' => $alphaCount,
                'alpha' => $alphaCount,
                'total_hadir' => $totalKehadiran,
                'total_hari' => $totalEvaluated,
                'total_hari_wajib' => $totalHariWajib,
                'hari_berjalan' => $hariBerjalan,
                'hari_libur_dikecualikan' => $hariLiburDikecualikanCount,
                'hadir_pct' => $totalEvaluated > 0 ? round(($totalKehadiran / $totalEvaluated) * 100, 1) : 0.0,
                'sakit_pct' => $totalEvaluated > 0 ? round(($sakitCount / $totalEvaluated) * 100, 1) : 0.0,
                'izin_pct' => $totalEvaluated > 0 ? round(($izinCount / $totalEvaluated) * 100, 1) : 0.0,
                'alpha_pct' => $totalEvaluated > 0 ? round(($alphaCount / $totalEvaluated) * 100, 1) : 0.0,
            ],
            'by_date' => $byDate,
            'hadir' => $hadirList,
            'terlambat' => $terlambatList,
            'sangat_terlambat' => $sangatTerlambatList,
            'izin' => $izinList,
            'sakit' => $sakitList,
            'alpha' => $alphaList,
            'bolos' => $bolosDates,
            'total_hari' => $totalHariWajib,
            'hari_berjalan' => $hariBerjalan,
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function getRekapPresensi(int $penempatanPklId): array
    {
        return $this->calculateAttendance($penempatanPklId);
    }

    /**
     * {@inheritDoc}
     */
    public function getRekapAbsensiData(int $penempatanPklId): array
    {
        $res = $this->calculateAttendance($penempatanPklId);
        if ($res['status'] !== 'valid') {
            return [
                'hadir' => 0,
                'terlambat' => 0,
                'sangat_terlambat' => 0,
                'sakit' => 0,
                'izin' => 0,
                'alpha' => 0,
                'total_hadir' => 0,
                'total_hari' => 0,
                'hari_berjalan' => 0,
                'total_hari_pkl' => 0,
                'periode_valid' => false,
                'hadir_pct' => 0.0,
                'sakit_pct' => 0.0,
                'izin_pct' => 0.0,
                'alpha_pct' => 0.0,
            ];
        }

        $s = $res['summary'];
        return [
            'hadir' => $s['hadir'],
            'terlambat' => $s['terlambat_reguler'] ?? $s['terlambat'],
            'sangat_terlambat' => $s['sangat_terlambat'],
            'total_terlambat' => $s['terlambat'],
            'sakit' => $s['sakit'],
            'izin' => $s['izin'],
            'alpha' => $s['alpha'],
            'total_hadir' => $s['total_hadir'],
            'total_hari' => $s['total_hari'],
            'hari_berjalan' => $s['hari_berjalan'],
            'total_hari_pkl' => $s['total_hari_wajib'],
            'periode_valid' => true,
            'hadir_pct' => $s['hadir_pct'],
            'sakit_pct' => $s['sakit_pct'],
            'izin_pct' => $s['izin_pct'],
            'alpha_pct' => $s['alpha_pct'],
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function getRekapAbsensiBulanan(PenempatanPKL|int $penempatan, int $month, int $year): array
    {
        $timezone = $this->resolveTimezone();
        if ($month < 1 || $month > 12) {
            $month = (int) Carbon::now($timezone)->month;
        }
        if ($year < 2000 || $year > 2100) {
            $year = (int) Carbon::now($timezone)->year;
        }

        $startDate = Carbon::createFromDate($year, $month, 1, $timezone)->startOfMonth()->format('Y-m-d');
        $endDate = Carbon::createFromDate($year, $month, 1, $timezone)->endOfMonth()->format('Y-m-d');

        return $this->calculateAttendance($penempatan, $startDate, $endDate);
    }

    /**
     * Index physical attendance records by normalized Y-m-d date, preferring actual
     * check-in / non-alpha rows if multiple rows exist on the same date.
     *
     * @param \Illuminate\Support\Collection<int, Absensi> $rows
     * @return \Illuminate\Support\Collection<string, Absensi>
     */
    private function indexAttendanceByDate(\Illuminate\Support\Collection $rows, string $timezone): \Illuminate\Support\Collection
    {
        $byDate = [];

        foreach ($rows as $row) {
            if (!$row->tanggal) {
                continue;
            }
            $dateStr = $this->normalizeDateToYmd($row->tanggal, $timezone);
            if (!isset($byDate[$dateStr])) {
                $byDate[$dateStr] = $row;
                continue;
            }

            if ($this->attendanceRowPriority($row) >= $this->attendanceRowPriority($byDate[$dateStr])) {
                $byDate[$dateStr] = $row;
            }
        }

        return collect($byDate);
    }

    private function attendanceRowPriority(Absensi $row): int
    {
        $status = strtolower(trim((string) $row->status));

        if ($row->jam_masuk !== null) {
            return 3;
        }
        if ($status !== '' && !in_array($status, ['alpha', 'alfa'], true)) {
            return 2;
        }

        return 1;
    }

    /**
     * Normalize stored physical status so casing variants or rows with actual check-in times
     * are never miscategorized as Alfa.
     *
     * @return array{status: string, is_sangat_terlambat: bool}
     */
    private function resolvePhysicalAttendanceStatus(Absensi $ab, PenempatanPKL $penempatan, string $timezone): array
    {
        $raw = strtolower(trim((string) $ab->status));

        $mapped = match ($raw) {
            'hadir', 'tepat_waktu', 'tepat waktu' => AbsensiStatus::HADIR->value,
            'terlambat', 'sangat_terlambat', 'sangat terlambat' => AbsensiStatus::TERLAMBAT->value,
            'izin' => AbsensiStatus::IZIN->value,
            'sakit' => AbsensiStatus::SAKIT->value,
            'alpha', 'alfa' => AbsensiStatus::ALPHA->value,
            default => '',
        };

        // Never let empty/unrecognized status rows with an actual jam_masuk check-in fall through to Virtual Alfa
        if ($ab->jam_masuk !== null && $mapped === '') {
            $waktuMasuk = $ab->jam_masuk instanceof \DateTimeInterface
                ? Carbon::instance($ab->jam_masuk)->timezone($timezone)
                : Carbon::parse($this->normalizeDateToYmd($ab->tanggal, $timezone) . ' ' . (string) $ab->jam_masuk, $timezone);

            $schedule = $this->resolveScheduleTimes($penempatan->dudi, $ab->shift ?? $penempatan->shift, $waktuMasuk);
            [$derivedStatus, $derivedKet] = $this->determineCheckInStatus(
                $waktuMasuk,
                $schedule['jam_masuk'],
                $schedule['batas_terlambat'],
                $schedule['batas_sangat_terlambat'],
            );

            return [
                'status' => $derivedStatus,
                'is_sangat_terlambat' => $derivedKet === self::SANGAT_TERLAMBAT,
            ];
        }

        if ($mapped === '') {
            $mapped = AbsensiStatus::ALPHA->value;
        }

        $isSangatTerlambat = $mapped === AbsensiStatus::TERLAMBAT->value
            && (in_array($raw, ['sangat_terlambat', 'sangat terlambat'], true)
                || stripos((string) ($ab->keterangan ?? ''), 'Sangat Terlambat') !== false);

        return [
            'status' => $mapped,
            'is_sangat_terlambat' => $isSangatTerlambat,
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function getLaporanAbsensiData(array $filters): array
    {
        $timezone = $this->resolveTimezone();
        $today = Carbon::today($timezone);
        $yesterday = (clone $today)->subDay();
        $holidays = $this->getHolidayDateMap();
        $onlyValidated = (bool) config('pkl.rekap.only_validated', false);

        $penempatanQuery = PenempatanPKL::query()
            ->with([
                'siswa.kelas.jurusan',
                'guru',
                'dudi',
                'periodePKL',
            ])
            ->where('status', '!=', 'dibatalkan');

        if (!empty($filters['guru_id'])) {
            $penempatanQuery->where('guru_id', $filters['guru_id']);
        }
        if (!empty($filters['siswa_id'])) {
            $penempatanQuery->where('siswa_id', $filters['siswa_id']);
        }
        if (!empty($filters['dudi_id'])) {
            $penempatanQuery->where('dudi_id', $filters['dudi_id']);
        }
        $periodeFilter = $filters['periode_id'] ?? $filters['periode_pkl_id'] ?? null;
        if (!empty($periodeFilter)) {
            $penempatanQuery->where('periode_pkl_id', $periodeFilter);
        }
        if (!empty($filters['jurusan_id'])) {
            $penempatanQuery->whereHas('siswa.kelas', function ($q) use ($filters) {
                $q->where('jurusan_id', $filters['jurusan_id']);
            });
        }
        if (!empty($filters['kelas_id'])) {
            $penempatanQuery->whereHas('siswa', function ($q) use ($filters) {
                $q->where('class_id', $filters['kelas_id']);
            });
        }

        $penempatans = $penempatanQuery->get();
        if ($penempatans->isEmpty()) {
            return [
                'records' => collect([]),
                'stats' => [
                    'total_siswa' => 0,
                    'total_absensi' => 0,
                    'total_records' => 0,
                    'hadir' => 0,
                    'total_hadir' => 0,
                    'terlambat' => 0,
                    'total_terlambat' => 0,
                    'izin' => 0,
                    'total_izin' => 0,
                    'sakit' => 0,
                    'total_sakit' => 0,
                    'alpha' => 0,
                    'alfa' => 0,
                    'total_alfa' => 0,
                ],
            ];
        }

        $penempatanIds = $penempatans->pluck('id')->all();

        // 1 query for all physical absensis in filter date range
        $absensiQuery = Absensi::whereIn('penempatan_pkl_id', $penempatanIds)
            ->with(['penempatanPKL.siswa.kelas.jurusan', 'penempatanPKL.guru', 'penempatanPKL.dudi', 'penempatanPKL.periodePKL']);

        if (!empty($filters['tanggal_mulai'])) {
            $absensiQuery->whereDate('tanggal', '>=', $filters['tanggal_mulai']);
        }
        if (!empty($filters['tanggal_akhir'])) {
            $absensiQuery->whereDate('tanggal', '<=', $filters['tanggal_akhir']);
        }

        $allPhysical = $absensiQuery->get()->groupBy('penempatan_pkl_id');

        // 1 query for all approved leaves in filter date range
        $pengajuanQuery = \App\Models\PengajuanKetidakhadiran::whereIn('penempatan_pkl_id', $penempatanIds)
            ->where('status', 'disetujui');

        if (!empty($filters['tanggal_mulai'])) {
            $pengajuanQuery->whereDate('tanggal', '>=', $filters['tanggal_mulai']);
        }
        if (!empty($filters['tanggal_akhir'])) {
            $pengajuanQuery->whereDate('tanggal', '<=', $filters['tanggal_akhir']);
        }

        $allLeaves = $pengajuanQuery->get()->groupBy('penempatan_pkl_id');

        $filterStart = !empty($filters['tanggal_mulai']) ? Carbon::parse($filters['tanggal_mulai'], $timezone)->startOfDay() : null;
        $filterEnd = !empty($filters['tanggal_akhir']) ? Carbon::parse($filters['tanggal_akhir'], $timezone)->endOfDay() : null;

        $allRecords = collect([]);

        foreach ($penempatans as $penempatan) {
            $pId = $penempatan->id;
            $pPhysical = $allPhysical->get($pId, collect())->keyBy(fn ($a) => $a->tanggal?->format('Y-m-d') ?? '');
            $pLeaves = $allLeaves->get($pId, collect())->keyBy(fn ($l) => $l->tanggal?->format('Y-m-d') ?? '');

            $formalMulai = $penempatan->tanggal_mulai ?? $penempatan->periodePKL?->tanggal_mulai;
            $formalSelesai = $penempatan->tanggal_selesai ?? $penempatan->periodePKL?->tanggal_selesai;

            if (!$formalMulai && !$filterStart) {
                foreach ($pPhysical as $item) {
                    $item->setRelation('penempatanPKL', $penempatan);
                    $allRecords->push($item);
                }
                continue;
            }

            $effectiveMulai = $formalMulai ? Carbon::parse($this->normalizeDateToYmd($formalMulai, $timezone), $timezone)->startOfDay() : (clone $filterStart);
            $effectiveSelesai = $formalSelesai ? Carbon::parse($this->normalizeDateToYmd($formalSelesai, $timezone), $timezone)->endOfDay() : ($filterEnd ? (clone $filterEnd) : (clone $effectiveMulai)->addMonths(3)->endOfDay());

            $windowStart = $filterStart && $filterStart->gt($effectiveMulai) ? (clone $filterStart) : (clone $effectiveMulai);
            $windowEnd = $filterEnd && $filterEnd->lt($effectiveSelesai) ? (clone $filterEnd) : (clone $effectiveSelesai);

            $studentDateRecords = [];

            // 1. Physical records (exclude stale alpha or rejected rows if an approved leave exists for that date)
            foreach ($pPhysical as $dStr => $ab) {
                $isStaleAlpha = $ab->status === AbsensiStatus::ALPHA->value || strtolower((string) $ab->status) === 'alfa';
                $isRejected = $ab->status_validasi === StatusValidasi::DITOLAK->value;
                if (($isStaleAlpha || $isRejected) && $pLeaves->has($dStr)) {
                    continue;
                }
                $ab->setRelation('penempatanPKL', $penempatan);
                $studentDateRecords[$dStr] = $ab;
            }

            // 2. Concluded past operational days without records
            $pastLimit = $yesterday->lt($windowEnd) ? clone $yesterday : clone $windowEnd;
            if ($windowStart->lte($pastLimit)) {
                $cur = clone $windowStart;
                $dudi = $penempatan->dudi;
                while ($cur->lte($pastLimit)) {
                    $dStr = $cur->format('Y-m-d');
                    $isHoliday = isset($holidays[$dStr]) || isset($reconciledLiburDates[$dStr]);
                    $isOp = !$isHoliday && ($dudi ? $dudi->isHariOperasionalOnDate($cur) : $cur->isWeekday());
                    if ($isOp) {
                        if (!isset($studentDateRecords[$dStr])) {
                            if ($pLeaves->has($dStr)) {
                                $leave = $pLeaves->get($dStr);
                                $virtualLeave = new Absensi([
                                    'penempatan_pkl_id' => $penempatan->id,
                                    'tanggal' => $dStr,
                                    'status' => $leave->jenis,
                                    'jam_masuk' => null,
                                    'jam_keluar' => null,
                                    'keterangan' => 'Pengajuan Disetujui: ' . ($leave->alasan ?? $leave->keterangan ?? ucfirst($leave->jenis)),
                                ]);
                                $virtualLeave->setRelation('penempatanPKL', $penempatan);
                                $studentDateRecords[$dStr] = $virtualLeave;
                            } else {
                                $virtualAlfa = new Absensi([
                                    'penempatan_pkl_id' => $penempatan->id,
                                    'tanggal' => $dStr,
                                    'status' => 'alpha',
                                    'jam_masuk' => null,
                                    'jam_keluar' => null,
                                    'keterangan' => 'Tanpa Keterangan (Alfa)',
                                ]);
                                $virtualAlfa->setRelation('penempatanPKL', $penempatan);
                                $studentDateRecords[$dStr] = $virtualAlfa;
                            }
                        }
                    }
                    $cur->addDay();
                }
            }

            // 3. Approved leaves on ongoing or future days in window
            foreach ($pLeaves as $dStr => $leave) {
                if (!isset($studentDateRecords[$dStr])) {
                    $leaveDate = Carbon::parse($dStr, $timezone);
                    if ($leaveDate->gte($windowStart) && $leaveDate->lte($windowEnd)) {
                        $virtualLeave = new Absensi([
                            'penempatan_pkl_id' => $penempatan->id,
                            'tanggal' => $dStr,
                            'status' => $leave->jenis,
                            'jam_masuk' => null,
                            'jam_keluar' => null,
                            'keterangan' => 'Pengajuan Disetujui: ' . ($leave->alasan ?? $leave->keterangan ?? ucfirst($leave->jenis)),
                        ]);
                        $virtualLeave->setRelation('penempatanPKL', $penempatan);
                        $studentDateRecords[$dStr] = $virtualLeave;
                    }
                }
            }

            foreach ($studentDateRecords as $item) {
                $allRecords->push($item);
            }
        }

        // Summary stats before status filter
        $hadirCount = $allRecords->filter(fn ($r) => $r->status === 'hadir' && ($r->status_validasi !== StatusValidasi::DITOLAK->value) && (!$onlyValidated || $r->status_validasi === StatusValidasi::DISETUJUI->value))->count();
        $terlambatCount = $allRecords->filter(fn ($r) => $r->status === 'terlambat' && ($r->status_validasi !== StatusValidasi::DITOLAK->value) && (!$onlyValidated || $r->status_validasi === StatusValidasi::DISETUJUI->value))->count();
        $izinCount = $allRecords->where('status', 'izin')->count();
        $sakitCount = $allRecords->where('status', 'sakit')->count();
        $alphaCount = $allRecords->filter(fn ($r) => in_array($r->status, ['alpha', 'alfa'], true))->count();
        $totalRecords = $allRecords->count();

        $stats = [
            'total_siswa' => $allRecords->pluck('penempatan_pkl_id')->unique()->count(),
            'total_absensi' => $totalRecords,
            'total_records' => $totalRecords,
            'hadir' => $hadirCount,
            'total_hadir' => $hadirCount,
            'terlambat' => $terlambatCount,
            'total_terlambat' => $terlambatCount,
            'izin' => $izinCount,
            'total_izin' => $izinCount,
            'sakit' => $sakitCount,
            'total_sakit' => $sakitCount,
            'alpha' => $alphaCount,
            'alfa' => $alphaCount,
            'total_alfa' => $alphaCount,
        ];

        // Apply status filter if requested
        if (!empty($filters['status'])) {
            $targetStatus = strtolower((string) $filters['status']);
            $allRecords = $allRecords->filter(function ($item) use ($targetStatus) {
                $s = strtolower((string) $item->status);
                if (in_array($targetStatus, ['alpha', 'alfa'], true)) {
                    return in_array($s, ['alpha', 'alfa'], true);
                }
                return $s === $targetStatus;
            });
        }

        // Sort by tanggal desc, penempatan_pkl_id asc
        $allRecords = $allRecords->sortBy([
            ['tanggal', 'desc'],
            ['penempatan_pkl_id', 'asc'],
        ])->values();

        return [
            'records' => $allRecords,
            'stats' => $stats,
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function resolveStudentCalendarForRange(PenempatanPKL $penempatan, string $startDate, string $endDate): array
    {
        $timezone = $this->resolveTimezone();
        $penempatan->loadMissing(['dudi.operationalHours', 'shift']);
        $dudi = $penempatan->dudi;
        $holidays = $this->getHolidayDateMap($startDate, $endDate);

        $cur = Carbon::parse($startDate, $timezone)->startOfDay();
        $end = Carbon::parse($endDate, $timezone)->startOfDay();
        $calendar = [];

        while ($cur->lte($end)) {
            $dStr = $cur->format('Y-m-d');
            $isGeneralHoliday = isset($holidays[$dStr]);

            if ($isGeneralHoliday) {
                $calendar[$dStr] = [
                    'tanggal' => $dStr,
                    'is_effective' => false,
                    'status' => 'libur_umum',
                    'reason' => 'Kalender Libur Umum',
                    'jam_masuk' => null,
                    'jam_pulang' => null,
                ];
            } elseif (! $dudi->isHariOperasional($cur)) {
                $calendar[$dStr] = [
                    'tanggal' => $dStr,
                    'is_effective' => false,
                    'status' => 'libur_dudi',
                    'reason' => 'Hari Libur Operasional DUDI',
                    'jam_masuk' => null,
                    'jam_pulang' => null,
                ];
            } elseif (! $dudi->isHariOperasionalOnDate($cur)) {
                $calendar[$dStr] = [
                    'tanggal' => $dStr,
                    'is_effective' => false,
                    'status' => 'belum_berlaku',
                    'reason' => 'Sebelum tanggal efektif perubahan jadwal DUDI',
                    'jam_masuk' => null,
                    'jam_pulang' => null,
                ];
            } else {
                $schedule = $this->resolveScheduleTimes($dudi, $penempatan->shift, $cur);
                $calendar[$dStr] = [
                    'tanggal' => $dStr,
                    'is_effective' => true,
                    'status' => 'hari_masuk',
                    'reason' => null,
                    'jam_masuk' => $schedule['jam_masuk'],
                    'jam_pulang' => $schedule['jam_pulang'],
                ];
            }

            $cur->addDay();
        }

        return $calendar;
    }
}
