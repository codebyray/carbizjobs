<?php

namespace App\Services;

use App\Enums\EmployerStatus;
use App\Enums\ListingStatus;
use App\Models\Employer;
use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class PlatformAnalytics
{
    private const ACTIVITY = [
        'impression' => ['Impressions', 'presentation-chart-bar'],
        'view' => ['Job views', 'eye'],
        'save' => ['Saves', 'bookmark'],
        'click' => ['Outbound clicks', 'cursor-arrow-rays'],
    ];

    private readonly CarbonImmutable $end;

    private readonly CarbonImmutable $start;

    private readonly CarbonImmutable $prior;

    public function __construct(private readonly int $days, ?CarbonImmutable $start = null)
    {
        $this->start = $start ?? CarbonImmutable::tomorrow('UTC')->subDays($days);
        $this->end = $this->start->addDays($days);
        $this->prior = $this->start->subDays($days);
    }

    public function dates(): array
    {
        $dates = [];
        for ($day = $this->prior; $day < $this->end; $day = $day->addDay()) {
            $dates[$day->toDateString()] = $day->format('M j');
        }

        return $dates;
    }

    public function period(bool $includeAlerts = false): array
    {
        $dates = $this->dates();

        return [
            'days' => $this->days, 'start' => $this->start, 'end' => $this->end->subDay(),
            'dates' => array_values($dates),
            'activity' => $this->activity(array_keys($dates)),
            'growth' => $this->growth(array_keys($dates)),
            ...($includeAlerts ? ['alerts' => $this->alerts(array_keys($dates))] : []),
        ];
    }

    public function report(): array
    {
        return $this->period(includeAlerts: true) + [
            'inventory' => [
                'companies' => Employer::where('status', EmployerStatus::Active)
                    ->whereHas('user', fn ($q) => $q->where('email', 'not like', '%@carbizjobs.invalid'))->count(),
                'direct' => JobListing::discoverable()->count(),
                'imported' => ExternalJob::visible()->withoutSamples()->count(),
            ],
        ];
    }

    // Read both periods at once. Do not send visitor IDs, account data or job content to the browser.
    private function activity(array $dates): array
    {
        $direct = $this->events('listing_events', 'job_listing_id', JobListing::withTrashed()->withoutSamples()->select('id')->toBase());
        $imported = $this->events('external_job_events', 'external_job_id', ExternalJob::withoutSamples()->select('id')->toBase());
        $metrics = [];
        foreach (self::ACTIVITY as $event => [$label, $icon]) {
            $points = array_map(fn ($date) => [$direct[$event][$date] ?? 0, $imported[$event][$date] ?? 0], $dates);
            $metrics[$event] = $this->activityMetric($label, $icon, $points);
        }

        return $metrics;
    }

    private function events(string $table, string $key, Builder $jobs): array
    {
        $counts = DB::table($table)->whereIn($key, $jobs)
            ->where('created_at', '>=', $this->prior)->where('created_at', '<', $this->end)
            ->selectRaw('date(created_at) as day, event, count(*) as total')
            ->groupByRaw('date(created_at), event')->get();
        $rows = [];
        foreach ($counts as $row) {
            $rows[$row->event][$row->day] = (int) $row->total;
        }

        return $rows;
    }

    private function growth(array $dates): array
    {
        $signups = fn ($role) => User::role($role)->where('email', 'not like', '%@carbizjobs.invalid')
            ->whereDoesntHave('roles', fn ($q) => $q->where('name', 'admin'))->toBase();

        $sources = [
            'candidates' => ['Candidate signups', 'users', $this->daily($signups('candidate'))],
            'employers' => ['Employer signups', 'building-office', $this->daily($signups('employer'))],
            'published' => ['Direct publications', 'briefcase', $this->publications()],
            'imports' => ['New imports', 'arrow-path', $this->daily(ExternalJob::withoutSamples()->toBase())],
        ];

        return $this->compare($dates, $sources);
    }

    private function alerts(array $dates): array
    {
        $clicks = $this->daily(DB::table('job_alert_deliveries'), 'clicked_at');
        foreach ($this->daily(DB::table('external_job_alert_deliveries'), 'clicked_at') as $date => $count) {
            $clicks[$date] = ($clicks[$date] ?? 0) + $count;
        }

        return $this->compare($dates, [
            'mail' => ['Emails sent', 'envelope', $this->daily(DB::table('job_alert_sends')->where('channel', 'mail'))],
            'inbox' => ['Inbox notices', 'bell', $this->daily(DB::table('job_alert_sends')->where('channel', 'inbox'))],
            'clicks' => ['Email job clicks', 'cursor-arrow-rays', $clicks],
            'applications' => ['Quick Apply submissions', 'clipboard-document-check', $this->daily(DB::table('job_alert_deliveries'), 'applied_at')],
        ]);
    }

    public function compare(array $dates, array $sources): array
    {
        $metrics = [];
        foreach ($sources as $key => [$label, $icon, $values]) {
            $points = [];
            foreach (array_slice($dates, $this->days) as $index => $date) {
                $points[] = [$values[$date] ?? 0, $values[$dates[$index]] ?? 0];
            }
            $metrics[$key] = [
                'label' => $label, 'icon' => $icon, 'points' => $points,
                'total' => array_sum(array_column($points, 0)), 'previous' => array_sum(array_column($points, 1)),
            ];
        }

        return $metrics;
    }

    private function publications(): array
    {
        // Count approved renewals as well as the first publication. Older listings may have no review record.
        $jobs = JobListing::withTrashed()->withoutSamples();
        $reviews = DB::table('moderation_reviews')->where('status', ListingStatus::Published->value)
            ->whereNotNull('job_listing_id');
        $counts = $this->daily((clone $reviews)->whereIn('job_listing_id', (clone $jobs)->select('id')->toBase()));
        $older = $jobs->whereNotIn('id', $reviews->select('job_listing_id'))->toBase();
        foreach ($this->daily($older, 'published_at') as $date => $count) {
            $counts[$date] = ($counts[$date] ?? 0) + $count;
        }

        return $counts;
    }

    private function daily(Builder $query, string $column = 'created_at'): array
    {
        return $query->where($column, '>=', $this->prior)->where($column, '<', $this->end)
            ->selectRaw("date($column) as day, count(*) as total")->groupByRaw("date($column)")->pluck('total', 'day')->all();
    }

    private function activityMetric(string $label, string $icon, array $points): array
    {
        $previous = array_sum(array_map('array_sum', array_slice($points, 0, $this->days)));
        $points = array_slice($points, $this->days);
        $direct = array_sum(array_column($points, 0));
        $imported = array_sum(array_column($points, 1));

        return compact('label', 'icon', 'previous', 'points', 'direct', 'imported') + ['total' => $direct + $imported];
    }
}
