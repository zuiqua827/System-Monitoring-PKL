<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Absensi;
use App\Models\AbsensiReconciliation;
use App\Models\Aktivitas;
use App\Models\AuditLog;
use App\Models\Dudi;
use App\Models\HariLibur;
use App\Models\PenempatanPKL;
use App\Models\PengajuanKetidakhadiran;
use App\Models\User;
use App\Services\Interfaces\AbsensiServiceInterface;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ArsipBulananService
{
    public function __construct(
        private readonly AbsensiServiceInterface $absensiService,
    ) {}

    /**
     * Get the current active period in the PKL timezone.
     *
     * @return array{bulan: int, tahun: int, label: string}
     */
    public function getActivePeriod(): array
    {
        $timezone = (string) config('pkl.absensi.timezone', config('app.timezone', 'Asia/Jakarta'));
        $now = Carbon::now($timezone);

        return [
            'bulan' => (int) $now->month,
            'tahun' => (int) $now->year,
            'label' => $this->formatMonthYear($now),
        ];
    }

    /**
     * Build a list of selectable historical + active periods without duplicating data.
     *
     * @return list<array{bulan: int, tahun: int, label: string}>
     */
    public function getAvailablePeriods(): array
    {
        $timezone = (string) config('pkl.absensi.timezone', config('app.timezone', 'Asia/Jakarta'));
        $now = Carbon::now($timezone);
        $keys = [
            sprintf('%04d-%02d', $now->year, $now->month) => true,
            '2026-12' => true,
        ];

        $collectDates = function ($dates) use (&$keys, $timezone): void {
            foreach ($dates as $date) {
                if ($date === null) {
                    continue;
                }
                $c = $date instanceof Carbon ? $date->copy()->timezone($timezone) : Carbon::parse((string) $date, $timezone);
                $keys[$c->format('Y-m')] = true;
            }
        };

        $collectDates(Absensi::query()->select('tanggal')->distinct()->pluck('tanggal'));
        $collectDates(Aktivitas::query()->select('tanggal')->distinct()->pluck('tanggal'));
        $collectDates(PengajuanKetidakhadiran::query()->select('tanggal')->distinct()->pluck('tanggal'));

        $ymList = array_keys($keys);
        rsort($ymList);

        $periods = [];
        foreach ($ymList as $ym) {
            [$y, $m] = explode('-', $ym);
            $c = Carbon::createFromDate((int) $y, (int) $m, 1, $timezone);
            $periods[] = [
                'bulan' => (int) $m,
                'tahun' => (int) $y,
                'label' => $this->formatMonthYear($c),
            ];
        }

        return $periods;
    }

    /**
     * Get DUDI filter options strictly scoped to the current user's role.
     *
     * @return Collection<int, Dudi>
     */
    public function getDudiOptions(User $user): Collection
    {
        if ($user->hasRole('Super Admin')) {
            return Dudi::query()->orderBy('nama_perusahaan')->get(['id', 'nama_perusahaan']);
        }

        if ($user->hasRole('Guru')) {
            $guru = $user->guru;
            if ($guru === null) {
                return collect();
            }

            $dudiIds = PenempatanPKL::query()
                ->where('guru_id', $guru->id)
                ->where('status', '!=', 'dibatalkan')
                ->pluck('dudi_id')
                ->unique()
                ->all();

            return Dudi::query()
                ->whereIn('id', $dudiIds)
                ->orderBy('nama_perusahaan')
                ->get(['id', 'nama_perusahaan']);
        }

        if ($user->hasRole('DUDI')) {
            $dudi = $user->getEffectiveDudi();

            return $dudi !== null ? collect([$dudi]) : collect();
        }

        if ($user->hasRole('Siswa')) {
            $siswa = $user->siswa;
            if ($siswa === null) {
                return collect();
            }

            $dudiIds = PenempatanPKL::query()
                ->where('siswa_id', $siswa->id)
                ->where('status', '!=', 'dibatalkan')
                ->pluck('dudi_id')
                ->unique()
                ->all();

            return Dudi::query()
                ->whereIn('id', $dudiIds)
                ->orderBy('nama_perusahaan')
                ->get(['id', 'nama_perusahaan']);
        }

        return collect();
    }

    /**
     * List logical monthly archive summaries scoped by RBAC, month, year, search, and DUDI.
     *
     * @return array{
     *     bulan: int,
     *     tahun: int,
     *     period_label: string,
     *     is_active_period: bool,
     *     rows: list<array<string, mixed>>,
     *     totals: array<string, int|float>
     * }
     */
    public function getArchiveIndex(
        User $user,
        int $bulan,
        int $tahun,
        ?string $search = null,
        ?int $dudiId = null,
    ): array {
        $timezone = (string) config('pkl.absensi.timezone', config('app.timezone', 'Asia/Jakarta'));
        $periodDate = Carbon::createFromDate($tahun, $bulan, 1, $timezone);
        $active = $this->getActivePeriod();

        $query = PenempatanPKL::query()
            ->with(['siswa.kelas.jurusan', 'dudi', 'guru', 'periodePKL', 'penilaian'])
            ->where('status', '!=', 'dibatalkan');

        if ($user->hasRole('Super Admin')) {
            // Unscoped across all placements
        } elseif ($user->hasRole('Guru')) {
            $guru = $user->guru;
            if ($guru === null) {
                abort(403, 'Data guru tidak ditemukan.');
            }
            $query->where('guru_id', $guru->id);
        } elseif ($user->hasRole('DUDI')) {
            $dudi = $user->getEffectiveDudi();
            if ($dudi === null) {
                abort(403, 'Data DUDI tidak ditemukan.');
            }
            $query->where('dudi_id', $dudi->id);
            $dudiId = $dudi->id;
        } elseif ($user->hasRole('Siswa')) {
            $siswa = $user->siswa;
            if ($siswa === null) {
                abort(403, 'Data siswa tidak ditemukan.');
            }
            $query->where('siswa_id', $siswa->id);
        } else {
            abort(403, 'Anda tidak memiliki akses ke arsip bulanan.');
        }

        if ($dudiId !== null && $dudiId > 0) {
            $query->where('dudi_id', $dudiId);
        }

        $search = $search !== null ? trim($search) : null;
        if ($search !== null && $search !== '') {
            $term = mb_strtolower($search);
            $query->whereHas('siswa', function ($q) use ($term): void {
                $q->whereRaw('LOWER(nama) LIKE ?', ["%{$term}%"])
                    ->orWhereRaw('LOWER(nis) LIKE ?', ["%{$term}%"]);
            });
        }

        $penempatans = $query->orderBy('id')->get();
        $penempatanIds = $penempatans->pluck('id')->all();

        $aktivitasStats = collect();
        $reconStats = collect();

        if ($penempatanIds !== []) {
            $aktivitasStats = Aktivitas::query()
                ->whereIn('penempatan_pkl_id', $penempatanIds)
                ->whereYear('tanggal', $tahun)
                ->whereMonth('tanggal', $bulan)
                ->selectRaw("
                    penempatan_pkl_id,
                    COUNT(*) as total_jurnal,
                    SUM(CASE WHEN status = 'disetujui' THEN 1 ELSE 0 END) as jurnal_disetujui,
                    SUM(CASE WHEN foto_kegiatan IS NOT NULL AND foto_kegiatan != '' THEN 1 ELSE 0 END) as total_dokumentasi
                ")
                ->groupBy('penempatan_pkl_id')
                ->get()
                ->keyBy('penempatan_pkl_id');

            $reconStats = AbsensiReconciliation::query()
                ->whereIn('penempatan_pkl_id', $penempatanIds)
                ->where('tahun', $tahun)
                ->where('bulan', $bulan)
                ->selectRaw("
                    penempatan_pkl_id,
                    SUM(CASE WHEN status_verifikasi = 'perlu_verifikasi' THEN 1 ELSE 0 END) as perlu_verifikasi,
                    SUM(CASE WHEN status_verifikasi = 'menunggu_persetujuan' THEN 1 ELSE 0 END) as menunggu_persetujuan,
                    SUM(CASE WHEN status_verifikasi = 'terverifikasi' THEN 1 ELSE 0 END) as terverifikasi
                ")
                ->groupBy('penempatan_pkl_id')
                ->get()
                ->keyBy('penempatan_pkl_id');
        }

        $rows = [];
        $totals = [
            'siswa' => 0,
            'hadir' => 0,
            'terlambat' => 0,
            'sakit' => 0,
            'izin' => 0,
            'alfa' => 0,
            'jurnal' => 0,
            'dokumentasi' => 0,
        ];

        $startStr = $periodDate->copy()->startOfMonth()->toDateString();
        $endStr = $periodDate->copy()->endOfMonth()->toDateString();

        foreach ($penempatans as $penempatan) {
            $calc = $this->absensiService->calculateAttendance($penempatan->id, $startStr, $endStr);
            $summary = $calc['summary'] ?? [];
            $attendance = [
                'hadir' => (int) ($summary['hadir'] ?? 0),
                'tepat_waktu' => (int) ($summary['hadir'] ?? 0),
                'terlambat' => (int) ($summary['terlambat'] ?? 0) + (int) ($summary['sangat_terlambat'] ?? 0),
                'sakit' => (int) ($summary['sakit'] ?? 0),
                'izin' => (int) ($summary['izin'] ?? 0),
                'alfa' => (int) ($summary['alfa'] ?? $summary['alpha'] ?? 0),
                'total_hari_wajib' => (int) ($summary['total_hari_wajib'] ?? 0),
                'persentase_kehadiran' => (float) ($summary['hadir_pct'] ?? 0.0),
            ];
            $akt = $aktivitasStats->get($penempatan->id);
            $rec = $reconStats->get($penempatan->id);

            $totalJurnal = (int) ($akt->total_jurnal ?? 0);
            $jurnalDisetujui = (int) ($akt->jurnal_disetujui ?? 0);
            $totalDokumentasi = (int) ($akt->total_dokumentasi ?? 0);

            $rows[] = [
                'penempatan' => $penempatan,
                'attendance' => $attendance,
                'total_jurnal' => $totalJurnal,
                'jurnal_disetujui' => $jurnalDisetujui,
                'total_dokumentasi' => $totalDokumentasi,
                'reconciliation' => [
                    'perlu_verifikasi' => (int) ($rec->perlu_verifikasi ?? 0),
                    'menunggu_persetujuan' => (int) ($rec->menunggu_persetujuan ?? 0),
                    'terverifikasi' => (int) ($rec->terverifikasi ?? 0),
                ],
                'penilaian' => $penempatan->penilaian,
            ];

            $totals['siswa']++;
            $totals['hadir'] += $attendance['hadir'];
            $totals['terlambat'] += $attendance['terlambat'];
            $totals['sakit'] += $attendance['sakit'];
            $totals['izin'] += $attendance['izin'];
            $totals['alfa'] += $attendance['alfa'];
            $totals['jurnal'] += $totalJurnal;
            $totals['dokumentasi'] += $totalDokumentasi;
        }

        return [
            'bulan' => $bulan,
            'tahun' => $tahun,
            'period_label' => $this->formatMonthYear($periodDate),
            'is_active_period' => $bulan === $active['bulan'] && $tahun === $active['tahun'],
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    /**
     * Load complete logical monthly archive detail for a single placement with strict RBAC.
     *
     * @return array<string, mixed>
     */
    public function getArchiveDetail(User $user, int $penempatanId, int $bulan, int $tahun): array
    {
        $penempatan = PenempatanPKL::with([
            'siswa.kelas.jurusan',
            'dudi',
            'guru',
            'periodePKL',
            'penilaian.dinilaiOleh',
        ])->findOrFail($penempatanId);

        $this->assertCanAccessPlacement($user, $penempatan);

        $timezone = (string) config('pkl.absensi.timezone', config('app.timezone', 'Asia/Jakarta'));
        $periodDate = Carbon::createFromDate($tahun, $bulan, 1, $timezone);
        $startStr = $periodDate->copy()->startOfMonth()->toDateString();
        $endStr = $periodDate->copy()->endOfMonth()->toDateString();

        $calc = $this->absensiService->calculateAttendance($penempatan->id, $startStr, $endStr);
        $summary = $calc['summary'] ?? [];
        $attendanceSummary = [
            'hadir' => (int) ($summary['hadir'] ?? 0),
            'tepat_waktu' => (int) ($summary['hadir'] ?? 0),
            'terlambat' => (int) ($summary['terlambat'] ?? 0) + (int) ($summary['sangat_terlambat'] ?? 0),
            'sakit' => (int) ($summary['sakit'] ?? 0),
            'izin' => (int) ($summary['izin'] ?? 0),
            'alfa' => (int) ($summary['alfa'] ?? $summary['alpha'] ?? 0),
            'total_hari_wajib' => (int) ($summary['total_hari_wajib'] ?? 0),
            'persentase_kehadiran' => (float) ($summary['hadir_pct'] ?? 0.0),
        ];

        $absensis = Absensi::query()
            ->where('penempatan_pkl_id', $penempatan->id)
            ->whereDate('tanggal', '>=', $startStr)
            ->whereDate('tanggal', '<=', $endStr)
            ->orderBy('tanggal')
            ->get();

        $ketidakhadiran = PengajuanKetidakhadiran::query()
            ->where('penempatan_pkl_id', $penempatan->id)
            ->whereDate('tanggal', '>=', $startStr)
            ->whereDate('tanggal', '<=', $endStr)
            ->orderBy('tanggal')
            ->get();

        $aktivitas = Aktivitas::query()
            ->where('penempatan_pkl_id', $penempatan->id)
            ->whereDate('tanggal', '>=', $startStr)
            ->whereDate('tanggal', '<=', $endStr)
            ->orderBy('tanggal')
            ->orderBy('id')
            ->get();

        $dokumentasi = $aktivitas->filter(fn (Aktivitas $a): bool => ! empty($a->foto_kegiatan))->values();

        $reconciliations = AbsensiReconciliation::with(['requester', 'approver'])
            ->where('penempatan_pkl_id', $penempatan->id)
            ->where('tahun', $tahun)
            ->where('bulan', $bulan)
            ->orderBy('tanggal')
            ->get();

        $holidays = HariLibur::query()
            ->whereDate('tanggal', '>=', $startStr)
            ->whereDate('tanggal', '<=', $endStr)
            ->orderBy('tanggal')
            ->get();

        $reconIds = $reconciliations->pluck('id')->all();
        $auditLogs = $reconIds !== []
            ? AuditLog::with('user')
                ->where('table_name', 'absensi_reconciliations')
                ->whereIn('record_id', $reconIds)
                ->latest('id')
                ->get()
            : collect();

        return [
            'penempatan' => $penempatan,
            'bulan' => $bulan,
            'tahun' => $tahun,
            'period_label' => $this->formatMonthYear($periodDate),
            'attendance_summary' => $attendanceSummary,
            'absensis' => $absensis,
            'ketidakhadiran' => $ketidakhadiran,
            'aktivitas' => $aktivitas,
            'dokumentasi' => $dokumentasi,
            'reconciliations' => $reconciliations,
            'holidays' => $holidays,
            'audit_logs' => $auditLogs,
            'penilaian' => $penempatan->penilaian,
        ];
    }

    private function assertCanAccessPlacement(User $user, PenempatanPKL $penempatan): void
    {
        if ($user->hasRole('Super Admin')) {
            return;
        }

        if ($user->hasRole('Guru')) {
            $guru = $user->guru;
            if ($guru !== null && $penempatan->guru_id === $guru->id) {
                return;
            }
            abort(403, 'Anda tidak berwenang mengakses arsip siswa yang bukan bimbingan Anda.');
        }

        if ($user->hasRole('DUDI')) {
            $dudi = $user->getEffectiveDudi();
            if ($dudi !== null && $penempatan->dudi_id === $dudi->id) {
                return;
            }
            abort(403, 'Anda tidak berwenang mengakses arsip siswa dari DUDI lain.');
        }

        if ($user->hasRole('Siswa')) {
            $siswa = $user->siswa;
            if ($siswa !== null && $penempatan->siswa_id === $siswa->id) {
                return;
            }
            abort(403, 'Anda hanya dapat mengakses arsip bulanan milik Anda sendiri.');
        }

        abort(403, 'Anda tidak memiliki hak akses ke arsip bulanan.');
    }

    private function formatMonthYear(Carbon $date): string
    {
        $localized = $date->copy();
        $localized->locale('id');

        return $localized->translatedFormat('F Y');
    }
}
