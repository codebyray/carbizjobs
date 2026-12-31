<?php

namespace App\Jobs;

use App\Enums\NoticeTopic;
use App\Models\JobAlert;
use App\Models\PushDevice;
use App\Notifications\PortalNotice;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use RuntimeException;
use Throwable;

final class DeliverPush implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public int $uniqueFor = 900;

    public function __construct(public string $deviceId, public ?string $noticeId = null) {}

    public function uniqueId(): string
    {
        return $this->deviceId.':'.($this->noticeId ?? 'test');
    }

    public function handle(): void
    {
        if (! PushDevice::configured() || ! ($device = PushDevice::with('user')->find($this->deviceId))) {
            return;
        }

        $user = $device->user;
        if (! $user || $device->version !== (int) $user->moderation_version || ! PushDevice::eligible($user)) {
            $device->delete();

            return;
        }

        if ($this->noticeId !== null) {
            $notice = $user->notifications()->where('inbox', true)->whereNull('read_at')
                ->where('created_at', '>', now()->subMinutes(15))->find($this->noticeId);
            if (! $notice || ! in_array($notice->topic, $device->topics, true)
                || ! isset(PushDevice::choices($user)[$notice->topic])
                || ! (new PortalNotice(NoticeTopic::from($notice->topic), $notice->data))->isActionable($user, forDelivery: true)) {
                return;
            }
            $alertId = $notice->data['context']['alert_id'] ?? null;
            if ($alertId && ! JobAlert::where('user_id', $user->id)->where('is_enabled', true)->whereKey($alertId)->exists()) {
                return;
            }
        }

        $subscription = $device->subscription;
        if (! PushDevice::acceptsEndpoint($subscription['endpoint'])) {
            return;
        }
        try {
            $report = app(WebPush::class)->sendOneNotification(
                Subscription::create($subscription + ['contentEncoding' => 'aes128gcm']),
                $this->noticeId ? 'inbox' : 'test',
                ['TTL' => 300],
            );
        } catch (Throwable) {
            // Transport exceptions can include private capability URLs or key material.
            throw new RuntimeException('Push delivery could not reach the browser service.');
        }

        if ($report->isSubscriptionExpired()) {
            $device->delete();
        } elseif ($report->isSuccess()) {
            $device->last_sent_at = now();
            $device->save();
        } else {
            throw new RuntimeException('Push service rejected delivery ('.($report->getResponse()?->getStatusCode() ?? 'network').').');
        }
    }
}
