<?php

namespace App\Services;

use App\Enums\NoticeTopic;
use App\Events\PortalChanged;
use App\Jobs\DeliverPush;
use App\Models\PushDevice;
use App\Models\User;
use App\Notifications\PortalNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class NoticeCenter
{
    public static function eventKey(User $user, NoticeTopic $topic, string $event): string
    {
        return hash('sha256', implode(':', [$user->id, $topic->value, $event]));
    }

    // The inbox and mail queue share one transactional record. No network work on the request path.
    public static function send(?User $user, NoticeTopic $topic, string $title, string $message, string $route, array $parameters = [], ?string $event = null, array $context = []): bool
    {
        if (! $user || ! $topic->allowed($user)) {
            return false;
        }

        $inbox = $topic->enabled($user, 'inbox');
        // Refresh actionable requests even when the member has silenced their inbox.
        if (! $inbox && in_array($topic, [NoticeTopic::Interviews, NoticeTopic::Offers, NoticeTopic::ApplicationUpdates], true)) {
            PortalChanged::notify($user);
        }
        // Saved searches and employer follows use their own digest and signed unsubscribe link.
        $mail = ! in_array($topic, [NoticeTopic::Matches, NoticeTopic::Following], true) && $topic->enabled($user, 'mail');
        if (! $inbox && ! $mail) {
            return false;
        }

        $key = self::eventKey($user, $topic, $event ?? (string) Str::uuid());
        $notice = $user->notifications()->firstOrCreate(['event_key' => $key], [
            'id' => (string) Str::uuid7(),
            'type' => PortalNotice::class,
            'topic' => $topic->value,
            'inbox' => $inbox,
            'mail_status' => $mail ? 'pending' : null,
            'data' => compact('title', 'message', 'route', 'parameters') + ($context ? ['context' => $context] : []),
        ]);

        if ($notice->wasRecentlyCreated && $inbox && $topic !== NoticeTopic::Messages) {
            PortalChanged::notify($user);
        }

        if ($notice->wasRecentlyCreated && $inbox && PushDevice::configured() && PushDevice::eligible($user)) {
            $ids = PushDevice::where('user_id', $user->id)->where('version', (int) $user->moderation_version)
                ->whereJsonContains('topics', $topic->value)->pluck('id');
            foreach ($ids as $id) {
                // A queue outage must not turn an already committed application or message into a failed request.
                DB::afterCommit(function () use ($id, $notice) {
                    rescue(function () use ($id, $notice) {
                        DeliverPush::dispatch($id, $notice->id);
                    });
                });
            }
        }

        return $notice->wasRecentlyCreated;
    }

    public static function admins(NoticeTopic $topic, string $title, string $message, string $route, array $parameters = [], int|array|null $except = null, ?string $event = null): void
    {
        $access = fn ($query) => $query->where('name', 'admin.access');
        User::whereNotNull('email_verified_at')->where(fn ($query) => $query->whereHas('roles.permissions', $access)->orWhereHas('permissions', $access))
            ->when($except, fn ($q) => $q->whereNotIn('id', (array) $except))->with(['roles.permissions', 'permissions'])
            ->eachById(function (User $admin) use ($topic, $title, $message, $route, $parameters, $event) {
                self::send($admin, $topic, $title, $message, $route, $parameters, $event);
            });
    }
}
