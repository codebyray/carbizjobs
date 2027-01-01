<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class ConfirmAccountAccess extends Notification
{
    public const MINUTES = 10;

    public function __construct(public readonly string $code) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirm access to your Car Business Jobs security settings')
            ->markdown('mail.confirm-account-access', ['code' => $this->code, 'minutes' => self::MINUTES]);
    }
}
