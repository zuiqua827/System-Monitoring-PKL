<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\DataReadinessService;
use Illuminate\Console\Command;

class CheckDataCompletenessCommand extends Command
{
    protected $signature = 'pkl:check-data-completeness';

    protected $description = 'Memeriksa kelengkapan data master PKL (siswa tanpa penempatan aktif, DUDI tanpa akun/koordinat).';

    public function handle(DataReadinessService $readiness): int
    {
        $siswaTanpaPenempatan = $readiness->getSiswaTanpaPenempatanAktif();
        $dudiTanpaAkun = $readiness->getDudiTanpaAkun();
        $dudiTanpaKoordinat = $readiness->getDudiTanpaKoordinat();

        $this->info('=== Laporan Kelengkapan Data Master PKL ===');
        $this->line('Siswa tanpa penempatan aktif : ' . $siswaTanpaPenempatan->count());
        $this->line('DUDI tanpa akun user DUDI    : ' . $dudiTanpaAkun->count());
        $this->line('DUDI tanpa koordinat GPS     : ' . $dudiTanpaKoordinat->count());

        if ($siswaTanpaPenempatan->isNotEmpty()) {
            $this->newLine();
            $this->warn('Daftar Siswa Tanpa Penempatan Aktif:');
            $this->table(
                ['NIS', 'Nama', 'Kelas', 'Jurusan'],
                $siswaTanpaPenempatan->map(fn ($s) => [
                    $s->nis,
                    $s->nama,
                    $s->kelas?->nama ?? '-',
                    $s->kelas?->jurusan?->kode ?? '-',
                ])->all()
            );
        }

        if ($dudiTanpaAkun->isNotEmpty()) {
            $this->newLine();
            $this->warn('Daftar DUDI Tanpa Akun User Role DUDI:');
            $this->table(
                ['ID', 'Nama Perusahaan', 'Email Perusahaan'],
                $dudiTanpaAkun->map(fn ($d) => [$d->id, $d->nama_perusahaan, $d->email_perusahaan ?? '-'])->all()
            );
        }

        if ($dudiTanpaKoordinat->isNotEmpty()) {
            $this->newLine();
            $this->warn('Daftar DUDI Tanpa Koordinat GPS:');
            $this->table(
                ['ID', 'Nama Perusahaan', 'Latitude', 'Longitude'],
                $dudiTanpaKoordinat->map(fn ($d) => [$d->id, $d->nama_perusahaan, $d->latitude ?? '-', $d->longitude ?? '-'])->all()
            );
        }

        return self::SUCCESS;
    }
}
