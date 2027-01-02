<?php

declare(strict_types=1);

namespace App\Services\Interfaces;

use App\Models\Absensi;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Interface for Absensi business logic operations.
 *
 * Covers CRUD, Check In/Out with GPS/radius validation, and photo handling.
 */
interface AbsensiServiceInterface
{
    /**
     * Get paginated absensi with optional search and filters.
     *
     * @param array<string, mixed> $filters
     * @return LengthAwarePaginator<int, Absensi>
     */
    public function getPaginated(array $filters = []): LengthAwarePaginator;

    /**
     * Find an absensi by ID.
     */
    public function findOrFail(int $id): Absensi;

    /**
     * Store a new absensi record.
     *
     * @param array<string, mixed> $data
     */
    public function store(array $data): Absensi;

    /**
     * Update an existing absensi record.
     *
     * @param array<string, mixed> $data
     */
    public function update(Absensi $absensi, array $data): Absensi;

    /**
     * Soft delete an absensi.
     */
    public function destroy(Absensi $absensi): bool;

    /**
     * Restore a soft-deleted absensi.
     */
    public function restore(Absensi $absensi): bool;

    /**
     * Permanently delete an absensi.
     */
    public function forceDelete(Absensi $absensi): bool;

    /**
     * Process Check In with GPS radius validation and auto status.
     *
     * @param int $penempatanPklId The active penempatan PKL ID
     * @param array<string, mixed> $data Contains: foto_base64|foto_masuk, latitude, longitude, accuracy, lokasi_masuk
     * @return Absensi The created absensi record
     * @throws \RuntimeException If already checked in today or outside radius
     */
    public function checkIn(int $penempatanPklId, array $data): Absensi;

    /**
     * Process Check Out.
     *
     * @param int $penempatanPklId The active penempatan PKL ID
     * @param array<string, mixed> $data Contains: foto_base64|foto_pulang, latitude, longitude, accuracy, lokasi_pulang
     * @return Absensi The updated absensi record
     * @throws \RuntimeException If not checked in or already checked out
     */
    public function checkOut(int $penempatanPklId, array $data): Absensi;

    /**
     * Get today's absensi for a given penempatan.
     */
    public function getTodayAbsensi(int $penempatanPklId): ?Absensi;

    /**
     * Get paginated absensi for a specific siswa.
     *
     * @param array<string, mixed> $filters
     * @return LengthAwarePaginator<int, Absensi>
     */
    public function getSiswaAbsensiPaginated(int $siswaId, array $filters = []): LengthAwarePaginator;

    /**
     * Get paginated absensi for a specific guru's bimbingan students.
     *
     * @param array<string, mixed> $filters
     * @return LengthAwarePaginator<int, Absensi>
     */
    public function getGuruAbsensiPaginated(int $guruId, array $filters = []): LengthAwarePaginator;

    /**
     * Get paginated absensi for a specific dudi's students.
     *
     * @param array<string, mixed> $filters
     * @return LengthAwarePaginator<int, Absensi>
     */
    public function getDudiAbsensiPaginated(int $dudiId, array $filters = []): LengthAwarePaginator;

    /**
     * Validate/update absensi status by guru.
     *
     * @param array<string, mixed> $data
     */
    public function validateAbsensi(Absensi $absensi, array $data): Absensi;

    /**
     * Validate/approve/reject absensi by DUDI.
     *
     * @param array<string, mixed> $data
     */
    public function verifyByDudi(Absensi $absensi, array $data, int $validatorUserId): Absensi;

    /**
     * Alias for verifyByDudi.
     *
     * @param array<string, mixed> $data
     */
    public function validateByDudi(Absensi $absensi, array $data, int $validatorUserId): Absensi;

    /**
     * Bulk validate absensi for a specific DUDI.
     *
     * @param list<int> $absensiIds
     */
    public function bulkValidateByDudi(
        int $dudiId,
        array $absensiIds,
        string $statusValidasi,
        ?string $catatan,
        int $validatorUserId,
    ): int;

    /**
     * Resubmit a rejected absensi after student revision.
     *
     * @param array<string, mixed> $data
     */
    public function resubmitRejectedBySiswa(Absensi $absensi, array $data): Absensi;

    /**
     * Get Rekap Presensi based on PKL period.
     * 
     * @param int $penempatanPklId
     * @return array<string, mixed>
     */
    public function getRekapPresensi(int $penempatanPklId): array;

    /**
     * Get the canonical attendance totals for a placement.
     *
     * @return array<string, int|float>
     */
    public function getRekapAbsensiData(int $penempatanPklId): array;

    /**
     * Resolve the canonical status label and badge colors for an attendance record
     * so list, dashboard, and detail pages always match identically.
     *
     * @return array{label: string, badge_color: string, dot_color: string}
     */
    public function resolveAttendanceBadge(?Absensi $absensi, ?\App\Models\Dudi $dudi = null): array;

    /**
     * Get separated check-in, check-out, overall, and schedule details for an attendance record.
     *
     * @param Absensi|null $absensi
     * @param \App\Models\Dudi|null $dudi
     * @return array{
     *     overall: array{label: string, badge_color: string, dot_color: string},
     *     check_in: array{time: string|null, status: string, badge_color: string, dot_color: string, is_valid: bool},
     *     check_out: array{time: string|null, status: string, badge_color: string, dot_color: string, is_valid: bool},
     *     schedule: array{shift_name: string|null, jam_masuk: string, batas_terlambat: string, jam_pulang: string, timezone: string}
     * }
     */
    public function getPresensiStatusDetails(?Absensi $absensi, ?\App\Models\Dudi $dudi = null): array;
    /**
     * Get list of operational / required PKL dates for a placement within an optional date range.
     *
     * @param \App\Models\PenempatanPKL $penempatan
     * @param \Carbon\CarbonInterface|string|null $startDate
     * @param \Carbon\CarbonInterface|string|null $endDate
     * @return list<string> Array of date strings in 'Y-m-d' format.
     */
    public function getHariWajibPKL(\App\Models\PenempatanPKL $penempatan, $startDate = null, $endDate = null): array;

    /**
     * Calculate centralized attendance for a placement over an optional period.
     *
     * @param \App\Models\PenempatanPKL|int $penempatan
     * @param \Carbon\CarbonInterface|string|null $startDate
     * @param \Carbon\CarbonInterface|string|null $endDate
     * @return array<string, mixed>
     */
    public function calculateAttendance(\App\Models\PenempatanPKL|int $penempatan, $startDate = null, $endDate = null): array;

    /**
     * Get canonical monthly attendance recap for a placement or student.
     *
     * @param \App\Models\PenempatanPKL|int $penempatan
     * @param int $month
     * @param int $year
     * @return array<string, mixed>
     */
    public function getRekapAbsensiBulanan(\App\Models\PenempatanPKL|int $penempatan, int $month, int $year): array;

    /**
     * Get unified report data (records and stats) for Laporan PKL.
     *
     * @param array<string, mixed> $filters
     * @return array{records: \Illuminate\Database\Eloquent\Collection|\Illuminate\Support\Collection, stats: array<string, int>}
     */
    public function getLaporanAbsensiData(array $filters): array;

    /**
     * Resolve effective daily calendar status for a student's placement across a date range,
     * combining DUDI operational hours and general HariLibur calendar.
     *
     * @return array<string, array{tanggal: string, is_effective: bool, status: string, reason: string|null, jam_masuk: string|null, jam_pulang: string|null}>
     */
    public function resolveStudentCalendarForRange(\App\Models\PenempatanPKL $penempatan, string $startDate, string $endDate): array;
}

