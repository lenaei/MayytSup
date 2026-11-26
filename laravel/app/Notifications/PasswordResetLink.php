<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PasswordResetLink extends Notification
{
    public function __construct(private readonly string $url, private readonly int $expiresInMinutes) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Réinitialisation de ton mot de passe MayttSup')
            ->markdown('emails.password-reset', [
                'url' => $this->url,
                'expiresInMinutes' => $this->expiresInMinutes,
            ]);
    }
}
