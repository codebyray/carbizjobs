<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class BusinessEmailCode extends Notification
{
    public const MINUTES = 15;

    public function __construct(public readonly string $code) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Verify your business email for Car Business Jobs')
            ->line('Enter this code on your company’s business verification page within '.self::MINUTES.' minutes.')
            ->line($this->code)
            ->line('Do not share this code. If you did not request it, you can ignore this email.');
    }
}
