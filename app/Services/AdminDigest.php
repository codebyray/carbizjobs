<?php

namespace App\Services;

use App\Enums\EmployerStatus;
use App\Enums\ListingStatus;
use App\Enums\NoticeTopic;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\JobOrder;
use App\Models\JobReport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

final class AdminDigest
{
    public function __construct(public readonly CarbonImmutable $week) {}

    public static function latestWeek(): CarbonImmutable
    {
        return CarbonImmutable::today('UTC')->startOfWeek(CarbonImmutable::MONDAY)->subWeek();
    }

    public function dates(): string
    {
        $end = $this->week->addDays(6);

        return $this->week->format($this->week->year === $end->year ? 'M j' : 'M j, Y').' – '.$end->format('M j, Y');
    }

    // Only retain figures available to every reporting administrator in the inbox.
    public function summary(): string
    {
        $platform = (new PlatformAnalytics(7, $this->week))->period();
        $growth = $platform['growth'];
        $figures = [
            'signup' => $growth['candidates']['total'] + $growth['employers']['total'],
            'direct publication' => $growth['published']['total'],
            'outbound click' => $platform['activity']['click']['total'],
        ];

        return collect($figures)->map(fn ($count, $label) => number_format($count).' '.Str::plural($label, $count))->implode(' · ');
    }

    // Rebuild on each visit and at mail delivery so restricted sections follow current permissions.
    public function report(User $admin): array
    {
        abort_unless(NoticeTopic::AdminDigest->allowed($admin), 403);
        $platform = (new PlatformAnalytics(7, $this->week))->period();
        $search = new SearchIntelligence(7, $this->week);
        $groups = [
            'Growth' => $platform['growth'],
            'Listing activity' => $platform['activity'],
            'Search demand' => $search->period()['metrics'],
        ];
        if ($admin->can('subscriptions.manage')) {
            $sales = (new RevenueAnalytics(7, $this->week))->totals();
            foreach (['orders' => 'Paid orders', 'gross' => 'Gross revenue', 'refunds' => 'Refunds', 'net' => 'Net revenue'] as $key => $label) {
                $groups['Upgrade revenue'][$key] = [
                    'label' => $label, 'total' => $sales['current'][$key], 'previous' => $sales['previous'][$key],
                ];
            }
        }

        $sections = [];
        foreach ($groups as $heading => $metrics) {
            foreach ($metrics as $key => $metric) {
                $currency = in_array($key, ['gross', 'refunds', 'net'], true);
                $format = fn ($value) => $currency ? '$'.number_format($value / 100, 2) : number_format($value);
                $delta = $metric['total'] - $metric['previous'];
                $sections[$heading][$key] = [
                    'label' => $metric['label'], 'value' => $format($metric['total']), 'prior' => $format($metric['previous']),
                    'change' => ($delta < 0 ? '−' : ($delta > 0 ? '+' : '')).$format(abs($delta)),
                    'direction' => in_array($key, ['no_results', 'limited', 'refunds'], true) ? -$delta : $delta,
                ];
            }
        }

        $sections['Acquisition and referrals'] = (new GrowthAnalytics(7, $this->week))->digest($admin->can('subscriptions.manage'));
        $sections['Launch performance'] = (new LaunchAnalytics(7, $this->week))->digest();

        $gap = $search->gaps()->first();
        $opportunity = null;
        if ($gap) {
            $location = $gap->city ? "$gap->city, $gap->state_code" : $gap->state_code;
            $segment = implode(' · ', array_filter([$gap->category ?: $gap->department, $location]));
            $opportunity = $segment.' · '.number_format($gap->empty_count).' of '.number_format($gap->volume).' searches returned no jobs.';
        }

        $snapshot = NoticeTopic::Health->allowed($admin) ? app(PlatformHealth::class)->snapshot($admin) : null;

        return [
            'dates' => $this->dates(), 'sections' => $sections, 'opportunity' => $opportunity,
            'reviews' => $this->reviews($admin, $snapshot['reviews'] ?? []),
            'health' => $snapshot ? $this->health($snapshot['issues']) : null,
            'checked' => now('UTC')->format('M j, Y · H:i').' UTC',
        ];
    }

    private function reviews(User $admin, array $reviews): array
    {
        $queues = [];
        if (NoticeTopic::CompanyQueue->allowed($admin)) {
            $queues[] = ['Companies awaiting approval', Employer::where('status', EmployerStatus::Pending)->count(),
                route('admin.companies.index', ['status' => 'pending'])];
        }
        if (NoticeTopic::JobQueue->allowed($admin)) {
            $queues[] = ['Job submissions', JobListing::where('status', ListingStatus::Pending)->has('employer')->count(),
                route('admin.listings.index', ['status' => 'pending'])];
        }
        if (NoticeTopic::Reports->allowed($admin)) {
            $queues[] = ['Open job reports', $reviews['reports']['count'] ?? JobReport::whereNull('reviewed_at')->count(), route('admin.reports.index')];
        }
        if (NoticeTopic::Payments->allowed($admin)) {
            $queues[] = ['Payments to review', $reviews['payments']['count'] ?? JobOrder::whereNotNull('reference')->whereNotNull('review_reason')->count(),
                route('admin.orders.index', ['review' => 1])];
        }

        return $queues;
    }

    private function health(array $issues): array
    {
        // Moderation and payment reviews already appear with exact counts and links.
        $issues = collect($issues)->where('state', '!=', 'Review');

        return [
            'count' => $issues->count(),
            'items' => $issues->take(3)->map(fn ($issue) => $issue['label'].' · '.$issue['state'])->values()->all(),
        ];
    }
}
