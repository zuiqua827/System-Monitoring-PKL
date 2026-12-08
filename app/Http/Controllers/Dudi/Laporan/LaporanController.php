<?php

declare(strict_types=1);

namespace App\Http\Controllers\Dudi\Laporan;

use App\Exports\AbsensiReportExcelExporter;
use App\Exports\AktivitasReportExcelExporter;
use App\Http\Controllers\Controller;
use App\Models\Dudi;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\PeriodePKL;
use App\Services\Laporan\Interfaces\LaporanServiceInterface;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LaporanController extends Controller
{
    public function __construct(
        private readonly LaporanServiceInterface $laporanService,
    ) {}

    private function resolveDudi(): Dudi
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        $dudi = $user?->getEffectiveDudi();

        if ($dudi === null) {
            abort(403, 'Akses ditolak. Profil DUDI tidak ditemukan.');
        }

        return $dudi;
    }

    public function index(Request $request): View
    {
        $this->resolveDudi();

        return view('dudi.laporan.index');
    }

    public function siswa(Request $request): View
    {
        $dudi = $this->resolveDudi();

        $filters = $request->only(['periode_id', 'jurusan_id', 'kelas_id', 'status', 'per_page']);
        $penempatanPkls = $this->laporanService->getDudiSummary($dudi->id, $filters);

        $periodes = PeriodePKL::query()->orderBy('nama')->get();
        $jurusans = Jurusan::query()->orderBy('nama')->get();
        $kelass = Kelas::query()->orderBy('nama')->get();

        return view('dudi.laporan.siswa', compact('penempatanPkls', 'periodes', 'jurusans', 'kelass', 'dudi'));
    }

    public function absensi(Request $request): View
    {
        $dudi = $this->resolveDudi();

        $filters = $request->only(['periode_id', 'jurusan_id', 'kelas_id', 'status', 'tanggal_mulai', 'tanggal_akhir', 'per_page']);
        $report = $this->laporanService->getDudiAbsensiReport($dudi->id, $filters);
        $absensis = $report['data'];
        $stats = $report['stats'];

        $periodes = PeriodePKL::query()->orderBy('nama')->get();
        $jurusans = Jurusan::query()->orderBy('nama')->get();
        $kelass = Kelas::query()->orderBy('nama')->get();

        return view('dudi.laporan.absensi', compact('absensis', 'stats', 'periodes', 'jurusans', 'kelass', 'dudi'));
    }

    public function aktivitas(Request $request): View
    {
        $dudi = $this->resolveDudi();

        $filters = $request->only(['periode_id', 'jurusan_id', 'kelas_id', 'status', 'tanggal_mulai', 'tanggal_akhir', 'per_page']);
        $report = $this->laporanService->getDudiAktivitasReport($dudi->id, $filters);
        $aktivitas = $report['data'];
        $stats = $report['stats'];

        $periodes = PeriodePKL::query()->orderBy('nama')->get();
        $jurusans = Jurusan::query()->orderBy('nama')->get();
        $kelass = Kelas::query()->orderBy('nama')->get();

        return view('dudi.laporan.aktivitas', compact('aktivitas', 'stats', 'periodes', 'jurusans', 'kelass', 'dudi'));
    }

    public function penilaian(Request $request): View
    {
        $dudi = $this->resolveDudi();

        $filters = $request->only(['periode_id', 'jurusan_id', 'kelas_id', 'status', 'search', 'tanggal_mulai', 'tanggal_akhir', 'per_page']);
        $report = $this->laporanService->getDudiPenilaianReport($dudi->id, $filters);
        $penilaian = $report['data'];
        $stats = $report['stats'];

        $periodes = PeriodePKL::query()->orderBy('nama')->get();
        $jurusans = Jurusan::query()->orderBy('nama')->get();
        $kelass = Kelas::query()->orderBy('nama')->get();

        return view('dudi.laporan.penilaian', compact('penilaian', 'stats', 'periodes', 'jurusans', 'kelass', 'dudi'));
    }

    public function exportSiswaExcel(Request $request)
    {
        $dudi = $this->resolveDudi();

        $filters = $request->only(['periode_id', 'jurusan_id', 'kelas_id', 'status']);
        $query = $this->laporanService->getDudiSiswaExportQuery($dudi->id, $filters);

        if ($query->count() === 0) {
            return back()->with('error', 'Tidak ada data untuk diekspor berdasarkan filter yang dipilih.');
        }

        $fileName = 'laporan-siswa-dudi-' . now()->format('Y-m-d-His') . '.xlsx';

        return response()->streamDownload(function () use ($query) {
            $writer = \Spatie\SimpleExcel\SimpleExcelWriter::create('php://output', 'xlsx');

            $no = 1;
            $query->chunk(100, function ($records) use ($writer, &$no) {
                foreach ($records as $item) {
                    $mulai = $item->tanggal_mulai ?? $item->periodePKL?->tanggal_mulai;
                    $selesai = $item->tanggal_selesai ?? $item->periodePKL?->tanggal_selesai;

                    $writer->addRow([
                        'No' => $no++,
                        'NIS' => $item->siswa->nis ?? '-',
                        'NISN' => $item->siswa->nisn ?? '-',
                        'Nama Siswa' => $item->siswa->nama ?? '-',
                        'Jenis Kelamin' => $item->siswa->jenis_kelamin ?? '-',
                        'Kelas' => $item->siswa->kelas->nama ?? '-',
                        'Jurusan' => $item->siswa?->kelas?->jurusan?->kode ?: ($item->siswa?->kelas?->jurusan?->nama ?? '-'),
                        'No Telepon' => $item->siswa->no_telepon ?? '-',
                        'Alamat' => $item->siswa->alamat ?? '-',
                        'Tempat PKL / DUDI' => $item->dudi->nama_perusahaan ?? '-',
                        'Alamat DUDI' => $item->dudi->alamat ?? '-',
                        'Guru Pembimbing' => $item->guru->nama ?? '-',
                        'Periode PKL' => $item->periodePKL->nama ?? '-',
                        'Tanggal Mulai' => $mulai ? \Carbon\Carbon::parse($mulai)->format('d/m/Y') : '-',
                        'Tanggal Selesai' => $selesai ? \Carbon\Carbon::parse($selesai)->format('d/m/Y') : '-',
                        'Status PKL' => ucfirst($item->status),
                    ]);
                }
            });

            $writer->close();
        }, $fileName);
    }

    public function exportSiswaPdf(Request $request)
    {
        $dudi = $this->resolveDudi();

        $filters = $request->only([
            'periode_id', 'jurusan_id', 'kelas_id', 'guru_id', 'siswa_id', 'status', 'search',
        ]);
        $report = $this->laporanService->getDudiSiswaPdfReport($dudi->id, $filters);

        if ($report['is_over_limit']) {
            return back()->with(
                'error',
                "Data hasil filter melebihi {$report['limit']} baris. Silakan persempit filter sebelum mengekspor PDF.",
            );
        }

        if ($report['data']->isEmpty()) {
            return back()->with('error', 'Tidak ada data untuk diekspor berdasarkan filter yang dipilih.');
        }

        $printedAt = now();
        $pdf = Pdf::loadView('pdf.laporan.siswa', [
            'penempatanPkls' => $report['data'],
            'appliedFilters' => $report['applied_filters'],
            'systemName' => (string) config('app.name', 'Sistem Monitoring PKL'),
            'printedAt' => $printedAt,
        ])->setPaper('a4', 'landscape');

        return $pdf->download('laporan-siswa-pkl-'.$printedAt->format('Y-m-d-His').'.pdf');
    }

    public function exportAbsensiExcel(Request $request)
    {
        $dudi = $this->resolveDudi();

        $filters = $request->only([
            'periode_id', 'jurusan_id', 'kelas_id', 'guru_id', 'siswa_id',
            'tanggal_mulai', 'tanggal_akhir', 'status',
        ]);
        $export = $this->laporanService->getDudiAbsensiExport($dudi->id, $filters);

        if (!$export['query']->exists()) {
            return back()->with('error', 'Tidak ada data absensi untuk diekspor berdasarkan filter yang dipilih.');
        }

        $fileName = 'laporan-absensi-pkl-'.now()->format('Y-m-d-His').'.xlsx';

        return response()->streamDownload(function () use ($export): void {
            (new AbsensiReportExcelExporter())->stream($export['query'], $export['stats']);
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function exportAbsensiPdf(Request $request)
    {
        $dudi = $this->resolveDudi();

        $filters = $request->only([
            'periode_id', 'jurusan_id', 'kelas_id', 'guru_id', 'siswa_id',
            'tanggal_mulai', 'tanggal_akhir', 'status',
        ]);
        $report = $this->laporanService->getDudiAbsensiPdfReport($dudi->id, $filters);

        if ($report['is_over_limit']) {
            return back()->with(
                'error',
                "Data hasil filter melebihi {$report['limit']} baris. Silakan persempit filter sebelum mengekspor PDF.",
            );
        }

        if ($report['data']->isEmpty()) {
            return back()->with('error', 'Tidak ada data absensi untuk diekspor berdasarkan filter yang dipilih.');
        }

        $printedAt = now();
        $pdf = Pdf::loadView('pdf.laporan.absensi', [
            'absensis' => $report['data'],
            'stats' => $report['stats'],
            'appliedFilters' => $report['applied_filters'],
            'systemName' => (string) config('app.name', 'Sistem Monitoring PKL'),
            'printedAt' => $printedAt,
        ])->setPaper('a4', 'landscape');

        return $pdf->download('laporan-absensi-pkl-'.$printedAt->format('Y-m-d-His').'.pdf');
    }

    public function exportAktivitasExcel(Request $request)
    {
        $dudi = $this->resolveDudi();

        $filters = $request->only([
            'periode_id', 'jurusan_id', 'kelas_id', 'guru_id', 'siswa_id',
            'tanggal_mulai', 'tanggal_akhir', 'status',
        ]);
        $export = $this->laporanService->getDudiAktivitasExport($dudi->id, $filters);

        if (!$export['query']->exists()) {
            return back()->with('error', 'Tidak ada data aktivitas untuk diekspor berdasarkan filter yang dipilih.');
        }

        $fileName = 'laporan-aktivitas-pkl-'.now()->format('Y-m-d-His').'.xlsx';

        return response()->streamDownload(function () use ($export): void {
            (new AktivitasReportExcelExporter())->stream($export['query'], $export['stats']);
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function exportAktivitasPdf(Request $request)
    {
        $dudi = $this->resolveDudi();

        $filters = $request->only([
            'periode_id', 'jurusan_id', 'kelas_id', 'guru_id', 'siswa_id',
            'tanggal_mulai', 'tanggal_akhir', 'status',
        ]);
        $report = $this->laporanService->getDudiAktivitasPdfReport($dudi->id, $filters);

        if ($report['is_over_limit']) {
            return back()->with(
                'error',
                "Data hasil filter melebihi {$report['limit']} baris. Silakan persempit filter sebelum mengekspor PDF.",
            );
        }

        if ($report['data']->isEmpty()) {
            return back()->with('error', 'Tidak ada data aktivitas untuk diekspor berdasarkan filter yang dipilih.');
        }

        $printedAt = now();
        $pdf = Pdf::loadView('pdf.laporan.aktivitas', [
            'aktivitas' => $report['data'],
            'stats' => $report['stats'],
            'appliedFilters' => $report['applied_filters'],
            'systemName' => (string) config('app.name', 'Sistem Monitoring PKL'),
            'printedAt' => $printedAt,
        ])->setPaper('a4', 'landscape');

        return $pdf->download('laporan-aktivitas-pkl-'.$printedAt->format('Y-m-d-His').'.pdf');
    }
}
