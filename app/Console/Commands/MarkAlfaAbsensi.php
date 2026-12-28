<?php

namespace App\Console\Commands;

use App\Enums\StatusValidasi;
use App\Models\Absensi;
use App\Models\HariLibur;
use App\Models\PenempatanPKL;
use App\Models\PengajuanKetidakhadiran;
use App\Services\Interfaces\AbsensiServiceInterface;
use Carbon\Carbon;
use Illuminate\Console\Command;

class MarkAlfaAbsensi extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'absensi:mark-alfa {--date= : Tanggal spesifik YYYY-MM-DD}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Otomatis menandai siswa Alpha jika tidak absen (lewati hari libur/non-operasional) dan menutup check-out menggantung.';

    // ============================================================
    // PENANDAAN OTOMATIS STATUS ALFA (MIDNIGHT SCHEDULER)
    // ============================================================
    // Dijalankan setiap pukul 00:10 WIB (tengah malam):
    // 1. Memeriksa tanggal kemarin yang sudah selesai penuh (hari berjalan tidak boleh dialfakan).
    // 2. Mengambil seluruh penempatan PKL berstatus 'aktif'.
    // 3. Memeriksa riwayat kehadiran via AbsensiService (Single Source of Truth).
    // 4. Jika terdeteksi 'bolos' (tidak ada check-in dan tidak ada izin/sakit yang disetujui),
    //    maka sistem otomatis membuat record absensi dengan status 'alpha'.
    // ============================================================

    /**
     * Execute the console command.
     */
    public function handle(AbsensiServiceInterface $absensiService): int
    {
        $timezone = (string) config('pkl.absensi.timezone', 'Asia/Jakarta');
        $dateStr = $this->option('date');
        $targetDate = $dateStr
            ? Carbon::parse((string) $dateStr, $timezone)->startOfDay()
            : Carbon::now($timezone)->subDay()->startOfDay();
        $dateFormatted = $targetDate->format('Y-m-d');

        // Hari yang masih berjalan tidak boleh diproses
        if (!$targetDate->lt(Carbon::today($timezone))) {
            $this->info("Tanggal {$dateFormatted} belum selesai. Tidak ada proses Alfa.");
            return 0;
        }

        // 1. Tutup check-out yang menggantung pada tanggal target (lewati shift malam yang masih dalam window 2 hari)
        $overnightCutoff = Carbon::now($timezone)->subDays(2)->format('Y-m-d');
        $hangingAbsensis = Absensi::query()
            ->where(function ($q) use ($dateFormatted, $overnightCutoff): void {
                $q->where(function ($inner) use ($dateFormatted): void {
                    $inner->whereDate('tanggal', $dateFormatted)
                        ->whereDoesntHave('shift', function ($sq): void {
                            $sq->where('is_overnight', true);
                        });
                })->orWhere(function ($inner) use ($overnightCutoff): void {
                    $inner->whereDate('tanggal', '<=', $overnightCutoff)
                        ->whereHas('shift', function ($sq): void {
                            $sq->where('is_overnight', true);
                        });
                });
            })
            ->whereNotNull('jam_masuk')
            ->whereNull('jam_keluar')
            ->where('lupa_checkout', false)
            ->get();

        $countLupaCheckout = 0;
        foreach ($hangingAbsensis as $hanging) {
            $note = 'Lupa Check Out (ditutup otomatis oleh sistem)';
            $existingNote = $hanging->catatan_keamanan;
            $hanging->update([
                'jam_keluar' => null,
                'lupa_checkout' => true,
                'catatan_keamanan' => $existingNote ? "{$existingNote} | {$note}" : $note,
            ]);
            $countLupaCheckout++;
        }

        // 2. Lewati hari libur nasional/sekolah
        if (HariLibur::isHoliday($dateFormatted)) {
            $this->info("Tanggal {$dateFormatted} adalah hari libur. {$countLupaCheckout} check-out menggantung ditutup; penandaan Alpha dilewati.");
            return 0;
        }

        $this->info("Memulai proses pengecekan Alpha untuk tanggal: {$dateFormatted}");

        $penempatans = PenempatanPKL::with(['dudi.operationalHours', 'periodePKL'])
            ->where('status', 'aktif')
            ->whereHas('periodePKL', function ($q) use ($dateFormatted): void {
                $q->whereRaw('LOWER(status) = ?', ['aktif'])
                    ->whereDate('tanggal_mulai', '<=', $dateFormatted)
                    ->whereDate('tanggal_selesai', '>=', $dateFormatted);
            })
            ->where(function ($q) use ($dateFormatted): void {
                $q->whereNull('tanggal_mulai')->orWhere('tanggal_mulai', '<=', $dateFormatted);
            })
            ->where(function ($q) use ($dateFormatted): void {
                $q->whereNull('tanggal_selesai')->orWhere('tanggal_selesai', '>=', $dateFormatted);
            })
            ->get();

        $countAlfa = 0;

        foreach ($penempatans as $penempatan) {
            $dudi = $penempatan->dudi;
            $isOperational = $dudi !== null
                ? $dudi->isHariOperasionalOnDate($targetDate)
                : !$targetDate->isWeekend();

            if (!$isOperational) {
                continue;
            }

            // Lewati jika sudah ada record absensi pada tanggal tersebut
            if (Absensi::where('penempatan_pkl_id', $penempatan->id)
                ->whereDate('tanggal', $dateFormatted)
                ->exists()) {
                continue;
            }

            // Lewati jika ada pengajuan izin/sakit yang disetujui
            if (PengajuanKetidakhadiran::where('penempatan_pkl_id', $penempatan->id)
                ->whereDate('tanggal', $dateFormatted)
                ->where('status', 'disetujui')
                ->exists()) {
                continue;
            }

            try {
                $record = Absensi::firstOrCreate(
                    [
                        'penempatan_pkl_id' => $penempatan->id,
                        'tanggal' => $dateFormatted,
                    ],
                    [
                        'status' => 'alpha',
                        'status_validasi' => StatusValidasi::DISETUJUI->value,
                        'keterangan' => 'Sistem Otomatis (Tidak ada check-in/pengajuan)',
                    ],
                );
                if ($record->wasRecentlyCreated) {
                    $countAlfa++;
                }
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                // Idempotent: abaikan jika sudah dibuat proses lain secara bersamaan
            }
        }

        $this->info("Proses selesai. {$countAlfa} siswa ditandai Alpha, {$countLupaCheckout} check-out menggantung ditutup pada {$dateFormatted}.");
        return 0;
    }
}
