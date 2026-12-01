# System Monitoring PKL

Aplikasi monitoring Praktik Kerja Lapangan (PKL) berbasis Laravel untuk role **Super Admin**, **Guru**, **DUDI**, dan **Siswa**.

## Persyaratan Penting: HTTPS (Wajib untuk Kamera & GPS)

Fitur presensi siswa menggunakan API browser **`navigator.mediaDevices.getUserMedia` (Kamera)** dan **`navigator.geolocation` (GPS)**. Browser modern (Chrome, Safari, Edge, Firefox) **memblokir akses kamera dan GPS pada koneksi HTTP biasa** (kecuali `localhost`/`127.0.0.1`).

* **Produksi / Staging:** Aplikasi **wajib** dijalankan melalui **HTTPS** (`APP_URL=https://domain-anda.sch.id`) dengan sertifikat SSL valid (mis. Let's Encrypt / Cloudflare / reverse proxy Nginx).
* **Pengujian di HP via jaringan lokal:** Gunakan HTTPS tunnel (mis. `ngrok`, `cloudflared`) atau SSL lokal agar kamera & GPS berfungsi di perangkat mobile.

## Konfigurasi Kebijakan PKL (`config/pkl.php` & `.env`)

```env
PKL_TIMEZONE=Asia/Jakarta
PKL_MAX_RADIUS_METERS=100
PKL_REQUIRE_PHOTO=true
PKL_ALLOW_GALLERY_UPLOAD=false
PKL_REQUIRE_GPS_WHEN_DUDI_HAS_COORDS=true
PKL_ENFORCE_RADIUS=true
PKL_ENFORCE_CHECKOUT_RADIUS=true

PKL_AKTIVITAS_REQUIRE_CHECK_IN=true
PKL_AKTIVITAS_MAX_BACKDATE_DAYS=2

PKL_ESCALATION_DAYS=3
PKL_ESCALATION_MODE=escalate_to_guru # atau auto_approve
PKL_REKAP_ONLY_VALIDATED=true

PKL_NOTIFY_EMAIL=true
PKL_NOTIFY_WHATSAPP=false
PKL_WHATSAPP_GATEWAY_URL=
```

## Penjadwalan Otomatis (Cron / Laravel Scheduler)

Tambahkan cron job berikut di server produksi agar scheduler harian berjalan:

```bash
* * * * * cd /path/to/project && php artisan schedule:run >> /dev/null 2>&1
```

Jadwal aktif di `routes/console.php`:
* `00:10` — `absensi:mark-alfa`: menutup check-out menggantung (`lupa_checkout`) dan menandai `alpha` pada hari operasional (melewati hari libur di tabel `hari_libur` & `config/pkl.php`).
* `08:00` — `pkl:escalate-pending-validations`: eskalasi ke Guru atau `auto_approve` jika DUDI tidak merespons melewati `PKL_ESCALATION_DAYS`.
* `09:30` — `pkl:send-siswa-reminders`: pengingat absensi dan pengisian kegiatan bagi siswa aktif.
