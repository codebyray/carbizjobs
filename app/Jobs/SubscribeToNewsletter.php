<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Newsletter;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class SubscribeToNewsletter implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public function __construct(public int $userId, private string $email, private string $listId) {}

    public function handle(): void
    {
        // Consent belongs to this address and list, even if either changes while queued.
        if ($this->listId === config('services.emailoctopus.list_id') && User::find($this->userId)?->email === $this->email) {
            Newsletter::subscribe($this->email);
        }
    }
}
