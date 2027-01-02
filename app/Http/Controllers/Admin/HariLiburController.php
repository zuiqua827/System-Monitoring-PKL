<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\AbsensiStatus;
use App\Http\Controllers\Controller;
use App\Models\Absensi;
use App\Models\AuditLog;
use App\Models\Dudi;
use App\Models\HariLibur;
use App\Models\Penilaian;
use App\Services\Interfaces\PenilaianServiceInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class HariLiburController extends Controller
{
    public function __construct(
        private readonly PenilaianServiceInterface $penilaianService,
    ) {}

    public function index(): View
    {
        $hariLiburs = HariLibur::with('creator')
            ->orderByDesc('tanggal')
            ->paginate(15, ['*'], 'libur_page');

        $dudis = Dudi::with('operationalHours')
            ->orderBy('nama_perusahaan')
            ->get();

        $auditLogs = AuditLog::with('user')
            ->whereIn('action', [
                'update_hari_libur',
                'update_operational_schedule',
                'resync_calendar_attendance',
            ])
            ->latest('id')
            ->limit(25)
            ->get();

        return view('admin.hari-libur.index', [
            'hariLiburs' => $hariLiburs,
            'dudis' => $dudis,
            'auditLogs' => $auditLogs,
            'kategoriLabels' => HariLibur::KATEGORI_LABELS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tanggal' => ['required', 'date', Rule::unique('hari_libur', 'tanggal')],
            'nama' => ['required', 'string', 'max:150'],
            'kategori' => ['required', 'string', 'in:nasional,sekolah,kebijakan'],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ], [
            'tanggal.unique' => 'Tanggal tersebut sudah terdaftar pada kalender libur umum.',
        ]);

        $tanggal = (string) $validated['tanggal'];

        $archivedAlphas = DB::transaction(function () use ($validated, $tanggal, $request): int {
            $hariLibur = HariLibur::create([
                'tanggal' => $tanggal,
                'nama' => $validated['nama'],
                'kategori' => $validated['kategori'],
                'keterangan' => $validated['keterangan'] ?? null,
                'created_by' => Auth::id(),
            ]);

            // Koreksi alfa otomatis pada tanggal libur tanpa menyentuh absensi riil (hadir/terlambat/izin/sakit)
            $staleAlphas = Absensi::query()
                ->whereDate('tanggal', $tanggal)
                ->whereIn('status', [AbsensiStatus::ALPHA->value, 'alfa'])
                ->whereNull('jam_masuk')
                ->whereNull('jam_keluar')
                ->get();

            $archivedCount = 0;
            $affectedPenempatanIds = [];
            foreach ($staleAlphas as $alphaRow) {
                $affectedPenempatanIds[(int) $alphaRow->penempatan_pkl_id] = true;
                $alphaRow->delete();
                $archivedCount++;
            }

            if ($affectedPenempatanIds !== []) {
                Penilaian::query()
                    ->whereIn('penempatan_pkl_id', array_keys($affectedPenempatanIds))
                    ->where('status', '!=', 'final')
                    ->chunkById(100, function ($penilaians): void {
                        foreach ($penilaians as $penilaian) {
                            $this->penilaianService->recalculate($penilaian);
                        }
                    });
            }

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'update_hari_libur',
                'table_name' => 'hari_libur',
                'record_id' => $hariLibur->id,
                'old_values' => [
                    'tanggal' => $tanggal,
                    'status' => 'hari_masuk',
                ],
                'new_values' => [
                    'tanggal' => $tanggal,
                    'status' => 'libur',
                    'nama' => $hariLibur->nama,
                    'kategori' => $hariLibur->kategori,
                    'alasan' => $hariLibur->keterangan ?? $hariLibur->nama,
                    'waktu' => now()->toIso8601String(),
                    'koreksi_alfa_otomatis' => $archivedCount,
                ],
                'ip_address' => $request->ip(),
                'method' => $request->method(),
                'url' => $request->fullUrl(),
                'user_agent' => $request->userAgent() ? substr((string) $request->userAgent(), 0, 255) : null,
            ]);

            return $archivedCount;
        });

        $msg = "Hari libur {$validated['nama']} ({$tanggal}) berhasil ditambahkan.";
        if ($archivedAlphas > 0) {
            $msg .= " {$archivedAlphas} catatan alfa otomatis pada tanggal tersebut telah dikoreksi.";
        }

        return redirect()
            ->route('admin.hari-libur.index')
            ->with('success', $msg);
    }

    public function destroy(Request $request, HariLibur $hariLibur): RedirectResponse
    {
        $tanggal = $hariLibur->tanggal->format('Y-m-d');
        $alasan = trim((string) $request->input('alasan', 'Dihapus dari kalender libur umum oleh Admin'));

        DB::transaction(function () use ($hariLibur, $tanggal, $alasan, $request): void {
            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'update_hari_libur',
                'table_name' => 'hari_libur',
                'record_id' => $hariLibur->id,
                'old_values' => [
                    'tanggal' => $tanggal,
                    'status' => 'libur',
                    'nama' => $hariLibur->nama,
                    'kategori' => $hariLibur->kategori,
                ],
                'new_values' => [
                    'tanggal' => $tanggal,
                    'status' => 'hari_masuk',
                    'alasan' => $alasan,
                    'waktu' => now()->toIso8601String(),
                ],
                'ip_address' => $request->ip(),
                'method' => $request->method(),
                'url' => $request->fullUrl(),
                'user_agent' => $request->userAgent() ? substr((string) $request->userAgent(), 0, 255) : null,
            ]);

            $hariLibur->delete();

            // Hitung ulang penilaian non-final agar hari wajib absensi & skor tersinkronisasi
            Penilaian::query()
                ->where('status', '!=', 'final')
                ->whereHas('penempatanPKL', fn ($q) => $q->where('status', '!=', 'dibatalkan'))
                ->chunkById(100, function ($penilaians): void {
                    foreach ($penilaians as $penilaian) {
                        $this->penilaianService->recalculate($penilaian);
                    }
                });
        });

        return redirect()
            ->route('admin.hari-libur.index')
            ->with('success', "Tanggal {$tanggal} dikembalikan menjadi hari operasional normal sesuai jadwal masing-masing DUDI.");
    }
}
