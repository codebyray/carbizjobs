<?php

namespace App\Actions;

use App\Enums\UserStatus;
use App\Models\AdminAuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Throwable;

final class SendAccountLink
{
    public function handle(User $admin, User $account, string $action): string
    {
        abort_unless(in_array($action, ['verification', 'password-reset'], true), 404);
        $event = AdminAuditEvent::begin($admin, $account, $action);
        try {
            $outcome = match (true) {
                $account->status !== UserStatus::Active => 'inactive',
                $action === 'verification' && $account->hasVerifiedEmail() => 'verified',
                ! Cache::add("support-link:$action:$account->id", true, 60) => 'throttled',
                $action === 'verification' => $this->verify($account),
                default => $this->reset($account),
            };
        } catch (Throwable $error) {
            // Mail transport exceptions can contain the message body and a live link.
            Log::warning('Account support email failed.', ['event_id' => $event->id, 'exception_type' => $error::class]);
            $outcome = 'failed';
        }
        $event->finish($outcome);

        return $outcome;
    }

    private function verify(User $account): string
    {
        $account->sendEmailVerificationNotification();

        return 'sent';
    }

    private function reset(User $account): string
    {
        return match (Password::sendResetLink(['id' => $account->id, 'email' => $account->email])) {
            Password::ResetLinkSent => 'sent',
            Password::ResetThrottled => 'throttled',
            default => 'failed',
        };
    }
}
