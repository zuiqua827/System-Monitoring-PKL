# Panduan Operasional: Kalender Efektif, Rekonsiliasi Desember 2026, & Arsip Bulanan

Dokumen ini menjadi checklist operasional resmi sebelum menjalankan migrasi, sinkronisasi kalender, atau rekonsiliasi absensi di lingkungan **staging/produksi** `System-Monitoring-PKL`.

---

## 1. Checklist Backup Database (WAJIB Sebelum Migrasi / Rekonsiliasi)

Lakukan seluruh langkah berikut sebelum menyentuh database aktif:

1. **Aktifkan mode pemeliharaan sementara (opsional untuk produksi ramai):**
   ```bash
   php artisan down --retry=60
   ```
2. **Backup penuh database MySQL/MariaDB (termasuk struktur & data):**
   ```bash
   mysqldump -u <DB_USER> -p --single-transaction --routines --triggers <DB_DATABASE> > backup_pkl_$(date +%Y%m%d_%H%M%S).sql
   ```
   *(Di Windows/PowerShell Laragon, ganti format timestamp dengan `$(Get-Date -Format 'yyyyMMdd_HHmmss')`.)*
3. **Verifikasi ukuran & isi file backup:**
   - Pastikan ukuran file `.sql` > 0 KB dan tidak terpotong (cek baris akhir `-- Dump completed`).
   - Simpan salinan backup di luar folder webroot publik.
4. **Cek status migrasi saat ini sebelum menjalankan migrasi baru:**
   ```bash
   php artisan migrate:status
   ```

---

## 2. Urutan Eksekusi Deployment & Migrasi

1. **Pull kode & install dependensi:**
   ```bash
   composer install --no-dev --optimize-autoloader
   npm ci && npm run build
   ```
2. **Jalankan migrasi database secara aman (tanpa menghapus data lama):**
   ```bash
   php artisan migrate --force
   ```
   Migrasi baru yang dijalankan:
   - `2027_01_02_000001_add_metadata_to_hari_libur_table` (menambah `kategori` & `created_by` pada `hari_libur`).
   - `2027_01_02_000002_create_absensi_reconciliations_table` (tabel audit & rekonsiliasi absensi non-destruktif).
3. **Bersihkan cache aplikasi & view:**
   ```bash
   php artisan optimize:clear
   php artisan view:clear
   php artisan route:cache
   ```
4. **Nonaktifkan mode pemeliharaan:**
   ```bash
   php artisan up
   ```

---

## 3. SOP Sinkronisasi Kalender & Rekonsiliasi Desember 2026

1. **Dry-Run sebelum sinkronisasi kalender:**
   Selalu jalankan simulasi terlebih dahulu untuk melihat tanggal/record yang terdampak tanpa mengubah database:
   ```bash
   php artisan attendance:resync-calendar --from=2026-12-01 --to=2026-12-31 --dry-run
   ```
2. **Eksekusi sinkronisasi aman (jika hasil dry-run sudah sesuai):**
   ```bash
   php artisan attendance:resync-calendar --from=2026-12-01 --to=2026-12-31
   ```
   *Catatan:* Perintah ini hanya melakukan soft-delete pada record `alfa` otomatis yang bentrok dengan hari libur resmi dan tidak menyentuh log check-in/check-out mentah siswa.
3. **Alur Rekonsiliasi Resmi (Non-Destruktif):**
   - **Admin** meninjau hasil audit per DUDI pada menu **Rekonsiliasi Absensi** atau **Arsip Bulanan**.
   - **DUDI** mengonfirmasi hari libur / ketidakhadiran / data belum lengkap (`perlu_verifikasi`) dan mengajukan usulan koreksi (`menunggu_persetujuan`).
   - **Guru Pembimbing** memvalidasi usulan koreksi (`terverifikasi`).
   - Hanya record berstatus `terverifikasi` yang memengaruhi rekap resmi dan kalkulasi ulang nilai `PenilaianService`.
   - Data dengan `jam_masuk != null` dan `jam_keluar == null` ditandai `perlu_verifikasi` — **jangan pernah mengarang jam check-in/check-out**.

---

## 4. Checklist Verifikasi Pasca-Deploy

- [ ] `php artisan migrate:status` menunjukkan seluruh migrasi berstatus `Ran`.
- [ ] Dashboard utama (Admin, Guru, DUDI, Siswa) hanya menampilkan metrik periode bulan aktif dan tautan ke **Arsip Bulanan**.
- [ ] Menu **Arsip Bulanan** dapat memfilter **Bulan (Desember 2026)**, **Tahun**, **Nama Siswa/NIS**, dan **DUDI** sesuai hak akses masing-masing role (`403` untuk akses lintas kepemilikan).
- [ ] Data historis **Desember 2026** tetap dapat dibuka, diaudit, dan dikoreksi melalui **Rekonsiliasi Absensi** dengan `AuditLog` tercatat lengkap.
- [ ] Nilai akhir (`Penilaian`) valid sebelumnya tidak terhapus atau berubah akibat pergantian bulan.
