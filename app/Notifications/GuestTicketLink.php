<?php

namespace App\Notifications;

use App\Enums\SupportAction;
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

    public function __construct(public SupportTicket $ticket, public ?SupportAction $action = null, public ?int $at = null)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        if (! isset($this->action)) {
            return true;
        }
        $ticket = $this->ticket->fresh();

        return $ticket && $ticket->guest() && $this->action->current($ticket, $this->at);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutes = config('support.guest_link_minutes');
        $url = URL::temporarySignedRoute('guest.support.access', now()->addMinutes($minutes), [
            'ticket' => $this->ticket->reference, 'version' => $this->ticket->access_version,
        ]);
        $pending = ! $this->ticket->verified_at;
        $action = $this->action ?? null;
        $title = $action?->title() ?? ($pending ? 'Confirm your request' : 'Support request update');

        return (new MailMessage)
            ->subject($this->ticket->number().' · '.$title.' | Car Business Jobs')
            ->action($pending ? 'Confirm request' : 'View request', $url)
            ->markdown('mail.support-link', ['number' => $this->ticket->number(), 'pending' => $pending, 'minutes' => $minutes, 'update' => $action?->message()]);
    }
}
