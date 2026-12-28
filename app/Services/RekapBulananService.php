<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AbsensiStatus;
use App\Enums\AktivitasStatus;
use App\Models\Absensi;
use App\Models\Aktivitas;
use App\Models\PenempatanPKL;
use App\Models\PengajuanKetidakhadiran;
use App\Models\Siswa;
use App\Repositories\Interfaces\RekapBulananRepositoryInterface;
use App\Services\Interfaces\RekapBulananServiceInterface;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\Storage;

class RekapBulananService implements RekapBulananServiceInterface
{
    public function __construct(
        private readonly RekapBulananRepositoryInterface $rekapBulananRepository,
        private readonly \App\Services\Interfaces\AbsensiServiceInterface $absensiService,
    ) {}

    // ============================================================
    // REKAP BULANAN SISWA (ABSENSI & AKTIVITAS)
    // ============================================================
    // Perhitungan absensi dipusatkan pada service ini agar
    // seluruh fitur menggunakan sumber perhitungan yang konsisten,
    // seperti rekap bulanan, laporan PKL, dan penilaian.
    //
    // Alur Kerja:
    // 1. Sanitasi bulan (1-12) dan tahun.
    // 2. Mengambil Penempatan PKL aktif siswa pada rentang bulan tersebut.
    // 3. Mengambil rekap absensi melalui AbsensiService (Single Source of Truth).
    // 4. Mengambil seluruh riwayat jurnal aktivitas siswa di bulan tersebut.
    // 5. Menggabungkan data per tanggal untuk tampilan kalender/tabel monitoring.
    // ============================================================

