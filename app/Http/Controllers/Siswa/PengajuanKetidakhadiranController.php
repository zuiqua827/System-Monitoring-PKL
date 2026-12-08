<?php

declare(strict_types=1);

namespace App\Http\Controllers\Siswa;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePengajuanKetidakhadiranRequest;
use App\Models\PenempatanPKL;
use App\Models\PengajuanKetidakhadiran;
use App\Services\Interfaces\PengajuanKetidakhadiranServiceInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class PengajuanKetidakhadiranController extends Controller
{
    public function __construct(
        private readonly PengajuanKetidakhadiranServiceInterface $pengajuanService,
    ) {}

    /**
     * Tampilkan halaman daftar pengajuan & form.
     */
    public function index(Request $request): View
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $siswa = $user->siswa;

        if ($siswa === null) {
            abort(403, 'Data siswa tidak ditemukan.');
        }

        $penempatanAktif = PenempatanPKL::where('siswa_id', $siswa->id)
            ->where('status', 'aktif')
            ->with(['periodePKL', 'dudi'])
            ->latest('id')
            ->first();

        $timezone = (string) config('pkl.absensi.timezone', 'Asia/Jakarta');
        $rawMulai = $penempatanAktif?->tanggal_mulai ?? $penempatanAktif?->periodePKL?->tanggal_mulai;
        $rawSelesai = $penempatanAktif?->tanggal_selesai ?? $penempatanAktif?->periodePKL?->tanggal_selesai;

        $tanggalMulaiStr = $rawMulai ? Carbon::parse($rawMulai, $timezone)->toDateString() : null;
        $tanggalSelesaiStr = $rawSelesai ? Carbon::parse($rawSelesai, $timezone)->toDateString() : null;

        $activeStatus = $request->query('status');
        if (!in_array($activeStatus, ['menunggu', 'disetujui', 'ditolak'], true)) {
            $activeStatus = null;
        }

        $pengajuans = $this->pengajuanService->getSiswaPengajuanPaginated($siswa->id, [
            'status' => $activeStatus,
            'sort_by' => $request->query('sort', 'tanggal'),
            'sort_direction' => $request->query('direction', 'desc'),
            'per_page' => (int) $request->query('per_page', '15'),
        ]);

        $statusRows = PengajuanKetidakhadiran::query()
            ->whereHas('penempatanPKL', function ($q) use ($siswa): void {
                $q->where('siswa_id', $siswa->id);
            })
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $summaryCounts = [
            'menunggu' => (int) ($statusRows['menunggu'] ?? 0),
            'disetujui' => (int) ($statusRows['disetujui'] ?? 0),
            'ditolak' => (int) ($statusRows['ditolak'] ?? 0),
        ];
        $summaryCounts['semua'] = array_sum($summaryCounts);

        return view('siswa.ketidakhadiran.index', compact(
            'pengajuans',
            'penempatanAktif',
            'tanggalMulaiStr',
            'tanggalSelesaiStr',
            'activeStatus',
            'summaryCounts',
        ));
    }

    /**
     * Simpan pengajuan ketidakhadiran.
     */
    public function store(StorePengajuanKetidakhadiranRequest $request): RedirectResponse
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $siswa = $user->siswa;

        if ($siswa === null) {
            return redirect()->back()->with('error', 'Data siswa tidak ditemukan.');
        }

        $penempatanAktif = PenempatanPKL::where('siswa_id', $siswa->id)
            ->where('status', 'aktif')
            ->with(['periodePKL'])
            ->latest('id')
            ->first();

        if ($penempatanAktif === null) {
            return redirect()->back()->with('error', 'Anda tidak memiliki penempatan PKL yang aktif.')->withInput();
        }

        $timezone = (string) config('pkl.absensi.timezone', 'Asia/Jakarta');
        $tanggalPengajuan = Carbon::parse((string) $request->input('tanggal'), $timezone)->startOfDay();
        $rawMulai = $penempatanAktif->tanggal_mulai ?? $penempatanAktif->periodePKL?->tanggal_mulai;
        $rawSelesai = $penempatanAktif->tanggal_selesai ?? $penempatanAktif->periodePKL?->tanggal_selesai;

        if ($rawMulai !== null && $rawSelesai !== null) {
            $tanggalMulai = Carbon::parse($rawMulai, $timezone)->startOfDay();
            $tanggalSelesai = Carbon::parse($rawSelesai, $timezone)->startOfDay();

            if ($tanggalPengajuan->lt($tanggalMulai) || $tanggalPengajuan->gt($tanggalSelesai)) {
                return redirect()
                    ->back()
                    ->with('error', 'Tanggal pengajuan di luar rentang masa PKL Anda (' . $tanggalMulai->format('d/m/Y') . ' – ' . $tanggalSelesai->format('d/m/Y') . ').')
                    ->withInput();
            }
        }

        $storedLampiranPath = null;

        try {
            $data = $request->validated();
            $data['penempatan_pkl_id'] = $penempatanAktif->id;
            $data['tanggal'] = $tanggalPengajuan->toDateString();

            if ($request->hasFile('lampiran')) {
                $storedLampiranPath = $request->file('lampiran')->store('pengajuan_ketidakhadiran', 'public');
                $data['lampiran'] = $storedLampiranPath;
            }

            $pengajuan = $this->pengajuanService->storePengajuan($data);

            return redirect()
                ->route('siswa.ketidakhadiran.index')
                ->with('success', 'Pengajuan ' . ucfirst((string) $pengajuan->jenis) . ' untuk tanggal ' . $pengajuan->tanggal->format('d/m/Y') . ' berhasil dikirim dan menunggu persetujuan DUDI.');
        } catch (\RuntimeException $e) {
            if ($storedLampiranPath !== null) {
                Storage::disk('public')->delete($storedLampiranPath);
            }

            return redirect()->back()->with('error', $e->getMessage())->withInput();
        } catch (\Throwable $e) {
            if ($storedLampiranPath !== null) {
                Storage::disk('public')->delete($storedLampiranPath);
            }

            Log::error('Gagal mengirim pengajuan ketidakhadiran: ' . $e->getMessage(), [
                'siswa_id' => $siswa->id,
            ]);

            return redirect()->back()->with('error', 'Terjadi kesalahan saat menyimpan pengajuan. Silakan coba lagi.')->withInput();
        }
    }

    /**
     * Batalkan pengajuan ketidakhadiran yang masih menunggu persetujuan.
     */
    public function destroy(int $id): RedirectResponse
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $siswa = $user->siswa;

        if ($siswa === null) {
            abort(403, 'Data siswa tidak ditemukan.');
        }

        $pengajuan = $this->pengajuanService->findOrFail($id);

        if ($pengajuan->penempatanPKL?->siswa_id !== $siswa->id) {
            abort(403, 'Anda tidak berhak membatalkan pengajuan ini.');
        }

        try {
            $this->pengajuanService->cancelBySiswa($pengajuan);

            return redirect()
                ->route('siswa.ketidakhadiran.index')
                ->with('success', 'Pengajuan ketidakhadiran berhasil dibatalkan.');
        } catch (\RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Gagal membatalkan pengajuan ketidakhadiran: ' . $e->getMessage(), [
                'siswa_id' => $siswa->id,
                'pengajuan_id' => $id,
            ]);

            return redirect()->back()->with('error', 'Terjadi kesalahan saat membatalkan pengajuan.');
        }
    }
}
