<?php

namespace App\Services;

use App\Console\Commands\DemoJobs;
use App\Enums\NoticeTopic;
use App\Models\JobOrder;
use App\Models\JobReport;
use App\Models\JobSource;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PlatformHealth
{
    public function __construct(private RuntimeHealth $runtime) {}

    public function snapshot(?User $viewer = null): array
    {
        ['checks' => $checks, 'tasks' => $tasks] = $this->runtime->read();
        $feeds = $reviews = [];
        if (! $viewer || $viewer->can('jobs.moderate')) {
            $feeds = $this->feeds();
            $count = JobReport::whereNull('reviewed_at')->count();
            $reviews['reports'] = [
                'label' => 'Reported jobs', 'count' => $count, 'state' => $count ? 'Review' : 'Healthy',
                'detail' => "$count open ".Str::plural('report', $count), 'action' => 'Review reported listings and resolve each flag.',
                'url' => route('admin.reports.index'),
            ];
        }

        if (! $viewer || $viewer->can('subscriptions.manage')) {
            $count = JobOrder::whereNotNull('reference')->whereNotNull('review_reason')->count();
            $reviews['payments'] = [
                'label' => 'Stripe payments', 'count' => $count, 'state' => $count ? 'Review' : 'Healthy',
                'detail' => $count === 1 ? '1 order needs review' : "$count orders need review", 'action' => 'Reconcile the payment and placement before issuing a refund.',
                'url' => route('admin.orders.index', ['review' => 1]),
            ];
            $exception = DB::table('platform_signals')->where('name', 'stripe:exception')->where('seen_at', '>=', now()->subDay())->first();
            $reviews['webhooks'] = [
                'label' => 'Stripe webhooks', 'state' => $exception ? 'Failed' : 'Healthy',
                'detail' => $exception ? 'Processing error at '.$exception->seen_at.' UTC' : 'No recorded errors in 24 hours',
                'action' => 'Inspect recent signed deliveries in Stripe and reconcile the affected orders or subscriptions.',
                'url' => route('admin.orders.index'),
            ];
        }

        $issues = [];
        foreach ([$checks, $tasks, $feeds, $reviews] as $section) {
            foreach ($section as $key => $row) {
                if (self::needsAttention($row) || (in_array($key, ['scheduler', 'worker', 'alert_worker'], true) && $row['state'] === 'Waiting')) {
                    $issues[] = $row;
                }
            }
        }

        return compact('checks', 'tasks', 'feeds', 'reviews', 'issues');
    }

    private function feeds(): array
    {
        $sources = JobSource::where('is_enabled', true)->where('slug', '!=', DemoJobs::SOURCE)
            ->with('latestImport')->orderBy('name')->get();
        $feeds = [];
        foreach ($sources as $source) {
            $configured = isset(config('job-feeds')[$source->slug]);
            $run = $source->latestImport;
            $last = $source->last_synced_at;
            $state = match (true) {
                ! $configured || ! $source->ready() => 'Unconfigured',
                $source->driver() === 'live' => 'On demand',
                $run?->status === 'failed' => 'Failed',
                $run?->status === 'running' && $run->started_at->lte(now()->subMinutes(15)) => 'Stalled',
                $last && $last->lte(now()->subHours(JobSource::MAX_AGE_HOURS)) => 'Stale',
                $run?->status === 'running' => 'Running',
                ! config("job-feeds.{$source->slug}.scheduled", true) => 'Manual',
                ! $last => 'Never synced',
                $last->lte(now()->subHours(12)) => 'Overdue',
                default => 'Healthy',
            };
            $freshness = $last ? 'Last success '.$last->format('M j, H:i').' UTC' : 'No successful sync';
            if ($last && $last->lte(now()->subHours(JobSource::MAX_AGE_HOURS))) {
                $freshness .= ' · Listings hidden';
            }
            $feeds[$source->slug] = [
                'label' => $source->name, 'state' => $state,
                'detail' => match ($state) {
                    'On demand' => 'No scheduled imports',
                    'Manual' => 'Manual sync only · '.$freshness,
                    default => $freshness,
                },
                'action' => $state === 'Unconfigured' ? 'Check the feed configuration and credentials.' : 'Check recent imports and provider limits before syncing again.',
                'url' => $configured ? route('admin.feeds.show', $source->slug) : null,
            ];
        }

        return $feeds;
    }

    private static function needsAttention(array $row): bool
    {
        return ! in_array($row['state'], ['Healthy', 'Waiting', 'On demand', 'Manual', 'Running'], true);
    }

    public function notify(): void
    {
        $snapshot = $this->snapshot();
        $day = now('UTC')->toDateString();
        // The original payment, report and import failure notices already link directly to their queues.
        foreach (['checks', 'tasks'] as $section) {
            foreach (array_filter($snapshot[$section], self::needsAttention(...)) as $key => $issue) {
                $title = ($section === 'tasks' ? 'Scheduled task · ' : '').$issue['label'].' · '.$issue['state'];
                NoticeCenter::admins(NoticeTopic::Health, $title, $issue['action'],
                    'admin.analytics.health', event: "health-$section-$key-$day");
            }
        }
        if ($snapshot['reviews']['webhooks']['state'] === 'Failed') {
            NoticeCenter::admins(NoticeTopic::Payments, 'Stripe webhook needs review',
                $snapshot['reviews']['webhooks']['action'], 'admin.orders.index', event: "stripe-exception-$day");
        }
        foreach ($snapshot['feeds'] as $slug => $feed) {
            if (self::needsAttention($feed) && $feed['state'] !== 'Failed') {
                NoticeCenter::admins(NoticeTopic::Feeds, 'Partner feed needs attention',
                    $feed['label'].' · '.$feed['state'].'. '.$feed['action'], $feed['url'] ? 'admin.feeds.show' : 'admin.feeds.index',
                    $feed['url'] ? [$slug] : [], event: "freshness-$slug-$day");
            }
        }
    }
}
