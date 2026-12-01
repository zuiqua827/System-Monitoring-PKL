<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Absensi;
use App\Models\Aktivitas;
use App\Models\HariLibur;
use App\Models\PenempatanPKL;
use App\Models\PengajuanKetidakhadiran;
use App\Services\PklNotificationService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendSiswaReminders extends Command
{
    protected $signature = 'pkl:send-siswa-reminders';

    protected $description = 'Mengirim pengingat absensi dan pengisian kegiatan harian untuk siswa PKL aktif.';

    public function handle(PklNotificationService $notificationService): int
    {
        $timezone = (string) config('pkl.absensi.timezone', 'Asia/Jakarta');
        $today = Carbon::today($timezone);
        $todayStr = $today->toDateString();

        if (HariLibur::isHoliday($todayStr)) {
            $this->info("Tanggal {$todayStr} adalah hari libur. Pengingat dilewati.");
            return 0;
        }

        $penempatans = PenempatanPKL::with(['siswa.user', 'dudi', 'periodePKL'])
            ->where('status', 'aktif')
            ->whereHas('periodePKL', function ($q) use ($todayStr): void {
                $q->where('status', 'aktif')
                    ->whereDate('tanggal_mulai', '<=', $todayStr)
                    ->whereDate('tanggal_selesai', '>=', $todayStr);
            })
            ->get();

        $absenReminders = 0;
        $aktivitasReminders = 0;

        foreach ($penempatans as $penempatan) {
            $dudi = $penempatan->dudi;
            $isOperational = $dudi !== null
                ? $dudi->isHariOperasional($today)
                : !$today->isWeekend();

            if (!$isOperational) {
                continue;
            }

            $siswaUser = $penempatan->siswa?->user;
            if ($siswaUser === null) {
                continue;
            }

            $hasLeave = PengajuanKetidakhadiran::where('penempatan_pkl_id', $penempatan->id)
                ->whereDate('tanggal', $todayStr)
                ->where('status', 'disetujui')
                ->exists();

            if ($hasLeave) {
                continue;
            }

            $hasCheckedIn = Absensi::where('penempatan_pkl_id', $penempatan->id)
                ->whereDate('tanggal', $todayStr)
                ->whereNotNull('jam_masuk')
                ->exists();

            if (!$hasCheckedIn) {
                $notificationService->notifyUser(
                    $siswaUser,
                    'Pengingat Presensi PKL',
                    'Anda belum melakukan presensi masuk (Check In) hari ini. Silakan segera melakukan absensi melalui aplikasi.',
                    'warning',
                    ['jenis' => 'pengingat_absensi', 'tanggal' => $todayStr],
                );
                $absenReminders++;
                continue;
            }

            $hasAktivitas = Aktivitas::where('penempatan_pkl_id', $penempatan->id)
                ->whereDate('tanggal', $todayStr)
                ->exists();

            if (!$hasAktivitas) {
                $notificationService->notifyUser(
                    $siswaUser,
                    'Pengingat Pengisian Kegiatan PKL',
                    'Jangan lupa mengisi dan mengirim jurnal kegiatan PKL Anda untuk hari ini.',
                    'info',
                    ['jenis' => 'pengingat_aktivitas', 'tanggal' => $todayStr],
                );
                $aktivitasReminders++;
            }
        }

        $this->info("Pengingat dikirim: {$absenReminders} absensi, {$aktivitasReminders} kegiatan.");
        return 0;
    }
}