    /**
     * {@inheritDoc}
     */
    public function getMonthlyRecap(
        Siswa $siswa,
        int $month,
        int $year,
        ?int $guruId = null,
        ?int $dudiId = null,
    ): array {
        $timezone = (string) config('pkl.absensi.timezone', config('app.timezone', 'Asia/Jakarta'));

        // Sanitize month and year
        if ($month < 1 || $month > 12) {
            $month = (int) Carbon::now($timezone)->month;
        }
        if ($year < 2000 || $year > 2100) {
            $year = (int) Carbon::now($timezone)->year;
        }

        $startDateCarbon = Carbon::createFromDate($year, $month, 1, $timezone)->startOfMonth();
        $endDateCarbon = Carbon::createFromDate($year, $month, 1, $timezone)->endOfMonth();

        $startDate = $startDateCarbon->toDateString();
        $endDate = $endDateCarbon->toDateString();

        // 1. Resolve placement(s) for the student & month, and compute attendance from SSOT
        [$penempatan, $absensiRecap] = $this->resolveAttendanceRecapForMonth(
            $siswa,
            $month,
            $year,
            $startDate,
            $endDate,
            $timezone,
            $guruId,
            $dudiId,
        );

        $absensiByDate = $absensiRecap['by_date'];
        $hadir = (int) ($absensiRecap['summary']['hadir'] ?? 0);
        $terlambat = (int) ($absensiRecap['summary']['terlambat'] ?? 0);
        $izin = (int) ($absensiRecap['summary']['izin'] ?? 0);
        $sakit = (int) ($absensiRecap['summary']['sakit'] ?? 0);
        $alfa = (int) ($absensiRecap['summary']['alfa'] ?? 0);
        $totalHariAbsensi = (int) ($absensiRecap['summary']['total_hari'] ?? 0);

        // 2. Fetch activity records for the month (strictly scoped to the viewer's placements when actor ID is provided)
        $aktivitasList = $this->rekapBulananRepository->getAktivitasBySiswaAndDateRange(
            $siswa->id,
            $startDate,
            $endDate,
            guruId: $guruId,
            dudiId: $dudiId,
        );

        // 3. Compute Activity Summary & Group by Date
        $aktivitasByDate = [];
        foreach ($aktivitasList as $aktivitas) {
            $dateKey = $aktivitas->tanggal instanceof \DateTimeInterface
                ? $aktivitas->tanggal->format('Y-m-d')
                : Carbon::parse((string) $aktivitas->tanggal, $timezone)->format('Y-m-d');

            $aktivitasByDate[$dateKey][] = $aktivitas;
        }

        $totalAktivitas = $aktivitasList->count();

        // 4. Build Daily Recap Table Rows (Union of all dates in the month that have attendance or activity)
        $allDates = array_values(array_unique(array_merge(
            array_keys($absensiByDate),
            array_keys($aktivitasByDate)
        )));
        sort($allDates);

        $rekapHarian = [];
        foreach ($allDates as $dateStr) {
            $absInfo = $absensiByDate[$dateStr] ?? null;
            /** @var Absensi|null $abs */
            $abs = $absInfo['absensi'] ?? null;
            /** @var list<Aktivitas> $items */
            $items = $aktivitasByDate[$dateStr] ?? [];

            $carbonDate = Carbon::parse($dateStr, $timezone)->locale('id');

            // Determine status label & badge
            $statusAbsensi = '-';
            $statusRaw = null;
            $badgeColor = 'slate';
            $jamMasuk = '-';
            $jamPulang = '-';
            $statusKeterlambatan = '-';

            if ($absInfo !== null) {
                $statusRaw = strtolower((string) $absInfo['status']);
                $statusAbsensi = $absInfo['status_label'] ?? ucfirst($statusRaw);

                $badgeColor = match ($statusRaw) {
                    'hadir' => 'emerald',
                    'terlambat', 'menunggu_validasi' => 'amber',
                    'izin' => 'blue',
                    'sakit' => 'orange',
                    'alpha', 'alfa', 'ditolak' => 'rose',
                    'libur' => 'slate',
                    default => 'slate',
                };

                if ($abs && $abs->jam_masuk) {
                    $jamMasuk = $abs->jam_masuk instanceof \DateTimeInterface
                        ? $abs->jam_masuk->format('H:i')
                        : Carbon::parse((string) $abs->jam_masuk, $timezone)->format('H:i');
                }

                if ($abs && $abs->jam_keluar) {
                    $jamPulang = $abs->jam_keluar instanceof \DateTimeInterface
                        ? $abs->jam_keluar->format('H:i')
                        : Carbon::parse((string) $abs->jam_keluar, $timezone)->format('H:i');
                }

                if ($statusRaw === 'terlambat') {
                    $isSangatTerlambat = (bool) ($absInfo['is_sangat_terlambat'] ?? false)
                        || stripos((string) ($abs?->keterangan ?? ''), 'Sangat Terlambat') !== false;
                    $statusKeterlambatan = $isSangatTerlambat ? 'Sangat Terlambat' : 'Terlambat';
                } elseif ($statusRaw === 'hadir') {
                    $statusKeterlambatan = 'Tepat Waktu';
                } elseif (in_array($statusRaw, ['menunggu_validasi', 'ditolak'], true) && $abs && $abs->jam_masuk) {
                    $underlyingStatus = strtolower(trim((string) $abs->status));
                    if ($underlyingStatus === 'terlambat' || str_contains($underlyingStatus, 'sangat_terlambat') || str_contains($underlyingStatus, 'sangat terlambat')) {
                        $isSangatTerlambat = (bool) ($absInfo['is_sangat_terlambat'] ?? false)
                            || stripos((string) ($abs->keterangan ?? ''), 'Sangat Terlambat') !== false;
                        $statusKeterlambatan = $isSangatTerlambat ? 'Sangat Terlambat' : 'Terlambat';
                    } elseif (in_array($underlyingStatus, ['hadir', 'tepat_waktu', 'tepat waktu'], true)) {
                        $statusKeterlambatan = 'Tepat Waktu';
                    }
                } elseif ($statusRaw === 'libur') {
                    $statusKeterlambatan = 'Libur / Dikecualikan';
                }
            } elseif ($items !== []) {
                $statusAbsensi = 'Libur / Dikecualikan';
                $statusRaw = 'libur';
                $statusKeterlambatan = 'Libur / Dikecualikan';
            }

            // Map activities details for this date
            $mappedAktivitas = [];
            foreach ($items as $item) {
                // Waktu format
                $waktu = '-';
                if ($item->jam_mulai && $item->jam_selesai) {
                    $waktu = substr((string) $item->jam_mulai, 0, 5).' - '.substr((string) $item->jam_selesai, 0, 5);
                } elseif ($item->jam_mulai) {
                    $waktu = substr((string) $item->jam_mulai, 0, 5);
                }

                $statusEnum = AktivitasStatus::tryFrom((string) $item->status);
                $statusLabel = $statusEnum?->label() ?? ucfirst((string) $item->status);
                $statusBadgeColor = match ($statusEnum?->color() ?? '') {
                    'green' => 'emerald',
                    'yellow' => 'amber',
                    'red' => 'rose',
                    default => 'slate',
                };

                $fotoUrl = null;
                if (!empty($item->foto_kegiatan)) {
                    $fotoUrl = Storage::url($item->foto_kegiatan);
                }

                $catatan = $item->catatan_guru
                    ?? $item->catatan_reviewer
                    ?? $item->rejected_reason
                    ?? null;

                $pembimbingName = $item->validatedBy?->name
                    ?? $item->approvedBy?->name
                    ?? $item->penempatanPKL?->guru?->nama
                    ?? $item->penempatanPKL?->dudi?->nama_perusahaan
                    ?? '-';

                $mappedAktivitas[] = [
                    'id' => $item->id,
                    'tanggal' => $carbonDate->translatedFormat('d F Y'),
                    'nama_siswa' => $siswa->nama,
                    'judul' => $item->judul,
                    'deskripsi' => $item->deskripsi,
                    'waktu' => $waktu,
                    'status' => $statusLabel,
                    'status_raw' => (string) $item->status,
                    'status_color' => $statusBadgeColor,
                    'foto_url' => $fotoUrl,
                    'catatan' => $catatan,
                    'pembimbing' => $pembimbingName,
                    'hasil' => $item->hasil,
                    'kendala' => $item->kendala,
                    'solusi' => $item->solusi,
                ];
            }

            $rekapHarian[] = [
                'tanggal_raw' => $dateStr,
                'tanggal_formatted' => $carbonDate->translatedFormat('d M Y'),
                'tanggal_day' => $carbonDate->translatedFormat('d M'),
                'hari' => $carbonDate->translatedFormat('l'),
                'status_absensi' => $statusAbsensi,
                'status_absensi_raw' => $statusRaw,
                'badge_color' => $badgeColor,
                'jam_masuk' => $jamMasuk,
                'jam_pulang' => $jamPulang,
                'status_keterlambatan' => $statusKeterlambatan,
                'jumlah_aktivitas' => count($items),
                'aktivitas' => $mappedAktivitas,
            ];
        }

        return [
            'siswa' => $siswa,
            'penempatan' => $penempatan,
            'month' => $month,
            'year' => $year,
            'month_name' => $startDateCarbon->locale('id')->translatedFormat('F'),
            'period_label' => $startDateCarbon->locale('id')->translatedFormat('F Y'),
            'summary_absensi' => [
                'hadir' => $hadir,
                'terlambat' => $terlambat,
                'izin' => $izin,
                'sakit' => $sakit,
                'alfa' => $alfa,
                'total_hari' => $totalHariAbsensi,
            ],
            'summary_aktivitas' => [
                'total' => $totalAktivitas,
            ],
            'rekap_harian' => $rekapHarian,
            'has_absensi' => $totalHariAbsensi > 0 || count($absensiByDate) > 0,
            'has_aktivitas' => $totalAktivitas > 0,
        ];
    }

