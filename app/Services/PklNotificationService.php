<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Dudi;
use App\Models\Notifikasi;
use App\Models\User;
use App\Notifications\PklEventNotification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Centralized notification dispatcher for In-App, Email, and WhatsApp (ready adapter).
 */
class PklNotificationService
{
    /**
     * @param array<string, mixed> $data
     */
    public function notifyUser(
        ?User $user,
        string $judul,
        string $pesan,
        string $tipe = 'info',
        array $data = [],
        ?string $actionUrl = null,
    ): void {
        if ($user === null) {
            return;
        }

        $allowedTypes = ['info', 'success', 'warning', 'danger'];
        $safeType = in_array($tipe, $allowedTypes, true) ? $tipe : 'info';

        Notifikasi::create([
            'user_id' => $user->id,
            'judul' => $judul,
            'pesan' => $pesan,
            'tipe' => $safeType,
            'data' => $data,
        ]);

        if (config('pkl.notifikasi.email_enabled', true) && !empty($user->email)) {
            try {
                $user->notify(new PklEventNotification($judul, $pesan, $actionUrl));
            } catch (\Throwable $e) {
                Log::warning('Gagal mengirim notifikasi email PKL: ' . $e->getMessage(), [
                    'user_id' => $user->id,
                ]);
            }
        }

        $this->dispatchWhatsApp($user->phone, "*{$judul}*\n{$pesan}");
    }

    /**
     * @param array<string, mixed> $data
     */
    public function notifyDudiMentors(
        ?Dudi $dudi,
        string $judul,
        string $pesan,
        string $tipe = 'info',
        array $data = [],
        ?string $actionUrl = null,
    ): void {
        if ($dudi === null) {
            return;
        }

        $dudi->loadMissing(['user', 'pembimbingUsers']);

        $recipients = collect();
        if ($dudi->user !== null) {
            $recipients->push($dudi->user);
        }
        foreach ($dudi->pembimbingUsers as $mentor) {
            $recipients->push($mentor);
        }

        $recipients->unique('id')->each(function (User $recipient) use ($judul, $pesan, $tipe, $data, $actionUrl): void {
            $this->notifyUser($recipient, $judul, $pesan, $tipe, $data, $actionUrl);
        });
    }

    /**
     * WhatsApp gateway adapter hook (connects to whatsapp-gateway when configured).
     */
    public function dispatchWhatsApp(?string $phone, string $message): void
    {
        if (!config('pkl.notifikasi.whatsapp_enabled', false) || empty($phone)) {
            return;
        }

        $gatewayUrl = config('pkl.notifikasi.whatsapp_gateway_url');
        if (empty($gatewayUrl) || !is_string($gatewayUrl)) {
            return;
        }

        try {
            Http::timeout(5)->post(rtrim($gatewayUrl, '/') . '/send-message', [
                'phone' => $phone,
                'message' => $message,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirim notifikasi WhatsApp: ' . $e->getMessage());
        }
    }
}
