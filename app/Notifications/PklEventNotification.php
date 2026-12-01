<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PklEventNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $judul,
        private readonly string $pesan,
        private readonly ?string $actionUrl = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage())
            ->subject('[Monitoring PKL] ' . $this->judul)
            ->greeting('Halo, ' . ($notifiable->name ?? 'Pengguna'))
            ->line($this->pesan);

        if ($this->actionUrl !== null) {
            $mail->action('Lihat Detail', $this->actionUrl);
        }

        return $mail->line('Terima kasih telah menggunakan Sistem Monitoring PKL.');
    }
}