    /**
     * Resolve relevant placement(s) for a student in the given month and aggregate attendance.
     *
     * @return array{0: PenempatanPKL|null, 1: array{summary: array<string, int>, by_date: array<string, array<string, mixed>>}}
     */
    private function resolveAttendanceRecapForMonth(
        Siswa $siswa,
        int $month,
        int $year,
        string $startDate,
        string $endDate,
        string $timezone,
        ?int $guruId,
        ?int $dudiId,
    ): array {
        $relations = $dudiId !== null ? ['dudi.operationalHours', 'periodePKL', 'guru'] : ['dudi.operationalHours', 'periodePKL'];

        $candidates = PenempatanPKL::query()
            ->where('siswa_id', $siswa->id)
            ->where('status', '!=', 'dibatalkan')
            ->when($guruId !== null, fn ($q) => $q->where('guru_id', $guruId))
            ->when($dudiId !== null, fn ($q) => $q->where('dudi_id', $dudiId))
            ->with($relations)
            ->orderByDesc('id')
            ->get();

        if ($candidates->isEmpty()) {
            return [null, $this->emptyAbsensiRecap()];
        }

        // Single-placement fast path preserves minimal query count
        if ($candidates->count() === 1) {
            /** @var PenempatanPKL $single */
            $single = $candidates->first();

            return [$single, $this->absensiService->getRekapAbsensiBulanan($single, $month, $year)];
        }

        $candidateIds = $candidates->pluck('id')->all();

        $withAbsensiIds = Absensi::query()
            ->whereIn('penempatan_pkl_id', $candidateIds)
            ->whereDate('tanggal', '>=', $startDate)
            ->whereDate('tanggal', '<=', $endDate)
            ->distinct()
            ->pluck('penempatan_pkl_id')
            ->flip();

        $withLeaveIds = PengajuanKetidakhadiran::query()
            ->whereIn('penempatan_pkl_id', $candidateIds)
            ->where('status', 'disetujui')
            ->whereDate('tanggal', '>=', $startDate)
            ->whereDate('tanggal', '<=', $endDate)
            ->distinct()
            ->pluck('penempatan_pkl_id')
            ->flip();

        $ranked = $candidates
            ->sortBy(function (PenempatanPKL $p) use ($withAbsensiIds, $withLeaveIds, $guruId, $dudiId, $startDate, $endDate, $timezone): array {
                $hasActivity = $withAbsensiIds->has($p->id) || $withLeaveIds->has($p->id);
                $matchesActor = ($guruId !== null && (int) $p->guru_id === $guruId)
                    || ($dudiId !== null && (int) $p->dudi_id === $dudiId);
                $overlaps = $this->placementOverlapsMonth($p, $startDate, $endDate, $timezone);
                $statusRank = match ($p->status) {
                    'aktif' => 0,
                    'selesai' => 1,
                    'pending' => 2,
                    default => 3,
                };

                return [
                    $hasActivity ? 0 : 1,
                    $matchesActor ? 0 : 1,
                    $overlaps ? 0 : 1,
                    $statusRank,
                    -$p->id,
                ];
            })
            ->values();

        /** @var BaseCollection<int, PenempatanPKL> $matching */
        $matching = $ranked->filter(function (PenempatanPKL $p) use ($withAbsensiIds, $withLeaveIds, $startDate, $endDate, $timezone): bool {
            return $withAbsensiIds->has($p->id)
                || $withLeaveIds->has($p->id)
                || $this->placementOverlapsMonth($p, $startDate, $endDate, $timezone);
        })->values();

        // Avoid letting empty 'pending' placements generate virtual alfa alongside active/completed ones
        $hasStartedPlacement = $matching->contains(fn (PenempatanPKL $p): bool => in_array($p->status, ['aktif', 'selesai'], true));
        if ($hasStartedPlacement) {
            $matching = $matching->filter(function (PenempatanPKL $p) use ($withAbsensiIds, $withLeaveIds): bool {
                return $p->status !== 'pending' || $withAbsensiIds->has($p->id) || $withLeaveIds->has($p->id);
            })->values();
        }

        if ($matching->isEmpty()) {
            return [$ranked->first(), $this->emptyAbsensiRecap()];
        }

        $displayPenempatan = $matching->first();

        if ($matching->count() === 1) {
            /** @var PenempatanPKL $only */
            $only = $matching->first();

            return [$displayPenempatan, $this->absensiService->getRekapAbsensiBulanan($only, $month, $year)];
        }

        return [$displayPenempatan, $this->mergeAttendanceRecaps($matching, $month, $year)];
    }

