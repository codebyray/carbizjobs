<?php

namespace App\Services;

use App\Models\JobAlert;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Throwable;

final class RuntimeHealth
{
    private Collection $signals;

    public function read(): array
    {
        $this->signals = DB::table('platform_signals')->get()->keyBy('name');
        $redis = config('queue.default') === 'redis';
        $workerAction = $redis ? 'Check Horizon and its worker processes.' : 'Check the default queue worker.';
        $checks = [
            'scheduler' => $this->pulse('scheduler', 'Scheduler', 'Run php artisan schedule:run every minute and check the cron log.'),
            'worker' => $this->pulse(PlatformSignals::workerKey(), 'Queue worker', $workerAction),
            'queue' => $this->queue(),
            'failed' => $this->failures(),
            'mail' => $this->mail(),
            'alerts' => $this->alerts(),
        ];

        if ($redis) {
            $checks['horizon'] = $this->horizon();
            $queue = config('queue.connections.redis.alerts_queue');
            if ($queue !== config('queue.connections.redis.queue')) {
                $checks['alert_worker'] = $this->pulse(PlatformSignals::workerKey($queue), 'Job alert worker', $workerAction);
                $checks['alert_queue'] = $this->queue($queue, 'Job alert queue');
            }
        }

        $tasks = [];
        foreach (PlatformSignals::TASKS as $name => [$label, $cadence, $minutes]) {
            if ($name === 'horizon:snapshot' && ! $redis) {
                continue;
            }
            $signal = $this->signals->get($name);
            $state = $this->status($signal, $minutes);
            $tasks[$name] = [
                'label' => $label, 'state' => $state, 'detail' => $cadence,
                'time' => $this->time($signal),
                'action' => "Check the scheduler log for $name and confirm its next successful run.",
            ];
        }

        return compact('checks', 'tasks');
    }

    private function status(?object $signal, int $minutes): string
    {
        $cutoff = now()->subMinutes($minutes);
        if (! $signal) {
            $started = $this->signals->get('scheduler')?->first_seen_at;

            return $started && CarbonImmutable::parse($started)->lte($cutoff) ? 'Overdue' : 'Waiting';
        }
        if (! $signal->successful) {
            return 'Failed';
        }

        return CarbonImmutable::parse($signal->seen_at)->lte($cutoff) ? 'Overdue' : 'Healthy';
    }

    private function time(?object $signal): string
    {
        return $signal ? CarbonImmutable::parse($signal->seen_at)->format('M j, H:i').' UTC' : 'No check-in yet';
    }

    private function pulse(string $key, string $label, string $action): array
    {
        $signal = $this->signals->get($key);
        $state = $this->status($signal, 5);
        $detail = $this->time($signal);

        return compact('label', 'state', 'detail', 'action');
    }

    private function horizon(): array
    {
        $label = 'Horizon';
        $action = 'Check php artisan horizon:status and the supervisor logs.';
        try {
            $masters = collect(app(MasterSupervisorRepository::class)->all());
            $state = match (true) {
                $masters->isEmpty() => 'Inactive',
                $masters->contains('status', 'paused') => 'Paused',
                default => 'Healthy',
            };
            $detail = $masters->count() === 1 ? '1 supervisor instance' : $masters->count().' supervisor instances';
        } catch (Throwable) {
            $state = 'Unavailable';
            $detail = 'Horizon status could not be read';
        }

        return compact('label', 'state', 'detail', 'action');
    }

    private function queue(?string $name = null, string $label = 'Default queue'): array
    {
        $driver = config('queue.connections.'.config('queue.default').'.driver');
        $action = 'Check the queue connection and worker capacity.';
        if (! in_array($driver, ['database', 'redis'], true)) {
            return [
                'label' => $label, 'state' => 'Unverified', 'detail' => 'Depth unavailable for this driver',
                'action' => 'Verify the queue and worker using the configured backend.',
            ];
        }
        try {
            $queue = Queue::connection();
            $pending = $queue->pendingSize($name);
            $reserved = $queue->reservedSize($name);
            $delayed = $queue->delayedSize($name);
            $oldest = $pending ? $queue->creationTimeOfOldestPendingJob($name) : null;
            $late = $oldest && $oldest <= now()->subMinutes(10)->timestamp;
            $state = $late ? 'Backlog' : 'Healthy';
            $detail = "$pending ready · $reserved reserved · $delayed delayed";
            if ($late) {
                $detail .= ' · oldest over 10 min';
            }
        } catch (Throwable) {
            $state = 'Unavailable';
            $detail = 'Queue depth could not be read';
        }

        return compact('label', 'state', 'detail', 'action');
    }

    private function failures(): array
    {
        $label = 'Failed jobs';
        $action = 'Inspect php artisan queue:failed before retrying individual jobs.';
        try {
            $config = config('queue.failed');
            if (! in_array($config['driver'], ['database', 'database-uuids'], true)) {
                return ['label' => $label, 'state' => 'Unverified', 'detail' => 'No database failure log', 'action' => 'Check the configured failure log.'];
            }
            $total = DB::connection($config['database'])->table($config['table'])
                ->where('failed_at', '>=', now()->subDay())->count();
            $state = $total ? 'Failed' : 'Healthy';
            $detail = "$total recorded in 24 hours";
        } catch (Throwable) {
            $state = 'Unavailable';
            $detail = 'Failure log unreachable';
        }

        return compact('label', 'state', 'detail', 'action');
    }

    private function mail(): array
    {
        $mail = DB::table('notifications')->whereIn('mail_status', ['failed', 'pending'])
            ->selectRaw("count(case when mail_status = 'failed' then 1 end) as failed,
                count(case when mail_status = 'pending' and created_at <= ? then 1 end) as late", [now()->subMinutes(15)])->first();

        return [
            'label' => 'Portal email', 'state' => $mail->failed ? 'Failed' : ($mail->late ? 'Overdue' : 'Healthy'),
            'detail' => "$mail->failed failed · $mail->late pending 15+ min",
            'action' => 'Check mail transport and workers. Preview retries with php artisan notifications:deliver --retry --dry-run.',
        ];
    }

    private function alerts(): array
    {
        $count = JobAlert::dueBy(now()->subMinutes(30))->count();

        return [
            'label' => 'Candidate alerts', 'state' => $count ? 'Overdue' : 'Healthy',
            'detail' => "$count overdue by 30+ min", 'action' => 'Check php artisan jobs:alerts --dry-run and the delivery worker.',
        ];
    }
}
