<?php

namespace App\Notifications;

use App\Models\SupportTicket;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

final class GuestTicketLink extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public SupportTicket $ticket)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutes = config('support.guest_link_minutes');
        $url = URL::temporarySignedRoute('guest.support.access', now()->addMinutes($minutes), [
            'ticket' => $this->ticket->reference, 'version' => $this->ticket->access_version,
        ]);
        $pending = ! $this->ticket->verified_at;

        return (new MailMessage)
            ->subject($this->ticket->number().' · '.($pending ? 'Confirm your request' : 'Support request update').' | Car Business Jobs')
            ->action($pending ? 'Confirm request' : 'View request', $url)
            ->markdown('mail.support-link', ['number' => $this->ticket->number(), 'pending' => $pending, 'minutes' => $minutes]);
    }
}