    /**
     * Check whether a placement (or its Periode PKL bounds) overlaps [startDate, endDate].
     */
    private function placementOverlapsMonth(PenempatanPKL $penempatan, string $startDate, string $endDate, string $timezone): bool
    {
        $rawStart = $penempatan->tanggal_mulai ?? $penempatan->periodePKL?->tanggal_mulai;
        $rawEnd = $penempatan->tanggal_selesai ?? $penempatan->periodePKL?->tanggal_selesai;

        $effStart = $rawStart instanceof \DateTimeInterface
            ? $rawStart->format('Y-m-d')
            : ($rawStart ? Carbon::parse((string) $rawStart, $timezone)->format('Y-m-d') : null);
        $effEnd = $rawEnd instanceof \DateTimeInterface
            ? $rawEnd->format('Y-m-d')
            : ($rawEnd ? Carbon::parse((string) $rawEnd, $timezone)->format('Y-m-d') : null);

        $startsBeforeEnd = $effStart === null || $effStart <= $endDate;
        $endsAfterStart = $effEnd === null || $effEnd >= $startDate;

        return $startsBeforeEnd && $endsAfterStart;
    }

    /**
     * Merge attendance recaps across multiple placements active in the same month.
     *
     * Priority per date: physical record > approved leave > virtual alfa.
     *
     * @param BaseCollection<int, PenempatanPKL> $placements
     * @return array{summary: array<string, int>, by_date: array<string, array<string, mixed>>}
     */
    private function mergeAttendanceRecaps(BaseCollection $placements, int $month, int $year): array
    {
        $mergedByDate = [];

        foreach ($placements as $placement) {
            $recap = $this->absensiService->getRekapAbsensiBulanan($placement, $month, $year);
            foreach ($recap['by_date'] ?? [] as $dateStr => $entry) {
                if (!isset($mergedByDate[$dateStr])) {
                    $mergedByDate[$dateStr] = $entry;
                    continue;
                }

                if ($this->entryPriority($entry) > $this->entryPriority($mergedByDate[$dateStr])) {
                    $mergedByDate[$dateStr] = $entry;
                }
            }
        }

        ksort($mergedByDate);

        $hadir = 0;
        $terlambat = 0;
        $izin = 0;
        $sakit = 0;
        $alfa = 0;

        foreach ($mergedByDate as $entry) {
            $status = strtolower((string) ($entry['status'] ?? ''));
            match ($status) {
                'hadir' => $hadir++,
                'terlambat' => $terlambat++,
                'izin' => $izin++,
                'sakit' => $sakit++,
                'alpha', 'alfa' => $alfa++,
                default => null,
            };
        }

        $totalHari = $hadir + $terlambat + $izin + $sakit + $alfa;

        return [
            'summary' => [
                'hadir' => $hadir,
                'terlambat' => $terlambat,
                'izin' => $izin,
                'sakit' => $sakit,
                'alfa' => $alfa,
                'total_hari' => $totalHari,
            ],
            'by_date' => $mergedByDate,
        ];
    }

