<?php

namespace App\Notifications;

use App\Models\EarlyAccessInvitation;
use App\Services\FoundingProgram;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class EarlyAccessInvite extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public EarlyAccessInvitation $invitation, private string $token, private bool $founding = false)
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
        $founding = $role === 'employer' && ($this->founding ?? false) && FoundingProgram::overview()['open'];

        return (new MailMessage)
            ->subject($founding ? 'An invitation to apply for the Founding Employer program' : 'Your Car Business Jobs '.$role.' invitation')
            ->action('Create '.$role.' account', route('invitations.open', $this->token))
            ->markdown('mail.invitation', ['role' => $role, 'founding' => $founding, 'expires' => $this->invitation->expires_at->utc()->format('M j, Y \a\t H:i').' UTC']);
    }
}
