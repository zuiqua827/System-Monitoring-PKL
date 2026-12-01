<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\AktivitasStatus;
use App\Enums\StatusValidasi;
use App\Models\Absensi;
use App\Models\Aktivitas;
use App\Models\Notifikasi;
use Carbon\Carbon;
use Illuminate\Console\Command;

class EscalatePendingValidations extends Command
{
    protected $signature = 'pkl:escalate-pending-validations';

    protected $description = 'Eskalasi atau auto-approve absensi & aktivitas yang belum divalidasi DUDI melewati batas hari.';

    public function handle(): int
    {
        $timezone = (string) config('pkl.absensi.timezone', 'Asia/Jakarta');
        $days = max(1, (int) config('pkl.eskalasi.pending_days_threshold', 3));
        $mode = (string) config('pkl.eskalasi.mode', 'escalate_to_guru');
        $cutoffDate = Carbon::today($timezone)->subDays($days)->toDateString();
        $cutoffDateTime = Carbon::now($timezone)->subDays($days);

        $absensiCount = 0;
        $aktivitasCount = 0;

        // 1. Proses Absensi menunggu_validasi
        $pendingAbsensis = Absensi::with(['penempatanPKL.guru', 'penempatanPKL.siswa', 'penempatanPKL.dudi'])
            ->where('status_validasi', StatusValidasi::MENUNGGU_VALIDASI->value)
            ->whereDate('tanggal', '<=', $cutoffDate)
            ->whereNull('dieskalasi_pada')
            ->where('auto_approved', false)
            ->get();

        foreach ($pendingAbsensis as $absensi) {
            if ($mode === 'auto_approve') {
                $absensi->update([
                    'status_validasi' => StatusValidasi::DISETUJUI->value,
                    'auto_approved' => true,
                    'dieskalasi_pada' => now(),
                    'validated_at' => now(),
                    'catatan_validasi' => "Disetujui otomatis oleh sistem (DUDI tidak merespons > {$days} hari).",
                ]);
            } else {
                $absensi->update([
                    'dieskalasi_pada' => now(),
                ]);

                $guruUserId = $absensi->penempatanPKL?->guru?->user_id;
                if ($guruUserId !== null) {
                    Notifikasi::create([
                        'user_id' => $guruUserId,
                        'judul' => 'Eskalasi Validasi Absensi PKL',
                        'pesan' => 'Absensi siswa ' . ($absensi->penempatanPKL?->siswa?->nama ?? '-') . ' tanggal ' . $absensi->tanggal->format('d/m/Y') . ' belum divalidasi DUDI lebih dari ' . $days . ' hari.',
                        'tipe' => 'warning',
                        'data' => [
                            'jenis' => 'eskalasi_absensi',
                            'absensi_id' => $absensi->id,
                            'penempatan_pkl_id' => $absensi->penempatan_pkl_id,
                        ],
                    ]);
                }
            }
            $absensiCount++;
        }

        // 2. Proses Aktivitas menunggu_validasi
        $pendingAktivitas = Aktivitas::with(['penempatanPKL.guru', 'penempatanPKL.siswa', 'penempatanPKL.dudi'])
            ->where('status', AktivitasStatus::MENUNGGU_VALIDASI->value)
            ->whereNull('dieskalasi_pada')
            ->where('auto_approved', false)
            ->where(function ($q) use ($cutoffDateTime): void {
                $q->where('dikirim_pada', '<=', $cutoffDateTime)
                    ->orWhere(function ($q2) use ($cutoffDateTime): void {
                        $q2->whereNull('dikirim_pada')->where('created_at', '<=', $cutoffDateTime);
                    });
            })
            ->get();

        foreach ($pendingAktivitas as $aktivitas) {
            if ($mode === 'auto_approve') {
                $aktivitas->update([
                    'status' => AktivitasStatus::DISETUJUI->value,
                    'auto_approved' => true,
                    'dieskalasi_pada' => now(),
                    'approved_at' => now(),
                    'catatan_reviewer' => "Disetujui otomatis oleh sistem (DUDI tidak merespons > {$days} hari).",
                ]);
            } else {
                $aktivitas->update([
                    'dieskalasi_pada' => now(),
                ]);

                $guruUserId = $aktivitas->penempatanPKL?->guru?->user_id;
                if ($guruUserId !== null) {
                    Notifikasi::create([
                        'user_id' => $guruUserId,
                        'judul' => 'Eskalasi Validasi Aktivitas PKL',
                        'pesan' => 'Aktivitas "' . $aktivitas->judul . '" oleh ' . ($aktivitas->penempatanPKL?->siswa?->nama ?? '-') . ' belum divalidasi DUDI lebih dari ' . $days . ' hari.',
                        'tipe' => 'warning',
                        'data' => [
                            'jenis' => 'eskalasi_aktivitas',
                            'aktivitas_id' => $aktivitas->id,
                            'penempatan_pkl_id' => $aktivitas->penempatan_pkl_id,
                        ],
                    ]);
                }
            }
            $aktivitasCount++;
        }

        $this->info("Eskalasi selesai ({$mode}): {$absensiCount} absensi, {$aktivitasCount} aktivitas diproses.");
        return 0;
    }
}
