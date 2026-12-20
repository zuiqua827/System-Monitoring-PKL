<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Pengaturan Absensi PKL
    |--------------------------------------------------------------------------
    */
    'absensi' => [
        // Timezone server untuk pencatatan tanggal, jam_masuk, dan jam_keluar
        'timezone' => env('PKL_TIMEZONE', 'Asia/Jakarta'),

        // Jarak maksimal yang diizinkan dari titik koordinat DUDI (dalam meter)
        'max_radius_meters' => (int) env('PKL_MAX_RADIUS_METERS', 100),

        // Batas toleransi tambahan dari akurasi GPS perangkat (meter) agar tidak gagal saat sinyal drift wajar
        'max_accuracy_tolerance_meters' => (int) env('PKL_MAX_ACCURACY_TOLERANCE_METERS', 50),

        // Wajib melampirkan foto saat check-in dan check-out
        'require_photo' => (bool) env('PKL_REQUIRE_PHOTO', true),

        // Jika false, hanya mengizinkan kamera langsung (foto_base64) dan menolak upload galeri
        'allow_gallery_upload' => (bool) env('PKL_ALLOW_GALLERY_UPLOAD', false),

        // Batas maksimal ukuran foto (dalam KB)
        'max_photo_size_kb' => (int) env('PKL_MAX_PHOTO_SIZE_KB', 5120),

        // Dimensi maksimal (lebar/tinggi) setelah resize di server (dalam pixel)
        'photo_max_dimension' => (int) env('PKL_PHOTO_MAX_DIMENSION', 1280),

        // Kualitas kompresi JPEG di server (1-100)
        'photo_quality' => (int) env('PKL_PHOTO_QUALITY', 80),

        // Disk penyimpanan foto sensitif ('local' = storage/app/private)
        'photo_disk' => env('PKL_PHOTO_DISK', 'local'),

        // Wajib mengirim koordinat GPS ketika DUDI sudah memiliki koordinat
        'require_gps_when_dudi_has_coords' => (bool) env('PKL_REQUIRE_GPS_WHEN_DUDI_HAS_COORDS', true),

        // Jika true, check-in/out di luar radius akan ditolak; jika false, tetap masuk dengan flag di_luar_radius
        'enforce_radius' => (bool) env('PKL_ENFORCE_RADIUS', true),

        // Terapkan validasi radius GPS juga saat check-out
        'enforce_checkout_radius' => (bool) env('PKL_ENFORCE_CHECKOUT_RADIUS', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Pengaturan Aktivitas / Jurnal Harian PKL
    |--------------------------------------------------------------------------
    */
    'aktivitas' => [
        // Wajib sudah check-in hari ini sebelum mengisi aktivitas harian
        'require_check_in' => (bool) env('PKL_AKTIVITAS_REQUIRE_CHECK_IN', true),

        // Toleransi pengisian mundur (hari), mis. 2 = bisa isi H-1 sampai H-2 dengan alasan wajib
        'max_backdate_days' => (int) env('PKL_AKTIVITAS_MAX_BACKDATE_DAYS', 2),
    ],

    /*
    |--------------------------------------------------------------------------
    | Daftar Hari Libur Tambahan (YYYY-MM-DD) selain tabel hari_libur
    |--------------------------------------------------------------------------
    */
    'hari_libur' => [],

    /*
    |--------------------------------------------------------------------------
    | Pengaturan Eskalasi Validasi DUDI
    |--------------------------------------------------------------------------
    */
    'eskalasi' => [
        // Jumlah hari tunggu sebelum eskalasi jika DUDI belum merespons
        'pending_days_threshold' => (int) env('PKL_ESCALATION_DAYS', 3),

        // Mode eskalasi: 'escalate_to_guru' atau 'auto_approve'
        'mode' => env('PKL_ESCALATION_MODE', 'escalate_to_guru'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Pengaturan Rekap & Laporan
    |--------------------------------------------------------------------------
    */
    'rekap' => [
        // Rekap kehadiran/nilai hanya menghitung kehadiran yang sudah divalidasi (disetujui) jika true
        'only_validated' => (bool) env('PKL_REKAP_ONLY_VALIDATED', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Pengaturan Penilaian & Tanggal Efektif Keterlambatan
    |--------------------------------------------------------------------------
    */
    'penilaian' => [
        // Tanggal mulai berlakunya penalti keterlambatan (YYYY-MM-DD); sebelum tanggal ini diputihkan
        'effective_lateness_date' => env('PKL_EFFECTIVE_LATENESS_DATE', '2026-12-14'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Pengaturan Notifikasi (In-App, Email, & WhatsApp Gateway)
    |--------------------------------------------------------------------------
    */
    'notifikasi' => [
        'email_enabled' => (bool) env('PKL_NOTIFY_EMAIL', true),
        'whatsapp_enabled' => (bool) env('PKL_NOTIFY_WHATSAPP', false),
        'whatsapp_gateway_url' => env('PKL_WHATSAPP_GATEWAY_URL'),
        'whatsapp_api_key' => env('WA_GATEWAY_API_KEY'),
        'cors_origin' => env('CORS_ORIGIN', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Pengaturan Data Master DUDI
    |--------------------------------------------------------------------------
    */
    'dudi' => [
        // Wajib mengisi koordinat latitude/longitude yang valid (bukan 0.0) di form admin DUDI
        'require_coordinates' => (bool) env('PKL_DUDI_REQUIRE_COORDINATES', true),
    ],
];
