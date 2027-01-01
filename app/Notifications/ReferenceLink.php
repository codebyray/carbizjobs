<?php

namespace App\Notifications;

use App\Models\ProfessionalReference;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

final class ReferenceLink extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(private int $referenceId, private string $token)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return ProfessionalReference::accessible(hash('sha256', $this->token))->whereKey($this->referenceId)->exists();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $reference = ProfessionalReference::accessible(hash('sha256', $this->token))->findOrFail($this->referenceId);
        $pending = $reference->status === 'pending';

        return (new MailMessage)
            ->subject($pending ? 'Professional reference request | Car Business Jobs' : 'Your professional reference | Car Business Jobs')
            ->action($pending ? 'Review request' : 'Manage consent', route('reference.open', $this->token))
            ->markdown('mail.reference', ['pending' => $pending, 'candidate' => Str::squish(preg_replace('/[^\p{L}\p{M}\p{N} \x{2019}\x27-]/u', ' ', $reference->requested_for)) ?: 'A candidate',
                'expires' => $reference->expires_at->utc()->format('M j, Y H:i').' UTC']);
    }
}
