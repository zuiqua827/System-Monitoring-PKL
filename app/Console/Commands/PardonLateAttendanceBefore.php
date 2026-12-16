<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\AbsensiStatus;
use App\Models\Absensi;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PardonLateAttendanceBefore extends Command
{
    protected $signature = 'attendance:pardon-before
        {date=2026-12-14 : Batas tanggal efektif (YYYY-MM-DD); presensi dengan tanggal < date diputihkan}
        {--dry-run : Simulasikan tanpa menyimpan perubahan ke database}';

    protected $description = 'Memutihkan status terlambat/sangat_terlambat menjadi tepat waktu (hadir) sebelum tanggal efektif perbaikan (idempoten).';

    public function handle(): int
    {
        $rawDate = (string) $this->argument('date');
        $parsed = Carbon::createFromFormat('!Y-m-d', $rawDate);
        $errors = Carbon::getLastErrors();
        if ($parsed === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            $this->error("Format tanggal tidak valid: {$rawDate}. Gunakan format YYYY-MM-DD.");

            return self::FAILURE;
        }

        $cutoffDate = $parsed->format('Y-m-d');
        $isDryRun = (bool) $this->option('dry-run');

        $query = Absensi::query()
            ->whereDate('tanggal', '<', $cutoffDate)
            ->whereNotIn('status', [
                AbsensiStatus::ALPHA->value,
                'alfa',
                AbsensiStatus::IZIN->value,
                AbsensiStatus::SAKIT->value,
            ])
            ->where(function ($q): void {
                $q->whereIn('status', [
                    AbsensiStatus::TERLAMBAT->value,
                    'sangat_terlambat',
                    'Sangat Terlambat',
                    'Terlambat',
                ])->orWhere('keterangan', 'Sangat Terlambat');
            });

        $totalMatched = (clone $query)->count();

        if ($totalMatched === 0) {
            $this->info("Tidak ada record keterlambatan sebelum {$cutoffDate} yang perlu diputihkan (sudah bersih / idempoten).");

            return self::SUCCESS;
        }

        if ($isDryRun) {
            $this->info("[DRY RUN] Ditemukan {$totalMatched} record terlambat sebelum {$cutoffDate} yang akan diputihkan menjadi Tepat Waktu (hadir).");

            return self::SUCCESS;
        }

        $updatedCount = DB::transaction(function () use ($query): int {
            $count = 0;

            $query->chunkById(200, function ($records) use (&$count): void {
                foreach ($records as $record) {
                    $newKeterangan = in_array(trim((string) $record->keterangan), ['', 'Sangat Terlambat', 'Terlambat'], true)
                        ? 'Tepat Waktu (Pemutihan Masa Perbaikan)'
                        : $record->keterangan;

                    $record->update([
                        'status' => AbsensiStatus::HADIR->value,
                        'keterangan' => $newKeterangan,
                    ]);
                    $count++;
                }
            });

            return $count;
        });

        $this->info("Pemutihan selesai: {$updatedCount} record keterlambatan sebelum {$cutoffDate} berhasil diubah menjadi Tepat Waktu (hadir).");

        return self::SUCCESS;
    }
}
