<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LoginOtpCode extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $code,
        public readonly int $expiresInMinutes = 10,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Kode OTP masuk VMS')
            ->greeting('Verifikasi login VMS')
            ->line('Gunakan kode berikut untuk melanjutkan login:')
            ->line($this->code)
            ->line("Kode berlaku selama {$this->expiresInMinutes} menit dan hanya dapat digunakan sekali.")
            ->line('Jika Anda tidak meminta kode ini, abaikan email ini.');
    }
}
