<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Dudi;
use App\Models\Guru;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\PenempatanPKL;
use App\Models\PeriodePKL;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Spatie\SimpleExcel\SimpleExcelReader;

/**
 * Bulk Excel/CSV importer for Siswa+Kelas, DUDI+User, and PenempatanPKL.
 */
class MasterDataImportService
{
    /**
     * @return array{imported: int, failed: list<array{row: int, errors: list<string>}>}
     */
    public function importSiswa(string $filePath): array
    {
        return $this->processRows($filePath, function (array $row): void {
            $validator = Validator::make($row, [
                'nis' => ['required', 'string', 'max:30'],
                'nama' => ['required', 'string', 'max:255'],
                'kelas' => ['required', 'string', 'max:100'],
                'email' => ['nullable', 'email', 'max:255'],
                'jenis_kelamin' => ['nullable', 'in:L,P,l,p'],
            ], [
                'nis.required' => 'NIS wajib diisi.',
                'nama.required' => 'Nama siswa wajib diisi.',
                'kelas.required' => 'Nama kelas wajib diisi.',
            ]);

            if ($validator->fails()) {
                throw new \RuntimeException(implode(' ', $validator->errors()->all()));
            }

            $nis = trim((string) $row['nis']);
            if (Siswa::where('nis', $nis)->exists()) {
                throw new \RuntimeException("Siswa dengan NIS {$nis} sudah terdaftar.");
            }

            $kelasName = trim((string) $row['kelas']);
            $kelas = Kelas::where('nama', $kelasName)->first();
            if ($kelas === null) {
                $jurusanKode = trim((string) ($row['jurusan_kode'] ?? ''));
                if ($jurusanKode === '') {
                    throw new \RuntimeException("Kelas '{$kelasName}' tidak ditemukan dan jurusan_kode kosong.");
                }
                $jurusan = Jurusan::firstOrCreate(
                    ['kode' => $jurusanKode],
                    ['nama' => trim((string) ($row['jurusan_nama'] ?? $jurusanKode))]
                );
                $kelas = Kelas::create([
                    'jurusan_id' => $jurusan->id,
                    'nama' => $kelasName,
                    'tingkat' => (int) ($row['tingkat'] ?? 12),
                ]);
            }

            $email = trim((string) ($row['email'] ?? ''));
            if ($email === '') {
                $email = $nis . '@siswa.pkl.local';
            }
            if (User::where('email', $email)->exists()) {
                throw new \RuntimeException("Email {$email} sudah digunakan.");
            }

            $password = trim((string) ($row['password'] ?? ''));
            if ($password === '') {
                $password = $nis;
            }

            $user = User::create([
                'name' => trim((string) $row['nama']),
                'email' => $email,
                'password' => Hash::make($password),
                'email_verified_at' => now(),
                'must_change_password' => true,
            ]);
            $user->assignRole(UserRole::SISWA->value);

            Siswa::create([
                'user_id' => $user->id,
                'kelas_id' => $kelas->id,
                'nis' => $nis,
                'nama' => trim((string) $row['nama']),
                'jenis_kelamin' => strtoupper(trim((string) ($row['jenis_kelamin'] ?? 'L'))),
            ]);
        });
    }

    /**
     * @return array{imported: int, failed: list<array{row: int, errors: list<string>}>}
     */
    public function importDudi(string $filePath): array
    {
        return $this->processRows($filePath, function (array $row): void {
            $validator = Validator::make($row, [
                'nama_perusahaan' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255'],
                'penanggung_jawab' => ['required', 'string', 'max:255'],
                'no_telepon' => ['required', 'string', 'max:20'],
                'alamat' => ['required', 'string'],
                'latitude' => ['required', 'numeric', 'between:-90,90'],
                'longitude' => ['required', 'numeric', 'between:-180,180'],
            ], [
                'nama_perusahaan.required' => 'Nama perusahaan wajib diisi.',
                'email.required' => 'Email login DUDI wajib diisi.',
                'latitude.required' => 'Latitude wajib diisi.',
                'longitude.required' => 'Longitude wajib diisi.',
            ]);

            if ($validator->fails()) {
                throw new \RuntimeException(implode(' ', $validator->errors()->all()));
            }

            $lat = (float) $row['latitude'];
            $lng = (float) $row['longitude'];
            if ($lat === 0.0 || $lng === 0.0) {
                throw new \RuntimeException('Koordinat latitude/longitude tidak boleh 0.0.');
            }

            $email = trim((string) $row['email']);
            if (User::where('email', $email)->exists()) {
                throw new \RuntimeException("Email {$email} sudah terdaftar.");
            }

            $password = trim((string) ($row['password'] ?? ''));
            if ($password === '') {
                $password = 'dudi123456';
            }

            $user = User::create([
                'name' => trim((string) $row['nama_perusahaan']),
                'email' => $email,
                'password' => Hash::make($password),
                'email_verified_at' => now(),
                'must_change_password' => true,
            ]);
            $user->assignRole(UserRole::DUDI->value);

            Dudi::create([
                'user_id' => $user->id,
                'nama_perusahaan' => trim((string) $row['nama_perusahaan']),
                'penanggung_jawab' => trim((string) $row['penanggung_jawab']),
                'email_perusahaan' => $email,
                'no_telepon' => trim((string) $row['no_telepon']),
                'alamat' => trim((string) $row['alamat']),
                'latitude' => $lat,
                'longitude' => $lng,
                'jam_masuk' => trim((string) ($row['jam_masuk'] ?? '08:00:00')) ?: '08:00:00',
                'jam_pulang' => trim((string) ($row['jam_pulang'] ?? '17:00:00')) ?: '17:00:00',
                'toleransi_keterlambatan' => (int) ($row['toleransi_keterlambatan'] ?? 15),
                'status_aktif' => true,
            ]);
        });
    }

