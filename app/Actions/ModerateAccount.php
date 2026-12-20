<?php

namespace App\Actions;

use App\Enums\NoticeTopic;
use App\Enums\UserStatus;
use App\Models\AdminAuditEvent;
use App\Models\User;
use App\Services\NoticeCenter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

final class ModerateAccount
{
    public const DURATIONS = [1, 3, 7, 14, 30, 0];

    private static function authorized(User $actor): bool
    {
        return $actor->status === UserStatus::Active && $actor->hasVerifiedEmail()
            && $actor->can(['admin.access', 'users.view', 'users.moderate']);
    }

    public static function canChangeStatus(User $actor, User $account): bool
    {
        if ($actor->is($account) || ! self::authorized($actor)) {
            return false;
        }

        return ! ($account->hasRole('admin') || $account->can('admin.access'))
            || ($actor->hasRole('admin') && $actor->can('roles.manage'));
    }

    public function handle(User $actor, User $account, string $action, array $data): void
    {
        DB::transaction(function () use ($actor, $account, $action, $data) {
            // Lock both in a stable order so two administrators cannot disable each other.
            $users = User::whereKey([$actor->id, $account->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = $users->get($actor->id);
            $account = $users->get($account->id);
            abort_unless($account, 404);
            abort_unless($actor, 403);

            if ($action === 'note') {
                abort_unless(self::authorized($actor), 403);
                $event = AdminAuditEvent::begin($actor, $account, 'note');
                $event->comment = $data['comment'];
                $event->finish('completed');

                return;
            }

            abort_unless(self::canChangeStatus($actor, $account), 403);
            $allowed = match ($account->status) {
                UserStatus::Active => ['suspend', 'ban'],
                UserStatus::Suspended => ['reinstate', 'ban'],
                UserStatus::Banned => ['reinstate'],
            };
            if ($account->moderation_version !== (int) $data['version'] || ! in_array($action, $allowed, true)) {
                throw ValidationException::withMessages(['version' => 'Account status changed. Review the current status and try again.']);
            }

            $this->transition($actor, $account, $action, $data['comment'], (int) ($data['days'] ?? 0));
        }, 3);
    }

    public function expireDue(): void
    {
        User::where('status', UserStatus::Suspended)->where('suspended_until', '<=', now())
            ->select('id')->eachById(function (User $candidate) {
                DB::transaction(function () use ($candidate) {
                    $user = User::lockForUpdate()->find($candidate->id);
                    if ($user?->status === UserStatus::Suspended && $user->suspended_until?->lte(now())) {
                        $this->transition(null, $user, 'expired', 'The suspension period has ended.');
                    }
                }, 3);
            });
    }

    private function transition(?User $actor, User $user, string $action, string $reason, int $days = 0): void
    {
        $event = AdminAuditEvent::begin($actor, $user, $action);
        $event->previous_status = $user->status->value;
        $event->comment = $reason;

        $user->status = match ($action) {
            'suspend' => UserStatus::Suspended,
            'ban' => UserStatus::Banned,
            'reinstate', 'expired' => UserStatus::Active,
        };
        $user->suspended_until = $action === 'suspend' && $days ? now()->addDays($days) : null;
        $user->moderation_version++;
        if ($user->status !== UserStatus::Active) {
            $user->setRememberToken(null);
            Password::deleteToken($user);
        }
        $user->saveOrFail();
        $event->new_status = $user->status->value;
        $event->suspended_until = $user->suspended_until;
        $event->finish('completed');

        $title = match ($user->status) {
            UserStatus::Suspended => 'Your account has been suspended',
            UserStatus::Banned => 'Your account has been banned',
            UserStatus::Active => 'Your account has been reinstated',
        };
        $message = match ($user->status) {
            UserStatus::Suspended => $user->suspended_until
                ? 'Sign-in is suspended until '.$user->suspended_until->format('M j, Y H:i T').'.'
                : 'Sign-in is suspended until administrator review.',
            UserStatus::Banned => 'Sign-in is disabled indefinitely.',
            UserStatus::Active => 'You can sign in again.',
        };
        $user->notifications()->where('topic', NoticeTopic::AccountStatus->value)
            ->whereIn('mail_status', ['pending', 'failed'])->update(['mail_status' => 'skipped']);
        NoticeCenter::send($user, NoticeTopic::AccountStatus, $title, $message.' '.$reason,
            $user->status === UserStatus::Active ? 'login' : 'home', event: 'moderation-'.$event->id);
    }
}
