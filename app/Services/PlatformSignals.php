<?php

namespace App\Services;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class PlatformSignals
{
    // Display name, cadence and maximum age in minutes, including a grace period.
    public const TASKS = [
        'accounts:reinstate' => ['Suspension expiry', 'Every minute', 5],
        'notifications:deliver' => ['Portal email', 'Every minute', 5],
        'plans:sync' => ['Subscription reconciliation', 'Every 15 minutes', 35],
        'support:automate' => ['Support automations', 'Every 15 minutes', 35],
        'horizon:snapshot' => ['Horizon metrics', 'Every 5 minutes', 12],
        'candidates:search-alerts' => ['Candidate search alerts', 'Every minute', 5],
        'jobs:alerts' => ['Job alerts', 'Every minute', 5],
        'listings:maintain' => ['Listing maintenance', 'Hourly', 125],
        'notifications:remind' => ['Reminders', 'Hourly', 125],
        'events:remind' => ['Hiring event reminders', 'Every 5 minutes', 12],
        'hires:remind' => ['New hire reminders', 'Hourly', 125],
        'onboarding:remind' => ['Getting started reminders', 'Daily', 26 * 60],
        'jobs:sync' => ['Partner imports', 'Every 6 hours', 735],
        'admins:weekly-digest' => ['Administrator digest', 'Weekly', 8 * 1440],
        'employers:weekly-digest' => ['Employer digest', 'Weekly', 8 * 1440],
        'candidates:weekly-digest' => ['Job search summary', 'Weekly', 8 * 1440],
        'candidates:monthly-digest' => ['Career development digest', 'Monthly', 32 * 1440],
        'listing-events:prune' => ['Listing event cleanup', 'Daily', 26 * 60],
        'search-demand:prune' => ['Search cleanup', 'Daily', 26 * 60],
        'providers:prune' => ['Partner cleanup', 'Daily', 26 * 60],
        'expired-terms:prune' => ['Expiration cleanup', 'Daily', 26 * 60],
        'health:monitor' => ['Health alerts', 'Every 5 minutes', 12],
    ];

    public static function task(Event $task, bool $successful): void
    {
        if (isset(self::TASKS[$task->description])) {
            self::record($task->description, $successful);
        }
    }

    public static function workerKey(?string $queue = null): string
    {
        $connection = config('queue.default');

        return 'worker:'.sha1($connection.':'.($queue ?? config("queue.connections.$connection.queue", 'default')));
    }

    public static function worker(Looping $event): void
    {
        static $last = [];
        $connection = config('queue.default');
        if ($event->connectionName !== $connection) {
            return;
        }
        $default = config("queue.connections.$connection.queue", 'default');
        $queues = $connection === 'redis' ? [$default, config('queue.connections.redis.alerts_queue')] : [$default];

        // Idle daemon workers loop several times a minute. Limit writes per process.
        foreach (array_intersect($queues, explode(',', $event->queue ?: $default)) as $queue) {
            $key = self::workerKey($queue);
            $time = now()->timestamp;
            if (! isset($last[$key]) || $time >= $last[$key] + 30 || $time < $last[$key]) {
                $last[$key] = $time;
                self::record($key);
            }
        }
    }

    public static function record(string $name, bool $successful = true): void
    {
        try {
            $now = now('UTC');
            DB::table('platform_signals')->upsert([[
                'name' => $name, 'first_seen_at' => $now, 'seen_at' => $now, 'successful' => $successful,
            ]], ['name'], ['seen_at', 'successful']);
        } catch (Throwable $e) {
            // Monitoring must never interrupt the queue worker or scheduled command.
            Log::warning('Could not record platform check-in.', ['exception_type' => $e::class]);
        }
    }
}