    /**
     * Rank precedence when merging duplicate date entries from multiple placements.
     *
     * @param array<string, mixed> $entry
     */
    private function entryPriority(array $entry): int
    {
        $isVirtual = (bool) ($entry['is_virtual'] ?? false);
        $status = strtolower((string) ($entry['status'] ?? ''));

        if (!$isVirtual) {
            if (in_array($status, ['hadir', 'terlambat', 'izin', 'sakit'], true)) {
                return 5;
            }
            if (in_array($status, ['alpha', 'alfa'], true)) {
                return 3;
            }

            return 2; // menunggu_validasi / ditolak physical record
        }

        if (in_array($status, ['izin', 'sakit'], true)) {
            return 4; // approved PengajuanKetidakhadiran beats stale alpha
        }

        return 1; // virtual alpha
    }

    /**
     * Empty baseline attendance recap structure.
     *
     * @return array{summary: array<string, int>, by_date: array<string, array<string, mixed>>}
     */
    private function emptyAbsensiRecap(): array
    {
        return [
            'summary' => [
                'hadir' => 0,
                'terlambat' => 0,
                'izin' => 0,
                'sakit' => 0,
                'alfa' => 0,
                'total_hari' => 0,
            ],
            'by_date' => [],
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function getEligibleSiswaForGuru(int $guruId): Collection
    {
        return $this->rekapBulananRepository->getEligibleSiswaForGuru($guruId);
    }

    /**
     * {@inheritDoc}
     */
    public function getEligibleSiswaForDudi(int $dudiId): Collection
    {
        return $this->rekapBulananRepository->getEligibleSiswaForDudi($dudiId);
    }
}
