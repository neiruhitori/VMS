<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class AdminCreatedUserActivation extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $password,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(config('auth.verification.expire', 60)),
            [
                'id' => $notifiable->getKey(),
                'hash' => sha1($notifiable->getEmailForVerification()),
            ],
        );

        return (new MailMessage)
            ->subject('Aktivasi akun VMS')
            ->greeting("Halo {$notifiable->name},")
            ->line('Akun VMS Anda telah dibuat oleh administrator.')
            ->line("Nama: {$notifiable->name}")
            ->line("Username: {$notifiable->username}")
            ->line("Password: {$this->password}")
            ->line('Setelah membuka tautan aktivasi, Anda dapat memilih untuk mengganti password atau tetap menggunakan password di atas.')
            ->action('Aktivasi akun', $verificationUrl)
            ->line('Jika Anda tidak mengenali pembuatan akun ini, hubungi administrator.');
    }
}
