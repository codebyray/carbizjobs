<?php

namespace App\Services;

use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class EmployerDiscoveryAnalytics
{
    private const EMPTY_ROW = [
        'shown' => 0, 'engaged' => 0, 'profile' => 0, 'filtered' => 0, 'workplace' => 0,
        'impressions' => 0, 'views' => 0, 'clicks' => 0, 'starts' => 0, 'applications' => 0,
    ];

    public function __construct(
        private CarbonImmutable $start,
        private CarbonImmutable $end,
        private ?Employer $company = null,
        private ?int $listing = null,
    ) {}

    public static function employer(User $owner, Employer $company, ?int $listing, CarbonImmutable $start, CarbonImmutable $end): array
    {
        abort_unless($company->user_id === $owner->id, 403);

        return (new self($start, $end, $company, $listing))->report();
    }

    public function report(): array
    {
        $sources = array_fill_keys(array_keys(EmployerDiscoveryTraffic::SOURCES), self::EMPTY_ROW);
        $totals = $previous = self::EMPTY_ROW;
        $series = $features = [];
        $first = $this->start->toDateString();
        $prior = $this->start->subDays((int) $this->start->diffInDays($this->end->startOfDay()) + 1);
        for ($date = $this->start; $date <= $this->end; $date = $date->addDay()) {
            $series[$date->toDateString()] = ['label' => $date->format('M j')] + self::EMPTY_ROW;
        }

        foreach ($this->activity($prior) as $rows) {
            foreach ($rows as $row) {
                $metric = $row->metric;
                $amount = (int) $row->amount;
                if (str_starts_with($metric, 'feature_')) {
                    $key = substr($metric, 8);
                    if ($row->day >= $first) {
                        $features[$key] = ($features[$key] ?? 0) + $amount;
                    }

                    continue;
                }
                if ($row->day < $first) {
                    $previous[$metric] += $amount;

                    continue;
                }
                $sources[$row->source][$metric] += $amount;
                $totals[$metric] += $amount;
                $series[$row->day][$metric] += $amount;
            }
        }
        arsort($features);
        $series = array_values($series);

        return compact('sources', 'totals', 'previous', 'series', 'features');
    }

    private function activity(CarbonImmutable $prior): iterable
    {
        $channels = array_keys(EmployerDiscoveryTraffic::SOURCES);
        // A comparison or profile visit belongs to the company, never to every position it has open.
        if (! $this->listing) {
            yield DB::table('employer_discovery_days')->whereBetween('active_on', [$prior->toDateString(), $this->end->toDateString()])
                ->when($this->company, fn ($q) => $q->where('employer_id', $this->company->id)->where('owner_id', $this->company->user_id))
                ->whereIn('source', $channels)->groupBy('active_on', 'source', 'metric')
                ->selectRaw('active_on as day, source, metric, sum(total) as amount')->get();
        }

        $jobs = JobListing::where('is_confidential', false)
            ->when($this->company, fn ($q) => $q->where('employer_id', $this->company->id))
            ->when($this->listing, fn ($q) => $q->whereKey($this->listing))->select('id');

        yield DB::table('listing_events')->whereIn('job_listing_id', $jobs)
            ->whereIn('source', $channels)->whereBetween('created_at', [$prior, $this->end])
            ->whereIn('event', ['impression', 'view', 'click', 'apply_start'])
            ->selectRaw("date(created_at) as day, source, count(*) as amount,
                case event when 'impression' then 'impressions' when 'view' then 'views' when 'click' then 'clicks' else 'starts' end as metric")
            ->groupByRaw('date(created_at), source, event')->get();

        // Use the submission's recorded source even if another opening was viewed later.
        yield ApplicationSubmission::contactable()
            ->join('application_origins as origin', 'origin.application_submission_id', 'application_submissions.id')
            ->whereIn('job_listing_id', $jobs)->whereIn('origin.source', $channels)
            ->whereBetween('application_submissions.created_at', [$prior, $this->end])
            ->selectRaw("date(application_submissions.created_at) as day, origin.source, 'applications' as metric, count(*) as amount")
            ->groupByRaw('date(application_submissions.created_at), origin.source')->toBase()->get();
    }
}
