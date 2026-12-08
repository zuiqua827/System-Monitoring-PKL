<?php

declare(strict_types=1);

namespace App\Repositories\Laporan;

use App\Exports\AbsensiExportStreamer;
use App\Models\PenempatanPKL;
use App\Repositories\Laporan\Interfaces\LaporanRepositoryInterface;
use App\Services\Interfaces\AbsensiServiceInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class LaporanRepository implements LaporanRepositoryInterface
{
    public function __construct(
        private readonly ?AbsensiServiceInterface $absensiService = null,
    ) {}

    private function getAbsensiService(): AbsensiServiceInterface
    {
        return $this->absensiService ?? app(AbsensiServiceInterface::class);
    }
    public function getPenempatanSummary(array $filters): LengthAwarePaginator|Collection
    {
        $query = PenempatanPKL::query()
            ->with([
                'siswa.kelas.jurusan',
                'guru',
                'dudi',
                'periodePKL',
                'penilaian'
            ])
            ->withCount(['absensi', 'aktivitas']);

        if (!empty($filters['guru_id'])) {
            $query->where('guru_id', $filters['guru_id']);
        }

        if (!empty($filters['dudi_id'])) {
            $query->where('dudi_id', $filters['dudi_id']);
        }

        if (!empty($filters['periode_id'])) {
            $query->where('periode_pkl_id', $filters['periode_id']);
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['jurusan_id'])) {
            $query->whereHas('siswa.kelas', function ($q) use ($filters) {
                $q->where('jurusan_id', $filters['jurusan_id']);
            });
        }

        if (!empty($filters['kelas_id'])) {
            $query->whereHas('siswa', function ($q) use ($filters) {
                $q->where('class_id', $filters['kelas_id']);
            });
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 15), 1), 100);

        return $query->paginate($perPage);
    }

    public function getSiswaReport(array $filters): LengthAwarePaginator|Collection
    {
        return $this->getPenempatanSummary($filters);
    }

    public function getSiswaSummaryStats(array $filters): array
    {
        $query = PenempatanPKL::query();

        if (!empty($filters['guru_id'])) {
            $query->where('guru_id', $filters['guru_id']);
        }

        if (!empty($filters['dudi_id'])) {
            $query->where('dudi_id', $filters['dudi_id']);
        }

        if (!empty($filters['periode_id'])) {
            $query->where('periode_pkl_id', $filters['periode_id']);
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['jurusan_id'])) {
            $query->whereHas('siswa.kelas', function ($query) use ($filters) {
                $query->where('jurusan_id', $filters['jurusan_id']);
            });
        }

        if (!empty($filters['kelas_id'])) {
            $query->whereHas('siswa', function ($query) use ($filters) {
                $query->where('class_id', $filters['kelas_id']);
            });
        }

        $stats = $query->selectRaw('
            COUNT(*) as total_siswa,
            SUM(CASE WHEN status = "aktif" THEN 1 ELSE 0 END) as aktif,
            SUM(CASE WHEN status = "selesai" THEN 1 ELSE 0 END) as selesai,
            SUM(CASE WHEN status = "dibatalkan" THEN 1 ELSE 0 END) as dibatalkan
        ')->first();

        return [
            'total_siswa' => (int) ($stats->total_siswa ?? 0),
            'aktif' => (int) ($stats->aktif ?? 0),
            'selesai' => (int) ($stats->selesai ?? 0),
            'dibatalkan' => (int) ($stats->dibatalkan ?? 0),
        ];
    }

    public function getAbsensiReport(array $filters): LengthAwarePaginator|Collection
    {
        $data = $this->getAbsensiService()->getLaporanAbsensiData($filters);

        return $this->paginateAbsensiRecords($data['records'], $filters);
    }

    public function getAbsensiReportWithStats(array $filters): array
    {
        $data = $this->getAbsensiService()->getLaporanAbsensiData($filters);

        return [
            'data' => $this->paginateAbsensiRecords($data['records'], $filters),
            'stats' => $data['stats'],
        ];
    }

    private function paginateAbsensiRecords(\Illuminate\Support\Collection $records, array $filters): LengthAwarePaginator
    {
        $perPage = min(max((int) ($filters['per_page'] ?? 15), 1), 100);
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $currentItems = $records->slice(($currentPage - 1) * $perPage, $perPage)->values();

        return new LengthAwarePaginator(
            $currentItems,
            $records->count(),
            $perPage,
            $currentPage,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'query' => request()->query(),
            ]
        );
    }

    public function getAbsensiSummaryStats(array $filters): array
    {
        $data = $this->getAbsensiService()->getLaporanAbsensiData($filters);

        return $data['stats'];
    }

    public function getAbsensiExportQuery(array $filters): \Illuminate\Database\Eloquent\Builder|AbsensiExportStreamer|iterable
    {
        $data = $this->getAbsensiService()->getLaporanAbsensiData($filters);
        return new AbsensiExportStreamer($data['records']);
    }

    public function getAbsensiReportForPdf(array $filters, int $limit = 500): Collection
    {
        $data = $this->getAbsensiService()->getLaporanAbsensiData($filters);
        // Sort ascending by tanggal for chronological PDF display
        $records = $data['records']->sortBy([
            ['tanggal', 'asc'],
            ['penempatan_pkl_id', 'asc'],
        ])->values();

        $items = $records->take($limit);
        return new Collection($items->all());
    }

    public function getAbsensiPdfFilterSummary(array $filters): array
    {
        $summary = [];

        if (!empty($filters['periode_id'])) {
            $periode = \App\Models\PeriodePKL::query()->find($filters['periode_id']);
            $summary[] = [
                'label' => 'Periode PKL',
                'value' => $periode?->nama ?? 'ID #'.$filters['periode_id'],
            ];
        }

        if (!empty($filters['jurusan_id'])) {
            $jurusan = \App\Models\Jurusan::query()->find($filters['jurusan_id']);
            $summary[] = [
                'label' => 'Jurusan',
                'value' => $jurusan?->nama ?? 'ID #'.$filters['jurusan_id'],
            ];
        }

        if (!empty($filters['kelas_id'])) {
            $kelas = \App\Models\Kelas::query()->find($filters['kelas_id']);
            $summary[] = [
                'label' => 'Kelas',
                'value' => $kelas?->nama ?? 'ID #'.$filters['kelas_id'],
            ];
        }

        if (!empty($filters['guru_id'])) {
            $guru = \App\Models\Guru::query()->find($filters['guru_id']);
            $summary[] = [
                'label' => 'Guru Pembimbing',
                'value' => $guru?->nama ?? 'ID #'.$filters['guru_id'],
            ];
        }

        if (!empty($filters['dudi_id'])) {
            $dudi = \App\Models\Dudi::query()->find($filters['dudi_id']);
            $summary[] = [
                'label' => 'DUDI',
                'value' => $dudi?->nama_perusahaan ?? 'ID #'.$filters['dudi_id'],
            ];
        }

        if (!empty($filters['tanggal_mulai'])) {
            $summary[] = [
                'label' => 'Tanggal Mulai',
                'value' => \Carbon\Carbon::parse($filters['tanggal_mulai'])->format('d/m/Y'),
            ];
        }

        if (!empty($filters['tanggal_akhir'])) {
            $summary[] = [
                'label' => 'Tanggal Akhir',
                'value' => \Carbon\Carbon::parse($filters['tanggal_akhir'])->format('d/m/Y'),
            ];
        }

        if (!empty($filters['status'])) {
            $summary[] = [
                'label' => 'Status Kehadiran',
                'value' => ucfirst((string) $filters['status']),
            ];
        }

        return $summary === []
            ? [['label' => 'Filter', 'value' => 'Semua data']]
            : $summary;
    }

    public function getSiswaExportQuery(array $filters): \Illuminate\Database\Eloquent\Builder
    {
        $query = \App\Models\PenempatanPKL::query()
            ->with([
                'siswa.kelas.jurusan',
                'guru',
                'dudi',
                'periodePKL',
            ]);

        $this->applySiswaFilters($query, $filters);

        $query->orderBy('id');

        return $query;
    }

    public function getSiswaReportForPdf(array $filters, int $limit): Collection
    {
        $query = PenempatanPKL::query()
            ->with([
                'siswa.kelas.jurusan',
                'guru',
                'dudi',
                'periodePKL',
            ]);

        if (!empty($filters['guru_id'])) {
            $query->where('guru_id', $filters['guru_id']);
        }

        if (!empty($filters['dudi_id'])) {
            $query->where('dudi_id', $filters['dudi_id']);
        }

        if (!empty($filters['periode_id'])) {
            $query->where('periode_pkl_id', $filters['periode_id']);
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['jurusan_id'])) {
            $query->whereHas('siswa.kelas', function ($query) use ($filters) {
                $query->where('jurusan_id', $filters['jurusan_id']);
            });
        }

        if (!empty($filters['kelas_id'])) {
            $query->whereHas('siswa', function ($query) use ($filters) {
                $query->where('class_id', $filters['kelas_id']);
            });
        }

        if (!empty($filters['search'])) {
            $search = trim((string) $filters['search']);

            $query->whereHas('siswa', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('nama', 'like', "%{$search}%")
                        ->orWhere('nis', 'like', "%{$search}%")
                        ->orWhere('nisn', 'like', "%{$search}%");
                });
            });
        }

        return $query->orderBy('id')->limit($limit)->get();
    }

    public function getSiswaPdfFilterSummary(array $filters): array
    {
        $summary = [];

        if (!empty($filters['periode_id'])) {
            $periode = \App\Models\PeriodePKL::query()->find($filters['periode_id']);
            $summary[] = [
                'label' => 'Periode PKL',
                'value' => $periode?->nama ?? 'ID #'.$filters['periode_id'],
            ];
        }

        if (!empty($filters['jurusan_id'])) {
            $jurusan = \App\Models\Jurusan::query()->find($filters['jurusan_id']);
            $summary[] = [
                'label' => 'Jurusan',
                'value' => $jurusan?->nama ?? 'ID #'.$filters['jurusan_id'],
            ];
        }

        if (!empty($filters['kelas_id'])) {
            $kelas = \App\Models\Kelas::query()->find($filters['kelas_id']);
            $summary[] = [
                'label' => 'Kelas',
                'value' => $kelas?->nama ?? 'ID #'.$filters['kelas_id'],
            ];
        }

        if (!empty($filters['guru_id'])) {
            $guru = \App\Models\Guru::query()->find($filters['guru_id']);
            $summary[] = [
                'label' => 'Guru Pembimbing',
                'value' => $guru?->nama ?? 'ID #'.$filters['guru_id'],
            ];
        }

        if (!empty($filters['dudi_id'])) {
            $dudi = \App\Models\Dudi::query()->find($filters['dudi_id']);
            $summary[] = [
                'label' => 'DUDI',
                'value' => $dudi?->nama_perusahaan ?? 'ID #'.$filters['dudi_id'],
            ];
        }

        if (!empty($filters['status'])) {
            $summary[] = [
                'label' => 'Status PKL',
                'value' => ucfirst((string) $filters['status']),
            ];
        }

        if (!empty($filters['search'])) {
            $summary[] = [
                'label' => 'Pencarian',
                'value' => trim((string) $filters['search']),
            ];
        }

        return $summary === []
            ? [['label' => 'Filter', 'value' => 'Semua data']]
            : $summary;
    }

    private function applySiswaFilters($query, array $filters): void
    {
        if (!empty($filters['guru_id'])) {
            $query->where('guru_id', $filters['guru_id']);
        }
        if (!empty($filters['dudi_id'])) {
            $query->where('dudi_id', $filters['dudi_id']);
        }
        if (!empty($filters['periode_id'])) {
            $query->where('periode_pkl_id', $filters['periode_id']);
        }
        if (!empty($filters['jurusan_id'])) {
            $query->whereHas('siswa.kelas', function ($q2) use ($filters) {
                $q2->where('jurusan_id', $filters['jurusan_id']);
            });
        }
        if (!empty($filters['kelas_id'])) {
            $query->whereHas('siswa', function ($q2) use ($filters) {
                $q2->where('class_id', $filters['kelas_id']);
            });
        }
        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
    }

    private function applyAbsensiFilters($query, array $filters): void
    {
        $query->whereHas('penempatanPKL', function ($q) use ($filters) {
            if (!empty($filters['guru_id'])) {
                $q->where('guru_id', $filters['guru_id']);
            }
            if (!empty($filters['siswa_id'])) {
                $q->where('siswa_id', $filters['siswa_id']);
            }
            if (!empty($filters['dudi_id'])) {
                $q->where('dudi_id', $filters['dudi_id']);
            }
            if (!empty($filters['periode_id'])) {
                $q->where('periode_pkl_id', $filters['periode_id']);
            }
            if (!empty($filters['jurusan_id'])) {
                $q->whereHas('siswa.kelas', function ($q2) use ($filters) {
                    $q2->where('jurusan_id', $filters['jurusan_id']);
                });
            }
            if (!empty($filters['kelas_id'])) {
                $q->whereHas('siswa', function ($q2) use ($filters) {
                    $q2->where('class_id', $filters['kelas_id']);
                });
            }
        });

        if (!empty($filters['tanggal_mulai'])) {
            $query->whereDate('tanggal', '>=', $filters['tanggal_mulai']);
        }
        if (!empty($filters['tanggal_akhir'])) {
            $query->whereDate('tanggal', '<=', $filters['tanggal_akhir']);
        }
        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
    }

    public function getAktivitasReport(array $filters): LengthAwarePaginator|Collection
    {
        $query = \App\Models\Aktivitas::query()
            ->with([
                'penempatanPKL.siswa.kelas.jurusan',
                'penempatanPKL.guru',
                'penempatanPKL.dudi',
                'penempatanPKL.periodePKL',
            ]);

        $this->applyAktivitasFilters($query, $filters);

        $query->orderBy('tanggal', 'desc')->orderByDesc('id');

        $perPage = min(max((int) ($filters['per_page'] ?? 15), 1), 100);

        return $query->paginate($perPage);
    }

    public function getAktivitasSummaryStats(array $filters): array
    {
        $query = \App\Models\Aktivitas::query();

        $this->applyAktivitasFilters($query, $filters);

        $stats = $query->selectRaw("
            COUNT(DISTINCT penempatan_pkl_id) as total_siswa,
            COUNT(*) as total_aktivitas,
            SUM(CASE WHEN status = 'menunggu_validasi' THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN status = 'disetujui' THEN 1 ELSE 0 END) as approved,
            SUM(CASE WHEN status = 'ditolak' THEN 1 ELSE 0 END) as rejected
        ")->first();

        if (!$stats) {
            return [
                'total_siswa' => 0, 'total_aktivitas' => 0,
                'pending' => 0, 'approved' => 0, 'rejected' => 0,
            ];
        }

        return [
            'total_siswa' => (int) $stats->total_siswa,
            'total_aktivitas' => (int) $stats->total_aktivitas,
            'pending' => (int) $stats->pending,
            'approved' => (int) $stats->approved,
            'rejected' => (int) $stats->rejected,
        ];
    }

    public function getAktivitasExportQuery(array $filters): \Illuminate\Database\Eloquent\Builder
    {
        $query = \App\Models\Aktivitas::query()
            ->with([
                'penempatanPKL.siswa.kelas.jurusan',
                'penempatanPKL.guru',
                'penempatanPKL.dudi',
                'penempatanPKL.periodePKL',
            ]);

        $this->applyAktivitasFilters($query, $filters);

        return $query
            ->orderByDesc('tanggal')
            ->orderByDesc('id');
    }

    public function getAktivitasReportForPdf(array $filters, int $limit): Collection
    {
        $query = \App\Models\Aktivitas::query()
            ->with([
                'penempatanPKL.siswa.kelas.jurusan',
                'penempatanPKL.guru',
                'penempatanPKL.dudi',
                'penempatanPKL.periodePKL',
            ]);

        $this->applyAktivitasFilters($query, $filters);

        return $query->orderBy('tanggal', 'asc')->orderBy('id')->limit($limit)->get();
    }

    public function getAktivitasPdfFilterSummary(array $filters): array
    {
        $summary = [];

        if (!empty($filters['periode_id'])) {
            $periode = \App\Models\PeriodePKL::query()->find($filters['periode_id']);
            $summary[] = [
                'label' => 'Periode PKL',
                'value' => $periode?->nama ?? 'ID #'.$filters['periode_id'],
            ];
        }

        if (!empty($filters['jurusan_id'])) {
            $jurusan = \App\Models\Jurusan::query()->find($filters['jurusan_id']);
            $summary[] = [
                'label' => 'Jurusan',
                'value' => $jurusan?->nama ?? 'ID #'.$filters['jurusan_id'],
            ];
        }

        if (!empty($filters['kelas_id'])) {
            $kelas = \App\Models\Kelas::query()->find($filters['kelas_id']);
            $summary[] = [
                'label' => 'Kelas',
                'value' => $kelas?->nama ?? 'ID #'.$filters['kelas_id'],
            ];
        }

        if (!empty($filters['guru_id'])) {
            $guru = \App\Models\Guru::query()->find($filters['guru_id']);
            $summary[] = [
                'label' => 'Guru Pembimbing',
                'value' => $guru?->nama ?? 'ID #'.$filters['guru_id'],
            ];
        }

        if (!empty($filters['dudi_id'])) {
            $dudi = \App\Models\Dudi::query()->find($filters['dudi_id']);
            $summary[] = [
                'label' => 'DUDI',
                'value' => $dudi?->nama_perusahaan ?? 'ID #'.$filters['dudi_id'],
            ];
        }

        if (!empty($filters['tanggal_mulai'])) {
            $summary[] = [
                'label' => 'Tanggal Mulai',
                'value' => \Carbon\Carbon::parse($filters['tanggal_mulai'])->format('d/m/Y'),
            ];
        }

        if (!empty($filters['tanggal_akhir'])) {
            $summary[] = [
                'label' => 'Tanggal Akhir',
                'value' => \Carbon\Carbon::parse($filters['tanggal_akhir'])->format('d/m/Y'),
            ];
        }

        if (!empty($filters['status'])) {
            $statusLabel = match(strtolower((string) $filters['status'])) {
                'pending', 'menunggu_validasi' => 'Menunggu Validasi',
                'approved', 'disetujui' => 'Disetujui',
                'rejected', 'ditolak' => 'Ditolak',
                'draft' => 'Draft',
                default => ucfirst((string) $filters['status']),
            };
            $summary[] = [
                'label' => 'Status Aktivitas',
                'value' => $statusLabel,
            ];
        }

        return $summary === []
            ? [['label' => 'Filter', 'value' => 'Semua data']]
            : $summary;
    }

    private function applyAktivitasFilters($query, array $filters): void
    {
        $query->whereHas('penempatanPKL', function ($q) use ($filters) {
            $q->where('status', '!=', 'dibatalkan');
            if (!empty($filters['guru_id'])) {
                $q->where('guru_id', $filters['guru_id']);
            }
            if (!empty($filters['siswa_id'])) {
                $q->where('siswa_id', $filters['siswa_id']);
            }
            if (!empty($filters['dudi_id'])) {
                $q->where('dudi_id', $filters['dudi_id']);
            }
            if (!empty($filters['periode_id'])) {
                $q->where('periode_pkl_id', $filters['periode_id']);
            }
            if (!empty($filters['jurusan_id'])) {
                $q->whereHas('siswa.kelas', function ($q2) use ($filters) {
                    $q2->where('jurusan_id', $filters['jurusan_id']);
                });
            }
            if (!empty($filters['kelas_id'])) {
                $q->whereHas('siswa', function ($q2) use ($filters) {
                    $q2->where('class_id', $filters['kelas_id']);
                });
            }
        });

        if (!empty($filters['tanggal_mulai'])) {
            $query->whereDate('tanggal', '>=', $filters['tanggal_mulai']);
        }
        if (!empty($filters['tanggal_akhir'])) {
            $query->whereDate('tanggal', '<=', $filters['tanggal_akhir']);
        }
        if (!empty($filters['status'])) {
            $normalizedStatus = match(strtolower((string) $filters['status'])) {
                'pending' => 'menunggu_validasi',
                'approved' => 'disetujui',
                'rejected' => 'ditolak',
                default => (string) $filters['status'],
            };
            $query->where('status', $normalizedStatus);
        }
    }

    public function getPenilaianReport(array $filters): LengthAwarePaginator|Collection
    {
        $query = \App\Models\Penilaian::query()
            ->with([
                'penempatanPKL.siswa.kelas.jurusan',
                'penempatanPKL.guru',
                'penempatanPKL.dudi',
                'penempatanPKL.periodePKL',
            ]);

        $this->applyPenilaianFilters($query, $filters);

        $query->orderBy('tanggal_penilaian', 'desc')->orderByDesc('id');

        $perPage = min(max((int) ($filters['per_page'] ?? 15), 1), 100);

        return $query->paginate($perPage);
    }

    public function getPenilaianSummaryStats(array $filters): array
    {
        $query = \App\Models\Penilaian::query();

        $this->applyPenilaianFilters($query, $filters);

        $stats = $query->selectRaw("
            COUNT(DISTINCT penempatan_pkl_id) as total_siswa,
            COUNT(*) as total_penilaian,
            SUM(CASE WHEN status = 'final' THEN 1 ELSE 0 END) as final,
            SUM(CASE WHEN status != 'final' THEN 1 ELSE 0 END) as draft,
            SUM(CASE WHEN predikat IN ('A+', 'A') THEN 1 ELSE 0 END) as predikat_a,
            SUM(CASE WHEN predikat = 'A+' THEN 1 ELSE 0 END) as predikat_a_plus,
            SUM(CASE WHEN predikat = 'B' THEN 1 ELSE 0 END) as predikat_b,
            SUM(CASE WHEN predikat = 'C' THEN 1 ELSE 0 END) as predikat_c,
            SUM(CASE WHEN predikat IN ('D', 'E') THEN 1 ELSE 0 END) as predikat_d,
            AVG(nilai_akhir) as rata_rata_nilai
        ")->first();

        if (!$stats) {
            return [
                'total_siswa' => 0, 'total_penilaian' => 0, 'belum_dinilai' => 0,
                'final' => 0, 'draft' => 0,
                'predikat_a' => 0, 'predikat_a_plus' => 0, 'predikat_b' => 0, 'predikat_c' => 0, 'predikat_d' => 0,
                'rata_rata_nilai' => 0.0,
            ];
        }

        return [
            'total_siswa' => (int) $stats->total_siswa,
            'total_penilaian' => (int) $stats->total_penilaian,
            'belum_dinilai' => 0,
            'final' => (int) $stats->final,
            'draft' => (int) $stats->draft,
            'predikat_a' => (int) $stats->predikat_a,
            'predikat_a_plus' => (int) ($stats->predikat_a_plus ?? 0),
            'predikat_b' => (int) $stats->predikat_b,
            'predikat_c' => (int) $stats->predikat_c,
            'predikat_d' => (int) $stats->predikat_d,
            'rata_rata_nilai' => (float) ($stats->rata_rata_nilai ?? 0),
        ];
    }

    public function getGuruPenilaianReportData(int $guruId, array $filters): array
    {
        return $this->buildPlacementPenilaianReportData('guru_id', $guruId, $filters);
    }

    public function getDudiPenilaianReportData(int $dudiId, array $filters): array
    {
        return $this->buildPlacementPenilaianReportData('dudi_id', $dudiId, $filters);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{data: LengthAwarePaginator<int, \App\Models\PenempatanPKL>, stats: array<string, int|float>}
     */
    private function buildPlacementPenilaianReportData(string $scopeColumn, int $scopeId, array $filters): array
    {
        $baseQuery = PenempatanPKL::query()
            ->where("penempatan_pkl.{$scopeColumn}", $scopeId)
            ->where('penempatan_pkl.status', '!=', 'dibatalkan');

        if (!empty($filters['periode_id'])) {
            $baseQuery->where('penempatan_pkl.periode_pkl_id', $filters['periode_id']);
        }
        if (!empty($filters['jurusan_id'])) {
            $baseQuery->whereHas('siswa.kelas', function ($q) use ($filters): void {
                $q->where('jurusan_id', $filters['jurusan_id']);
            });
        }
        if (!empty($filters['kelas_id'])) {
            $baseQuery->whereHas('siswa', function ($q) use ($filters): void {
                $q->where('class_id', $filters['kelas_id']);
            });
        }
        if (!empty($filters['search']) && is_string($filters['search'])) {
            $keyword = trim($filters['search']);
            if ($keyword !== '') {
                $baseQuery->where(function ($q) use ($keyword): void {
                    $q->whereHas('siswa', function ($sq) use ($keyword): void {
                        $sq->where('nama', 'like', "%{$keyword}%")
                            ->orWhere('nis', 'like', "%{$keyword}%");
                    })->orWhereHas('dudi', function ($dq) use ($keyword): void {
                        $dq->where('nama_perusahaan', 'like', "%{$keyword}%");
                    })->orWhereHas('guru', function ($gq) use ($keyword): void {
                        $gq->where('nama', 'like', "%{$keyword}%");
                    });
                });
            }
        }

        $statusFilter = is_string($filters['status'] ?? null) ? trim((string) $filters['status']) : '';
        if ($statusFilter === 'belum_dinilai') {
            $baseQuery->whereDoesntHave('penilaian');
        } elseif ($statusFilter !== '') {
            $baseQuery->whereHas('penilaian', fn ($pq) => $pq->where('status', $statusFilter));
        }

        if (!empty($filters['tanggal_mulai']) || !empty($filters['tanggal_akhir'])) {
            $baseQuery->whereHas('penilaian', function ($pq) use ($filters): void {
                if (!empty($filters['tanggal_mulai'])) {
                    $pq->whereDate('tanggal_penilaian', '>=', $filters['tanggal_mulai']);
                }
                if (!empty($filters['tanggal_akhir'])) {
                    $pq->whereDate('tanggal_penilaian', '<=', $filters['tanggal_akhir']);
                }
            });
        }

        $statsRow = (clone $baseQuery)
            ->leftJoin('penilaian as p', function ($join): void {
                $join->on('p.penempatan_pkl_id', '=', 'penempatan_pkl.id')
                    ->whereNull('p.deleted_at');
            })
            ->selectRaw("
                COUNT(*) as total_siswa,
                SUM(CASE WHEN p.id IS NOT NULL THEN 1 ELSE 0 END) as total_penilaian,
                SUM(CASE WHEN p.id IS NULL THEN 1 ELSE 0 END) as belum_dinilai,
                SUM(CASE WHEN p.status = 'final' THEN 1 ELSE 0 END) as final_count,
                SUM(CASE WHEN p.status = 'draft' THEN 1 ELSE 0 END) as draft_count,
                SUM(CASE WHEN p.predikat IN ('A+', 'A') THEN 1 ELSE 0 END) as predikat_a,
                SUM(CASE WHEN p.predikat = 'A+' THEN 1 ELSE 0 END) as predikat_a_plus,
                SUM(CASE WHEN p.predikat = 'B' THEN 1 ELSE 0 END) as predikat_b,
                SUM(CASE WHEN p.predikat = 'C' THEN 1 ELSE 0 END) as predikat_c,
                SUM(CASE WHEN p.predikat IN ('D', 'E') THEN 1 ELSE 0 END) as predikat_d,
                AVG(p.nilai_akhir) as rata_rata_nilai
            ")
            ->first();

        $perPage = min(max((int) ($filters['per_page'] ?? 15), 1), 100);

        $data = $baseQuery
            ->with([
                'siswa.kelas.jurusan',
                'guru',
                'dudi',
                'periodePKL',
                'penilaian.dinilaiOleh',
            ])
            ->leftJoin('penilaian as p_sort', function ($join): void {
                $join->on('p_sort.penempatan_pkl_id', '=', 'penempatan_pkl.id')
                    ->whereNull('p_sort.deleted_at');
            })
            ->select('penempatan_pkl.*')
            ->orderByRaw("CASE WHEN p_sort.status = 'final' THEN 0 WHEN p_sort.status = 'draft' THEN 1 ELSE 2 END ASC")
            ->orderByRaw('COALESCE(p_sort.tanggal_penilaian, penempatan_pkl.created_at) DESC')
            ->orderByDesc('penempatan_pkl.id')
            ->paginate($perPage);

        return [
            'data' => $data,
            'stats' => [
                'total_siswa' => (int) ($statsRow->total_siswa ?? 0),
                'total_penilaian' => (int) ($statsRow->total_penilaian ?? 0),
                'belum_dinilai' => (int) ($statsRow->belum_dinilai ?? 0),
                'final' => (int) ($statsRow->final_count ?? 0),
                'draft' => (int) ($statsRow->draft_count ?? 0),
                'predikat_a' => (int) ($statsRow->predikat_a ?? 0),
                'predikat_a_plus' => (int) ($statsRow->predikat_a_plus ?? 0),
                'predikat_b' => (int) ($statsRow->predikat_b ?? 0),
                'predikat_c' => (int) ($statsRow->predikat_c ?? 0),
                'predikat_d' => (int) ($statsRow->predikat_d ?? 0),
                'rata_rata_nilai' => (float) ($statsRow->rata_rata_nilai ?? 0),
            ],
        ];
    }

    private function applyPenilaianFilters($query, array $filters): void
    {
        $query->whereHas('penempatanPKL', function ($q) use ($filters) {
            $q->where('status', '!=', 'dibatalkan');
            if (!empty($filters['guru_id'])) {
                $q->where('guru_id', $filters['guru_id']);
            }
            if (!empty($filters['siswa_id'])) {
                $q->where('siswa_id', $filters['siswa_id']);
            }
            if (!empty($filters['dudi_id'])) {
                $q->where('dudi_id', $filters['dudi_id']);
            }
            if (!empty($filters['periode_id'])) {
                $q->where('periode_pkl_id', $filters['periode_id']);
            }
            if (!empty($filters['jurusan_id'])) {
                $q->whereHas('siswa.kelas', function ($q2) use ($filters) {
                    $q2->where('jurusan_id', $filters['jurusan_id']);
                });
            }
            if (!empty($filters['kelas_id'])) {
                $q->whereHas('siswa', function ($q2) use ($filters) {
                    $q2->where('class_id', $filters['kelas_id']);
                });
            }
        });

        if (!empty($filters['tanggal_mulai'])) {
            $query->whereDate('tanggal_penilaian', '>=', $filters['tanggal_mulai']);
        }
        if (!empty($filters['tanggal_akhir'])) {
            $query->whereDate('tanggal_penilaian', '<=', $filters['tanggal_akhir']);
        }
        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
    }
}
