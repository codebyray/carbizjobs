<?php

namespace App\Services;

use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\TradeSchool;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class WorkforceAnalytics
{
    public const PATHS = [
        'apprentice' => 'Apprenticeships', 'trainee' => 'Trainee roles', 'internship' => 'Internships',
        'beginner' => 'No experience required', 'paid' => 'Paid training', 'mentor' => 'Mentorship',
        'reimbursement' => 'Certification reimbursement',
    ];

    private const EMPTY_ROW = ['views' => 0, 'saves' => 0, 'clicks' => 0, 'applications' => 0, 'hires' => 0, 'starts' => 0];

    private function __construct(
        private CarbonImmutable $start,
        private CarbonImmutable $end,
        private ?Employer $company = null,
        private ?int $listing = null,
    ) {}

    public static function platform(CarbonImmutable $start, CarbonImmutable $end): array
    {
        return (new self($start, $end))->report();
    }

    public static function employer(User $owner, Employer $company, ?int $listing, CarbonImmutable $start, CarbonImmutable $end): array
    {
        abort_unless($company->user_id === $owner->id, 403);

        return (new self($start, $end, $company, $listing))->report();
    }

    private function report(): array
    {
        $days = (int) $this->start->diffInDays($this->end->startOfDay()) + 1;
        $prior = $this->start->subDays($days);
        $totals = $previous = self::EMPTY_ROW;
        $paths = array_fill_keys(array_keys(self::PATHS), self::EMPTY_ROW);
        $sources = array_fill_keys(['school', 'training'], self::EMPTY_ROW);
        $schools = [];

        foreach ($this->activity($prior) as $query) {
            foreach ($this->summarize($query) as $row) {
                $matches = array_filter(array_intersect_key((array) $row, self::PATHS));
                $metric = $row->metric;
                if ($row->prior_period) {
                    if ($matches) {
                        $previous[$metric] += $row->amount;
                    }

                    continue;
                }
                // A paid apprenticeship can appear in several rows but only once in the headline.
                if ($matches) {
                    $totals[$metric] += $row->amount;
                    foreach ($matches as $key => $flag) {
                        $paths[$key][$metric] += $row->amount;
                    }
                }
                // A school may also feature a job that has no training designation.
                if (isset($sources[$row->channel])) {
                    $sources[$row->channel][$metric] += $row->amount;
                    if (! $this->company && $row->channel === 'school' && $row->trade_school_id) {
                        $schools[$row->trade_school_id] ??= self::EMPTY_ROW;
                        $schools[$row->trade_school_id][$metric] += $row->amount;
                    }
                }
            }
        }

        $names = [];
        if ($schools) {
            $names = TradeSchool::verified()->whereKey(array_keys($schools))->pluck('name', 'id')->all();
            $schools = collect(array_intersect_key($schools, $names))
                ->sortBy([['applications', 'desc'], ['views', 'desc']])->take(10)->all();
            $names = array_intersect_key($names, $schools);
        }

        $progress = $this->company ? null : [
            'current' => $this->progress($this->start, $this->end),
            'previous' => $this->progress($prior, $this->start->subSecond()),
        ];

        return compact('totals', 'previous', 'paths', 'sources', 'schools', 'names', 'progress');
    }

    // Each measure has its own clock. A placement can follow an application from a much older period.
    private function activity(CarbonImmutable $prior): iterable
    {
        $range = [$prior, $this->end];
        yield DB::table('listing_events')->whereIn('event', ['view', 'save', 'click'])->whereBetween('created_at', $range)
            ->selectRaw("job_listing_id, created_at as occurred, source, trade_school_id, case event when 'view' then 'views' when 'click' then 'clicks' else 'saves' end as metric");

        yield ApplicationSubmission::contactable()
            ->leftJoin('application_origins as origin', 'origin.application_submission_id', 'application_submissions.id')
            ->whereBetween('application_submissions.created_at', $range)
            ->selectRaw("job_listing_id, application_submissions.created_at as occurred, origin.source, origin.trade_school_id, 'applications' as metric")
            ->toBase();

        $hires = JobOffer::eligibleForHiring()->whereNull('superseded_at')->where('status', 'accepted')
            ->whereNotNull('job_offers.hired_at')->where('job_offers.hired_at', '<=', $this->end)
            ->leftJoin('application_origins as origin', 'origin.application_submission_id', 'job_offers.application_submission_id')
            ->select('job_offers.job_listing_id', 'origin.source', 'origin.trade_school_id');

        yield (clone $hires)->where('job_offers.hired_at', '>=', $prior)
            ->selectRaw("job_offers.hired_at as occurred, 'hires' as metric")->toBase();

        yield $hires->join('new_hires as onboarding', 'onboarding.job_offer_id', 'job_offers.id')
            ->whereBetween('onboarding.check_in_opens_at', $range)->whereNull('onboarding.candidate_withdrew_at')
            ->where('onboarding.candidate_confirmed_at', '<=', $this->end)->where('onboarding.employer_confirmed_at', '<=', $this->end)
            ->selectRaw("onboarding.check_in_opens_at as occurred, 'starts' as metric")->toBase();
    }

    private function summarize(Builder $activity): iterable
    {
        $rows = JobListing::forHiring()
            ->when($this->company, fn ($jobs) => $jobs->where('job_listings.employer_id', $this->company->id))
            ->when($this->listing, fn ($jobs) => $jobs->whereKey($this->listing))
            ->join('employment_types as types', 'types.id', 'job_listings.employment_type_id')
            ->joinSub($activity, 'activity', 'activity.job_listing_id', 'job_listings.id')
            ->selectRaw("metric, case when occurred < ? then 1 else 0 end as prior_period,
                case when source in ('school','training') then source end as channel, trade_school_id,
                case when program_type = 'apprenticeship' then 1 else 0 end as apprentice,
                case when program_type = 'trainee' then 1 else 0 end as trainee,
                case when types.slug = 'internship' then 1 else 0 end as internship,
                case when experience_years = 0 then 1 else 0 end as beginner,
                paid_training as paid, mentorship as mentor, certification_reimbursement as reimbursement", [$this->start]);

        $keys = ['metric', 'prior_period', 'channel', 'trade_school_id', ...array_keys(self::PATHS)];

        return DB::query()->fromSub($rows, 'workforce')->select($keys)->selectRaw('count(*) as amount')
            ->groupBy(...$keys)->get();
    }

    // Platform totals only. No joins to profiles, schools or hiring records and no encrypted fields.
    private function progress(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $dates = [$from->toDateString(), $to->toDateString()];
        $training = DB::table('training_records')->whereBetween('completed_on', $dates)
            ->selectRaw('count(*) as completions, count(distinct user_id) as learners, sum(hours) as hours')->first();

        return [
            'learners' => (int) $training->learners,
            'courses' => (int) $training->completions,
            'hours' => (float) $training->hours,
            'created' => DB::table('career_goals')->whereBetween('created_at', [$from, $to])->count(),
            'completed' => DB::table('career_goals')->whereBetween('completed_on', $dates)->count(),
            'credentials' => DB::table('candidate_certifications')->whereBetween('issued_on', $dates)->count(),
            'approved' => DB::table('certification_reviews')->where('status', 'approved')->whereBetween('reviewed_at', [$from, $to])->count(),
        ];
    }
}
