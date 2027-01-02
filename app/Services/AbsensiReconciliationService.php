<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AbsensiStatus;
use App\Models\Absensi;
use App\Models\AbsensiReconciliation;
use App\Models\AuditLog;
use App\Models\Dudi;
use App\Models\HariLibur;
use App\Models\PenempatanPKL;
use App\Models\PengajuanKetidakhadiran;
use App\Models\Penilaian;
use App\Services\Interfaces\AbsensiServiceInterface;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AbsensiReconciliationService
{
    public function __construct(
        private readonly AbsensiServiceInterface $absensiService,
        private readonly PenilaianService $penilaianService,
    ) {}

    /**
     * Audit monthly attendance for a specific DUDI (default: Desember 2026),
     * flagging incomplete check-ins and false alphas on holidays without modifying raw records.
     *
     * @return array{
     *     dudi: Dudi,
     *     bulan: int,
     *     tahun: int,
     *     rows: list<array<string, mixed>>,
     *     holidays: \Illuminate\Support\Collection<int, HariLibur>,
     *     schedule_logs: \Illuminate\Support\Collection<int, AuditLog>,
     *     report: array<string, mixed>
     * }
     */
    public function auditDudiMonthly(int $dudiId, int $bulan = 12, int $tahun = 2026): array
    {
        $timezone = (string) config('pkl.absensi.timezone', 'Asia/Jakarta');
        $dudi = Dudi::with('operationalHours')->findOrFail($dudiId);

        $startDate = Carbon::createFromDate($tahun, $bulan, 1, $timezone)->startOfMonth();
        $endDate = Carbon::createFromDate($tahun, $bulan, 1, $timezone)->endOfMonth();
        $today = Carbon::today($timezone);
        $effectiveEnd = $endDate->gt($today) ? $today : $endDate;

        $startStr = $startDate->toDateString();
        $endStr = $endDate->toDateString();

        $holidays = HariLibur::query()
            ->whereDate('tanggal', '>=', $startStr)
            ->whereDate('tanggal', '<=', $endStr)
            ->orderBy('tanggal')
            ->get();
        $holidayMap = $holidays->keyBy(fn (HariLibur $h): string => $h->tanggal->format('Y-m-d'));

        $scheduleLogs = AuditLog::with('user')
            ->whereIn('action', ['update_operational_schedule', 'update_hari_libur', 'resync_calendar_attendance'])
            ->where(function ($q) use ($dudiId): void {
                $q->where(fn ($iq) => $iq->where('table_name', 'dudi_operational_hours')->where('record_id', $dudiId))
                    ->orWhere('table_name', 'hari_libur');
            })
            ->latest('id')
            ->limit(20)
            ->get();

        $penempatans = PenempatanPKL::with(['siswa.kelas.jurusan', 'guru', 'periodePKL', 'penilaian'])
            ->where('dudi_id', $dudiId)
            ->where('status', '!=', 'dibatalkan')
            ->get();

        $penempatanIds = $penempatans->pluck('id')->all();

        $absensiByKey = Absensi::query()
            ->whereIn('penempatan_pkl_id', $penempatanIds)
            ->whereDate('tanggal', '>=', $startStr)
            ->whereDate('tanggal', '<=', $endStr)
            ->get()
            ->keyBy(fn (Absensi $a): string => $a->penempatan_pkl_id . ':' . $a->tanggal->format('Y-m-d'));

        $leavesByKey = PengajuanKetidakhadiran::query()
            ->whereIn('penempatan_pkl_id', $penempatanIds)
            ->where('status', 'disetujui')
            ->whereDate('tanggal', '>=', $startStr)
            ->whereDate('tanggal', '<=', $endStr)
            ->get()
            ->keyBy(fn (PengajuanKetidakhadiran $p): string => $p->penempatan_pkl_id . ':' . $p->tanggal->format('Y-m-d'));

        $existingReconciliations = AbsensiReconciliation::with(['requester', 'approver'])
            ->where('dudi_id', $dudiId)
            ->where('bulan', $bulan)
            ->where('tahun', $tahun)
            ->get()
            ->keyBy(fn (AbsensiReconciliation $r): string => $r->penempatan_pkl_id . ':' . $r->tanggal->format('Y-m-d'));

        $rows = [];

        foreach ($penempatans as $penempatan) {
            $cur = $startDate->copy();
            while ($cur->lte($effectiveEnd)) {
                $dStr = $cur->format('Y-m-d');
                $key = $penempatan->id . ':' . $dStr;
                /** @var Absensi|null $abs */
                $abs = $absensiByKey->get($key);
                /** @var PengajuanKetidakhadiran|null $leave */
                $leave = $leavesByKey->get($key);
                /** @var AbsensiReconciliation|null $recon */
                $recon = $existingReconciliations->get($key);

                $isHoliday = $holidayMap->has($dStr);
                $isOp = ! $isHoliday && $dudi->isHariOperasionalOnDate($cur);

                if ($abs === null && $leave === null && (! $isOp || $cur->isSameDay($today))) {
                    $cur->addDay();
                    continue;
                }

                $kategoriTemuan = 'normal';
                $defaultStatusVerifikasi = AbsensiReconciliation::STATUS_BELUM_DIPERIKSA;

                if ($abs !== null && $abs->jam_masuk !== null && ($abs->jam_keluar === null || $abs->lupa_checkout)) {
                    $kategoriTemuan = 'hadir_tidak_lengkap';
                    $defaultStatusVerifikasi = AbsensiReconciliation::STATUS_PERLU_VERIFIKASI;
                } elseif (
                    ($abs !== null && in_array(strtolower((string) $abs->status), ['alpha', 'alfa'], true) && ! $isOp)
                    || ($abs !== null && in_array(strtolower((string) $abs->status), ['alpha', 'alfa'], true) && $isHoliday)
                ) {
                    $kategoriTemuan = 'alfa_palsu_libur';
                    $defaultStatusVerifikasi = AbsensiReconciliation::STATUS_PERLU_VERIFIKASI;
                } elseif (($abs !== null && in_array(strtolower((string) $abs->status), ['alpha', 'alfa'], true)) || ($abs === null && $leave === null && $isOp && $cur->lt($today))) {
                    $kategoriTemuan = 'alfa_valid';
                    $defaultStatusVerifikasi = AbsensiReconciliation::STATUS_BELUM_DIPERIKSA;
                }

                // Auto-register finding for incomplete attendance / suspected false alpha without touching raw Absensi
                if ($recon === null && $defaultStatusVerifikasi === AbsensiReconciliation::STATUS_PERLU_VERIFIKASI) {
                    $recon = AbsensiReconciliation::create([
                        'penempatan_pkl_id' => $penempatan->id,
                        'absensi_id' => $abs->id,
                        'dudi_id' => $dudiId,
                        'tanggal' => $dStr,
                        'bulan' => $bulan,
                        'tahun' => $tahun,
                        'status_verifikasi' => AbsensiReconciliation::STATUS_PERLU_VERIFIKASI,
                        'kategori_temuan' => $kategoriTemuan,
                        'before_data' => $this->snapshotAbsensi($abs, $leave),
                    ]);
                }

                $rows[] = [
                    'key' => $key,
                    'penempatan' => $penempatan,
                    'siswa' => $penempatan->siswa,
                    'tanggal' => $dStr,
                    'absensi' => $abs,
                    'leave' => $leave,
                    'is_operational' => $isOp,
                    'is_holiday' => $isHoliday,
                    'kategori_temuan' => $recon !== null ? ($recon->kategori_temuan ?? $kategoriTemuan) : $kategoriTemuan,
                    'status_verifikasi' => $recon !== null ? $recon->status_verifikasi : $defaultStatusVerifikasi,
                    'reconciliation' => $recon,
                ];

                $cur->addDay();
            }
        }

        return [
            'dudi' => $dudi,
            'bulan' => $bulan,
            'tahun' => $tahun,
            'rows' => $rows,
            'holidays' => $holidays,
            'schedule_logs' => $scheduleLogs,
            'report' => $this->buildAuditReport($dudiId, $bulan, $tahun, $rows, $penempatans),
        ];
    }

    /**
     * DUDI submits a non-destructive correction proposal (moves status to menunggu_persetujuan).
     * Never fabricates check-in/check-out times.
     */
    public function submitCorrectionByDudi(
        int $dudiId,
        int $penempatanId,
        string $tanggal,
        string $proposedAction,
        string $alasan,
        int $userId,
    ): AbsensiReconciliation {
        $allowedActions = [
            AbsensiReconciliation::ACTION_TANDAI_LIBUR,
            AbsensiReconciliation::ACTION_PERTAHANKAN_HADIR,
            AbsensiReconciliation::ACTION_PERTAHANKAN_ALFA,
        ];
        if (! in_array($proposedAction, $allowedActions, true)) {
            throw new RuntimeException('Aksi koreksi tidak valid.');
        }

        $penempatan = PenempatanPKL::findOrFail($penempatanId);
        if ((int) $penempatan->dudi_id !== $dudiId) {
            throw new RuntimeException('Anda tidak berhak mengajukan koreksi untuk DUDI lain.');
        }

        $timezone = (string) config('pkl.absensi.timezone', 'Asia/Jakarta');
        $dateCarbon = Carbon::parse($tanggal, $timezone);
        $absensi = Absensi::where('penempatan_pkl_id', $penempatanId)
            ->whereDate('tanggal', $dateCarbon->toDateString())
            ->first();
        $leave = PengajuanKetidakhadiran::where('penempatan_pkl_id', $penempatanId)
            ->where('status', 'disetujui')
            ->whereDate('tanggal', $dateCarbon->toDateString())
            ->first();

        $beforeSnapshot = $this->snapshotAbsensi($absensi, $leave);
        $rekapBefore = $this->snapshotStudentSummary($penempatan, $dateCarbon->month, $dateCarbon->year);

        // Never fabricate jam_masuk / jam_keluar: preserve exact raw timestamps in after_data
        $afterSnapshot = $beforeSnapshot;
        $afterSnapshot['status'] = match ($proposedAction) {
            AbsensiReconciliation::ACTION_TANDAI_LIBUR => 'libur_dikecualikan',
            AbsensiReconciliation::ACTION_PERTAHANKAN_HADIR => $absensi !== null ? (string) $absensi->status : 'hadir',
            default => 'alpha',
        };

        return DB::transaction(function () use (
            $penempatanId,
            $absensi,
            $dudiId,
            $dateCarbon,
            $proposedAction,
            $beforeSnapshot,
            $afterSnapshot,
            $rekapBefore,
            $alasan,
            $userId,
        ): AbsensiReconciliation {
            $recon = AbsensiReconciliation::updateOrCreate(
                [
                    'penempatan_pkl_id' => $penempatanId,
                    'tanggal' => $dateCarbon->toDateString(),
                ],
                [
                    'absensi_id' => $absensi?->id,
                    'dudi_id' => $dudiId,
                    'bulan' => $dateCarbon->month,
                    'tahun' => $dateCarbon->year,
                    'status_verifikasi' => AbsensiReconciliation::STATUS_MENUNGGU_PERSETUJUAN,
                    'proposed_action' => $proposedAction,
                    'before_data' => $beforeSnapshot,
                    'after_data' => $afterSnapshot,
                    'rekap_before' => $rekapBefore,
                    'alasan' => trim($alasan),
                    'requested_by' => $userId,
                    'requested_at' => now(),
                ],
            );

            AuditLog::create([
                'user_id' => $userId,
                'action' => 'reconciliation_requested',
                'table_name' => 'absensi_reconciliations',
                'record_id' => $recon->id,
                'old_values' => $beforeSnapshot,
                'new_values' => [
                    'tanggal' => $dateCarbon->toDateString(),
                    'proposed_action' => $proposedAction,
                    'status_verifikasi' => AbsensiReconciliation::STATUS_MENUNGGU_PERSETUJUAN,
                    'alasan' => trim($alasan),
                ],
            ]);

            return $recon;
        });
    }

    /**
     * Guru Pembimbing validates (approves or rejects) a DUDI correction proposal.
     * Official rekap & non-final score are recalculated ONLY when approved (terverifikasi).
     */
    public function validateByGuru(
        AbsensiReconciliation $reconciliation,
        int $guruId,
        bool $approve,
        ?string $catatanGuru,
        int $userId,
    ): AbsensiReconciliation {
        $reconciliation->loadMissing('penempatanPKL');
        $penempatan = $reconciliation->penempatanPKL;

        if ((int) $penempatan->guru_id !== $guruId) {
            throw new RuntimeException('Anda bukan Guru Pembimbing untuk siswa ini.');
        }

        if ($reconciliation->status_verifikasi !== AbsensiReconciliation::STATUS_MENUNGGU_PERSETUJUAN) {
            throw new RuntimeException('Pengajuan koreksi ini tidak dalam status Menunggu persetujuan.');
        }

        return DB::transaction(function () use ($reconciliation, $penempatan, $approve, $catatanGuru, $userId): AbsensiReconciliation {
            $oldStatus = $reconciliation->status_verifikasi;
            $newStatus = $approve
                ? AbsensiReconciliation::STATUS_TERVERIFIKASI
                : AbsensiReconciliation::STATUS_PERLU_VERIFIKASI;

            $reconciliation->update([
                'status_verifikasi' => $newStatus,
                'catatan_guru' => $catatanGuru !== null ? trim($catatanGuru) : null,
                'approved_by' => $userId,
                'approved_at' => now(),
            ]);

            if ($approve) {
                $penilaian = Penilaian::where('penempatan_pkl_id', $penempatan->id)->first();
                if ($penilaian !== null && $penilaian->status !== 'final') {
                    $this->penilaianService->recalculate($penilaian);
                }

                $rekapAfter = $this->snapshotStudentSummary($penempatan, $reconciliation->bulan, $reconciliation->tahun);
                $reconciliation->update(['rekap_after' => $rekapAfter]);
            }

            AuditLog::create([
                'user_id' => $userId,
                'action' => 'reconciliation_validated',
                'table_name' => 'absensi_reconciliations',
                'record_id' => $reconciliation->id,
                'old_values' => ['status_verifikasi' => $oldStatus],
                'new_values' => [
                    'status_verifikasi' => $newStatus,
                    'catatan_guru' => $catatanGuru,
                    'approved_at' => now()->toIso8601String(),
                ],
            ]);

            return $reconciliation->fresh(['penempatanPKL.siswa', 'requester', 'approver']) ?? $reconciliation;
        });
    }

    /**
     * Build audit report summary (counts + before/after rekap & score per student).
     *
     * @param list<array<string, mixed>>|null $rows
     * @param \Illuminate\Support\Collection<int, PenempatanPKL>|null $penempatans
     * @return array<string, mixed>
     */
    public function buildAuditReport(int $dudiId, int $bulan = 12, int $tahun = 2026, ?array $rows = null, ?\Illuminate\Support\Collection $penempatans = null): array
    {
        if ($rows === null || $penempatans === null) {
            $data = $this->auditDudiMonthly($dudiId, $bulan, $tahun);
            return $data['report'];
        }

        $counts = [
            'jumlah_diperiksa' => count($rows),
            'jumlah_dikoreksi' => 0,
            'jumlah_perlu_verifikasi' => 0,
            'jumlah_menunggu_persetujuan' => 0,
            'jumlah_terverifikasi' => 0,
            'jumlah_belum_diperiksa' => 0,
        ];

        foreach ($rows as $row) {
            $st = $row['status_verifikasi'];
            if ($st === AbsensiReconciliation::STATUS_PERLU_VERIFIKASI) {
                $counts['jumlah_perlu_verifikasi']++;
            } elseif ($st === AbsensiReconciliation::STATUS_MENUNGGU_PERSETUJUAN) {
                $counts['jumlah_menunggu_persetujuan']++;
            } elseif ($st === AbsensiReconciliation::STATUS_TERVERIFIKASI) {
                $counts['jumlah_terverifikasi']++;
                $counts['jumlah_dikoreksi']++;
            } else {
                $counts['jumlah_belum_diperiksa']++;
            }
        }

        $studentComparisons = [];
        foreach ($penempatans as $p) {
            $currentSummary = $this->snapshotStudentSummary($p, $bulan, $tahun);
            $latestBefore = AbsensiReconciliation::where('penempatan_pkl_id', $p->id)
                ->where('bulan', $bulan)
                ->where('tahun', $tahun)
                ->whereNotNull('rekap_before')
                ->orderBy('id')
                ->value('rekap_before');

            $studentComparisons[] = [
                'siswa' => $p->siswa,
                'penempatan' => $p,
                'before' => is_array($latestBefore) ? $latestBefore : $currentSummary,
                'after' => $currentSummary,
            ];
        }

        return [
            'counts' => $counts,
            'student_comparisons' => $studentComparisons,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotAbsensi(?Absensi $abs, ?PengajuanKetidakhadiran $leave): array
    {
        if ($abs !== null) {
            return [
                'status' => (string) $abs->status,
                'jam_masuk' => $abs->jam_masuk?->format('H:i:s'),
                'jam_keluar' => $abs->jam_keluar?->format('H:i:s'),
                'lupa_checkout' => (bool) $abs->lupa_checkout,
                'keterangan' => $abs->keterangan,
            ];
        }

        if ($leave !== null) {
            return [
                'status' => (string) $leave->jenis,
                'jam_masuk' => null,
                'jam_keluar' => null,
                'lupa_checkout' => false,
                'keterangan' => $leave->alasan,
            ];
        }

        return [
            'status' => AbsensiStatus::ALPHA->value,
            'jam_masuk' => null,
            'jam_keluar' => null,
            'lupa_checkout' => false,
            'keterangan' => 'Virtual Alfa (Belum ada catatan)',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotStudentSummary(PenempatanPKL $penempatan, int $bulan, int $tahun): array
    {
        $rekap = $this->absensiService->getRekapAbsensiBulanan($penempatan, $bulan, $tahun);
        $summary = $rekap['summary'] ?? [];
        $nilaiKehadiran = $this->penilaianService->calculateKehadiranScore($penempatan->id);
        $penilaian = $penempatan->penilaian()->first();

        return [
            'hadir' => (int) ($summary['hadir'] ?? 0),
            'terlambat' => (int) ($summary['terlambat'] ?? 0),
            'izin' => (int) ($summary['izin'] ?? 0),
            'sakit' => (int) ($summary['sakit'] ?? 0),
            'alfa' => (int) ($summary['alfa'] ?? 0),
            'total_hari' => (int) ($summary['total_hari'] ?? 0),
            'nilai_kehadiran' => $nilaiKehadiran,
            'nilai_akhir' => $penilaian?->nilai_akhir !== null ? (float) $penilaian->nilai_akhir : null,
        ];
    }
}
