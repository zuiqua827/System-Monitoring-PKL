<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guru\Laporan;

use App\Exports\AbsensiReportExcelExporter;
use App\Exports\AktivitasReportExcelExporter;
use App\Http\Controllers\Controller;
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

    public function index(Request $request): View
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        
        if ($user === null || $user->guru === null) {
            abort(403, 'Akses ditolak. Profil guru tidak ditemukan.');
        }
        
        return view('guru.laporan.index');
    }

    public function siswa(Request $request): View
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        
        if ($user === null || $user->guru === null) {
            abort(403, 'Akses ditolak. Profil guru tidak ditemukan.');
        }

        $filters = $request->only(['periode_id', 'jurusan_id', 'kelas_id', 'status', 'per_page']);
        
        $penempatanPkls = $this->laporanService->getGuruSummary($user->guru->id, $filters);
        
        $periodes = PeriodePKL::query()->orderBy('nama')->get();
        $jurusans = Jurusan::query()->orderBy('nama')->get();
        $kelass = Kelas::query()->orderBy('nama')->get();
        
        $guru = $user->guru;
        
        return view('guru.laporan.siswa', compact('penempatanPkls', 'periodes', 'jurusans', 'kelass', 'guru'));
    }

    public function absensi(Request $request): View
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        
        if ($user === null || $user->guru === null) {
            abort(403, 'Akses ditolak. Profil guru tidak ditemukan.');
        }

        $filters = $request->only(['periode_id', 'jurusan_id', 'kelas_id', 'status', 'tanggal_mulai', 'tanggal_akhir', 'per_page']);
        
        $report = $this->laporanService->getGuruAbsensiReport($user->guru->id, $filters);
        $absensis = $report['data'];
        $stats = $report['stats'];
        
        $periodes = PeriodePKL::query()->orderBy('nama')->get();
        $jurusans = Jurusan::query()->orderBy('nama')->get();
        $kelass = Kelas::query()->orderBy('nama')->get();
        
        $guru = $user->guru;
        
        return view('guru.laporan.absensi', compact('absensis', 'stats', 'periodes', 'jurusans', 'kelass', 'guru'));
    }

    public function aktivitas(Request $request): View
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        
        if ($user === null || $user->guru === null) {
            abort(403, 'Akses ditolak. Profil guru tidak ditemukan.');
        }

        $filters = $request->only(['periode_id', 'jurusan_id', 'kelas_id', 'status', 'tanggal_mulai', 'tanggal_akhir', 'per_page']);
        
        $report = $this->laporanService->getGuruAktivitasReport($user->guru->id, $filters);
        $aktivitas = $report['data'];
        $stats = $report['stats'];
        
        $periodes = PeriodePKL::query()->orderBy('nama')->get();
        $jurusans = Jurusan::query()->orderBy('nama')->get();
        $kelass = Kelas::query()->orderBy('nama')->get();
        
        $guru = $user->guru;
        
        return view('guru.laporan.aktivitas', compact('aktivitas', 'stats', 'periodes', 'jurusans', 'kelass', 'guru'));
    }

    public function penilaian(Request $request): View
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        
        if ($user === null || $user->guru === null) {
            abort(403, 'Akses ditolak. Profil guru tidak ditemukan.');
        }

        $filters = $request->only(['search', 'periode_id', 'jurusan_id', 'kelas_id', 'status', 'tanggal_mulai', 'tanggal_akhir', 'per_page']);
        
        $report = $this->laporanService->getGuruPenilaianReport($user->guru->id, $filters);
        $penilaian = $report['data'];
        $stats = $report['stats'];
        
        $periodes = PeriodePKL::query()->orderBy('nama')->get();
        $jurusans = Jurusan::query()->orderBy('nama')->get();
        $kelass = Kelas::query()->orderBy('nama')->get();
        
        $guru = $user->guru;
        
        return view('guru.laporan.penilaian', compact('penilaian', 'stats', 'periodes', 'jurusans', 'kelass', 'guru'));
    }

    public function exportSiswaExcel(Request $request)
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        
        if ($user === null || $user->guru === null) {
            abort(403, 'Akses ditolak. Profil guru tidak ditemukan.');
        }

        $filters = $request->only(['periode_id', 'jurusan_id', 'kelas_id', 'status']);
        $query = $this->laporanService->getGuruSiswaExportQuery($user->guru->id, $filters);
        
        if ($query->count() === 0) {
            return back()->with('error', 'Tidak ada data untuk diekspor berdasarkan filter yang dipilih.');
        }

        $fileName = 'laporan-siswa-bimbingan-' . now()->format('Y-m-d-His') . '.xlsx';
        
        return response()->streamDownload(function () use ($query) {
            $writer = \Spatie\SimpleExcel\SimpleExcelWriter::create('php://output', 'xlsx');
            
            $no = 1;
            $query->chunk(100, function ($records) use ($writer, &$no) {
                foreach ($records as $item) {
                    $mulai = $item->tanggal_mulai ?? $item->periodePKL?->tanggal_mulai;
                    $selesai = $item->tanggal_selesai ?? $item->periodePKL?->tanggal_selesai;
                    $jurusanLabel = $item->siswa?->kelas?->jurusan?->kode
                        ?: ($item->siswa?->kelas?->jurusan?->nama ?? '-');

                    $writer->addRow([
                        'No' => $no++,
                        'NIS' => $item->siswa?->nis ?? '-',
                        'NISN' => $item->siswa?->nisn ?? '-',
                        'Nama Siswa' => $item->siswa?->nama ?? '-',
                        'Jenis Kelamin' => $item->siswa?->jenis_kelamin ?? '-',
                        'Kelas' => $item->siswa?->kelas?->nama ?? '-',
                        'Jurusan' => $jurusanLabel,
                        'No Telepon' => $item->siswa?->no_telepon ?? '-',
                        'Alamat' => $item->siswa?->alamat ?? '-',
                        'Tempat PKL / DUDI' => $item->dudi?->nama_perusahaan ?? '-',
                        'Alamat DUDI' => $item->dudi?->alamat ?? '-',
                        'Guru Pembimbing' => $item->guru?->nama ?? '-',
                        'Periode PKL' => $item->periodePKL?->nama ?? '-',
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
        /** @var \App\Models\User $user */
        $user = Auth::user();

        if ($user === null || $user->guru === null) {
            abort(403, 'Akses ditolak. Profil guru tidak ditemukan.');
        }

        $filters = $request->only([
            'periode_id', 'jurusan_id', 'kelas_id', 'guru_id', 'dudi_id', 'status', 'search',
        ]);
        $report = $this->laporanService->getGuruSiswaPdfReport($user->guru->id, $filters);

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
        /** @var \App\Models\User $user */
        $user = Auth::user();

        if ($user === null || $user->guru === null) {
            abort(403, 'Akses ditolak. Profil guru tidak ditemukan.');
        }

        $filters = $request->only([
            'periode_id', 'jurusan_id', 'kelas_id', 'guru_id', 'dudi_id',
            'tanggal_mulai', 'tanggal_akhir', 'status',
        ]);
        $export = $this->laporanService->getGuruAbsensiExport($user->guru->id, $filters);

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
        /** @var \App\Models\User $user */
        $user = Auth::user();

        if ($user === null || $user->guru === null) {
            abort(403, 'Akses ditolak. Profil guru tidak ditemukan.');
        }

        $filters = $request->only([
            'periode_id', 'jurusan_id', 'kelas_id', 'guru_id', 'dudi_id',
            'tanggal_mulai', 'tanggal_akhir', 'status',
        ]);
        $report = $this->laporanService->getGuruAbsensiPdfReport($user->guru->id, $filters);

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
        /** @var \App\Models\User $user */
        $user = Auth::user();

        if ($user === null || $user->guru === null) {
            abort(403, 'Akses ditolak. Profil Guru tidak ditemukan.');
        }

        $filters = $request->only([
            'periode_id', 'jurusan_id', 'kelas_id', 'guru_id', 'dudi_id',
            'tanggal_mulai', 'tanggal_akhir', 'status',
        ]);
        $export = $this->laporanService->getGuruAktivitasExport($user->guru->id, $filters);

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
        /** @var \App\Models\User $user */
        $user = Auth::user();

        if ($user === null || $user->guru === null) {
            abort(403, 'Akses ditolak. Profil Guru tidak ditemukan.');
        }

        $filters = $request->only([
            'periode_id', 'jurusan_id', 'kelas_id', 'guru_id', 'dudi_id',
            'tanggal_mulai', 'tanggal_akhir', 'status',
        ]);
        $report = $this->laporanService->getGuruAktivitasPdfReport($user->guru->id, $filters);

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