    /**
     * @return array{imported: int, failed: list<array{row: int, errors: list<string>}>}
     */
    public function importPenempatan(string $filePath): array
    {
        return $this->processRows($filePath, function (array $row): void {
            $nis = trim((string) ($row['nis_siswa'] ?? $row['nis'] ?? ''));
            if ($nis === '') {
                throw new \RuntimeException('nis_siswa wajib diisi.');
            }
            $siswa = Siswa::where('nis', $nis)->first();
            if ($siswa === null) {
                throw new \RuntimeException("Siswa dengan NIS {$nis} tidak ditemukan.");
            }

            $emailDudi = trim((string) ($row['email_dudi'] ?? ''));
            $namaDudi = trim((string) ($row['nama_perusahaan'] ?? ''));
            $dudi = $emailDudi !== ''
                ? Dudi::whereHas('user', fn ($q) => $q->where('email', $emailDudi))->first()
                : Dudi::where('nama_perusahaan', $namaDudi)->first();

            if ($dudi === null) {
                throw new \RuntimeException('DUDI tidak ditemukan berdasarkan email_dudi/nama_perusahaan.');
            }

            $nipGuru = trim((string) ($row['nip_guru'] ?? ''));
            $emailGuru = trim((string) ($row['email_guru'] ?? ''));
            $guru = $nipGuru !== ''
                ? Guru::where('nip', $nipGuru)->first()
                : ($emailGuru !== '' ? Guru::whereHas('user', fn ($q) => $q->where('email', $emailGuru))->first() : null);

            if ($guru === null) {
                throw new \RuntimeException('Guru pembimbing tidak ditemukan (nip_guru/email_guru).');
            }

            $periodeNama = trim((string) ($row['periode_nama'] ?? ''));
            $periode = $periodeNama !== ''
                ? PeriodePKL::where('nama', $periodeNama)->first()
                : PeriodePKL::whereRaw('LOWER(status) = ?', ['aktif'])->orderByDesc('id')->first();

            if ($periode === null) {
                throw new \RuntimeException('Periode PKL aktif tidak ditemukan.');
            }

            $alreadyActive = PenempatanPKL::where('siswa_id', $siswa->id)
                ->where('periode_pkl_id', $periode->id)
                ->where('status', 'aktif')
                ->exists();

            if ($alreadyActive) {
                throw new \RuntimeException("Siswa NIS {$nis} sudah memiliki penempatan aktif di periode ini.");
            }

            PenempatanPKL::create([
                'periode_pkl_id' => $periode->id,
                'guru_id' => $guru->id,
                'dudi_id' => $dudi->id,
                'siswa_id' => $siswa->id,
                'tanggal_mulai' => !empty($row['tanggal_mulai']) ? $row['tanggal_mulai'] : $periode->tanggal_mulai,
                'tanggal_selesai' => !empty($row['tanggal_selesai']) ? $row['tanggal_selesai'] : $periode->tanggal_selesai,
                'status' => trim((string) ($row['status'] ?? 'aktif')) ?: 'aktif',
            ]);
        });
    }

    /**
     * @param callable(array<string, mixed>): void $handler
     * @return array{imported: int, failed: list<array{row: int, errors: list<string>}>}
     */
    private function processRows(string $filePath, callable $handler): array
    {
        $imported = 0;
        $failed = [];
        $rowNum = 1; // 1 = header, data starts at 2

        SimpleExcelReader::create($filePath)
            ->getRows()
            ->each(function (array $row) use (&$imported, &$failed, &$rowNum, $handler): void {
                $rowNum++;
                try {
                    DB::transaction(fn () => $handler($row));
                    $imported++;
                } catch (\Throwable $e) {
                    $failed[] = [
                        'row' => $rowNum,
                        'errors' => [$e->getMessage()],
                    ];
                }
            });

        return [
            'imported' => $imported,
            'failed' => $failed,
        ];
    }
}
