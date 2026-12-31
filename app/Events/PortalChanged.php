<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final class PortalChanged implements ShouldBroadcast, ShouldDispatchAfterCommit, ShouldRescue
{
    public int $tries = 1;

    private function __construct(private string $channel) {}

    public static function enabled(): bool
    {
        return config('broadcasting.default') === 'reverb'
            && filled(config('broadcasting.connections.reverb.key'))
            && filled(config('broadcasting.connections.reverb.secret'))
            && filled(config('broadcasting.connections.reverb.app_id'))
            && filled(config('broadcasting.connections.reverb.options.host'));
    }

    public static function eligible(User $user): bool
    {
        return $user->hasVerifiedEmail() && ! $user->can('admin.access')
            && ($user->can('candidate-portal') || $user->can('employer-portal'));
    }

    public static function channel(User $user): string
    {
        return 'portal.'.hash_hmac('sha256', "portal:{$user->id}:".(int) $user->moderation_version, config('app.key'));
    }

    public static function notify(?User ...$members): void
    {
        if (! self::enabled()) {
            return;
        }

        foreach ($members as $member) {
            if ($member && self::eligible($member)) {
                event(new self(self::channel($member)));
            }
        }
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel($this->channel);
    }

    public function broadcastAs(): string
    {
        return 'portal.changed';
    }

    // A wake-up signal only. Even already-connected browsers must pass fresh HTTP access checks.
    public function broadcastWith(): array
    {
        return [];
    }
}
