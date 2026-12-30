<?php

namespace App\Notifications;

use App\Models\EarlyAccessInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class EarlyAccessInvite extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public EarlyAccessInvitation $invitation, private string $token)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return EarlyAccessInvitation::grant(hash('sha256', $this->token))?->is($this->invitation) === true;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $role = $this->invitation->role;

        return (new MailMessage)
            ->subject('Your Car Business Jobs '.$role.' invitation')
            ->action('Create '.$role.' account', route('invitations.open', $this->token))
            ->markdown('mail.invitation', ['role' => $role, 'expires' => $this->invitation->expires_at->utc()->format('M j, Y \a\t H:i').' UTC']);
    }
}
