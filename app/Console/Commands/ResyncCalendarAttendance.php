<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\AbsensiStatus;
use App\Models\Absensi;
use App\Models\AuditLog;
use App\Models\HariLibur;
use App\Models\Penilaian;
use App\Services\Interfaces\PenilaianServiceInterface;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ResyncCalendarAttendance extends Command
{
    protected $signature = 'attendance:resync-calendar
        {--from= : Tanggal mulai YYYY-MM-DD (default: 30 hari terakhir)}
        {--to= : Tanggal akhir YYYY-MM-DD (default: kemarin)}
        {--dudi_id= : Filter opsional untuk DUDI tertentu}
        {--dry-run : Simulasikan perubahan tanpa mengubah database}';

    protected $description = 'Merapikan record alpha otomatis pada tanggal libur/dikecualikan tanpa menghapus log absensi riil (aman & idempoten).';

    public function handle(PenilaianServiceInterface $penilaianService): int
    {
        $timezone = (string) config('pkl.absensi.timezone', 'Asia/Jakarta');
        $today = Carbon::today($timezone);
        $yesterday = $today->copy()->subDay();

        $fromDate = $this->option('from')
            ? Carbon::parse((string) $this->option('from'), $timezone)->toDateString()
            : $today->copy()->subDays(30)->toDateString();

        $toDate = $this->option('to')
            ? Carbon::parse((string) $this->option('to'), $timezone)->toDateString()
            : $yesterday->toDateString();

        $dudiId = $this->option('dudi_id') !== null ? (int) $this->option('dudi_id') : null;
        $isDryRun = (bool) $this->option('dry-run');

        $candidates = Absensi::query()
            ->with(['penempatanPKL.dudi.operationalHours'])
            ->whereDate('tanggal', '>=', $fromDate)
            ->whereDate('tanggal', '<=', $toDate)
            ->whereIn('status', [AbsensiStatus::ALPHA->value, 'alfa'])
            ->whereNull('jam_masuk')
            ->whereNull('jam_keluar')
            ->when($dudiId !== null, function ($q) use ($dudiId): void {
                $q->whereHas('penempatanPKL', fn ($pq) => $pq->where('dudi_id', $dudiId));
            })
            ->orderBy('tanggal')
            ->get();

        $staleAlphaIds = [];
        $affectedPenempatanIds = [];

        foreach ($candidates as $absensi) {
            $tanggal = $absensi->tanggal->format('Y-m-d');
            $dudi = $absensi->penempatanPKL->dudi;
            $dateCarbon = Carbon::parse($tanggal, $timezone);
            $isHoliday = HariLibur::isHoliday($tanggal);
            $isOp = ! $isHoliday && $dudi->isHariOperasionalOnDate($dateCarbon);

            if (! $isOp) {
                $staleAlphaIds[] = $absensi->id;
                $affectedPenempatanIds[(int) $absensi->penempatan_pkl_id] = true;
            }
        }

        if ($staleAlphaIds === []) {
            $this->info("Tidak ada record alpha otomatis pada hari libur/dikecualikan antara {$fromDate} s/d {$toDate} (sudah sinkron).");

            return self::SUCCESS;
        }

        if ($isDryRun) {
            $this->info(sprintf(
                '[DRY RUN] Ditemukan %d record alpha otomatis pada tanggal libur/dikecualikan (%s s/d %s) di %d penempatan yang akan diarsipkan (soft-delete).',
                count($staleAlphaIds),
                $fromDate,
                $toDate,
                count($affectedPenempatanIds),
            ));

            return self::SUCCESS;
        }

        $archivedCount = DB::transaction(function () use ($staleAlphaIds, $fromDate, $toDate, $dudiId): int {
            $count = 0;
            $archivedDetails = [];

            Absensi::query()
                ->whereIn('id', $staleAlphaIds)
                ->chunkById(100, function ($rows) use (&$count, &$archivedDetails): void {
                    foreach ($rows as $row) {
                        $archivedDetails[] = [
                            'absensi_id' => $row->id,
                            'penempatan_pkl_id' => $row->penempatan_pkl_id,
                            'tanggal' => $row->tanggal->format('Y-m-d'),
                            'status' => $row->status,
                        ];
                        $row->delete();
                        $count++;
                    }
                });

            AuditLog::create([
                'user_id' => null,
                'action' => 'resync_calendar_attendance',
                'table_name' => 'absensi',
                'record_id' => $dudiId,
                'old_values' => ['archived_stale_alphas' => $archivedDetails],
                'new_values' => [
                    'from' => $fromDate,
                    'to' => $toDate,
                    'archived_count' => $count,
                ],
            ]);

            return $count;
        });

        $recalculatedCount = 0;
        if ($affectedPenempatanIds !== []) {
            Penilaian::query()
                ->whereIn('penempatan_pkl_id', array_keys($affectedPenempatanIds))
                ->where('status', '!=', 'final')
                ->chunkById(100, function ($penilaians) use ($penilaianService, &$recalculatedCount): void {
                    foreach ($penilaians as $penilaian) {
                        $penilaianService->recalculate($penilaian);
                        $recalculatedCount++;
                    }
                });
        }

        $this->info("Re-sync selesai: {$archivedCount} record alpha otomatis pada hari libur diarsipkan (soft-delete), dan {$recalculatedCount} penilaian non-final disinkronkan.");

        return self::SUCCESS;
    }
}
