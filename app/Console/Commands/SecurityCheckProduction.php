<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

class SecurityCheckProduction extends Command
{
    protected $signature = 'security:check-prod';

    protected $description = 'Memverifikasi konfigurasi keamanan wajib sebelum/saat deployment production (fail-fast).';

    public function handle(): int
    {
        $failures = [];

        if (config('app.env') !== 'production') {
            $failures[] = 'APP_ENV harus bernilai "production" (saat ini: ' . (string) config('app.env') . ').';
        }

        if (config('app.debug') === true) {
            $failures[] = 'APP_DEBUG harus bernilai false di server production.';
        }

        if (config('session.secure') !== true) {
            $failures[] = 'SESSION_SECURE_COOKIE harus bernilai true di production (HTTPS).';
        }

        $clientSecret = trim((string) config('services.sipintu.client_secret'));
        $webhookSecret = trim((string) config('services.sipintu.webhook_secret'));
        if ($webhookSecret !== '' && $clientSecret !== '' && hash_equals($clientSecret, $webhookSecret)) {
            $failures[] = 'SIPINTU_WEBHOOK_SECRET tidak boleh sama dengan SIPINTU_CLIENT_SECRET.';
        }

        $waEnabled = (bool) config('pkl.notifikasi.whatsapp_enabled', false);
        $waKey = trim((string) config('pkl.notifikasi.whatsapp_api_key', ''));
        if ($waEnabled && strlen($waKey) < 16) {
            $failures[] = 'WA_GATEWAY_API_KEY / GATEWAY_AUTH_TOKEN wajib diisi minimal 16 karakter saat WhatsApp aktif.';
        }

        $corsOrigin = trim((string) config('pkl.notifikasi.cors_origin', ''));
        if ($corsOrigin === '*') {
            $failures[] = 'CORS_ORIGIN tidak boleh menggunakan wildcard (*).';
        }

        if ($failures !== []) {
            $this->error('Pemeriksaan keamanan production GAGAL:');
            foreach ($failures as $failure) {
                $this->line(' - ' . $failure);
            }

            return self::FAILURE;
        }

        $this->info('Seluruh pemeriksaan keamanan production LULUS.');

        return self::SUCCESS;
    }
}
