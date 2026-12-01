<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\MasterDataImportService;
use Illuminate\Console\Command;

class ImportMasterDataCommand extends Command
{
    protected $signature = 'pkl:import-master
                            {type : Jenis data: siswa, dudi, atau penempatan}
                            {file : Path absolut/relatif ke file Excel (.xlsx) atau CSV (.csv)}';

    protected $description = 'Import massal data master PKL (siswa+kelas, dudi+akun+koordinat, penempatan aktif) dari Excel/CSV.';

    public function handle(MasterDataImportService $importer): int
    {
        $type = strtolower((string) $this->argument('type'));
        $file = (string) $this->argument('file');

        if (!is_file($file)) {
            $this->error("File tidak ditemukan: {$file}");
            return self::FAILURE;
        }

        $result = match ($type) {
            'siswa' => $importer->importSiswa($file),
            'dudi' => $importer->importDudi($file),
            'penempatan' => $importer->importPenempatan($file),
            default => null,
        };

        if ($result === null) {
            $this->error("Tipe '{$type}' tidak valid. Gunakan: siswa, dudi, atau penempatan.");
            return self::FAILURE;
        }

        $this->info("Import {$type} selesai: {$result['imported']} baris berhasil, " . count($result['failed']) . ' baris gagal.');

        if ($result['failed'] !== []) {
            $rows = array_map(fn (array $item) => [
                $item['row'],
                implode('; ', $item['errors']),
            ], $result['failed']);

            $this->table(['Baris', 'Alasan Gagal'], $rows);
        }

        return self::SUCCESS;
    }
}
