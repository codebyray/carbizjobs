<?php

namespace App\Services;

use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\Finalist;
use App\Models\Interview;
use App\Models\JobOffer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class ScreeningAnalytics
{
    private const EMPTY_ROW = [
        'starts' => 0, 'completed' => 0, 'abandoned' => 0, 'pending' => 0,
        'applications' => 0, 'interviewed' => 0, 'screened' => 0, 'screened_interviews' => 0,
        'plain' => 0, 'plain_interviews' => 0,
        'finalists' => 0, 'hired' => 0, 'requested' => 0, 'submitted' => 0,
        'review' => 0, 'hold' => 0, 'offer' => 0, 'pass' => 0, 'removed' => 0,
    ];

    public function __construct(
        private User $owner,
        private Employer $company,
        private ?int $listing,
        private CarbonImmutable $start,
        private CarbonImmutable $end,
    ) {}

    public function report(): array
    {
        $positions = [];
        foreach ([$this->sessions(), $this->applications()] as $query) {
            foreach ($query->get() as $row) {
                $id = $row->job_listing_id;
                $positions[$id] ??= self::EMPTY_ROW;
                foreach (array_intersect_key((array) $row, self::EMPTY_ROW) as $key => $value) {
                    $positions[$id][$key] = (int) $value;
                }
            }
        }

        $this->addFinalists($positions);

        $totals = self::EMPTY_ROW;
        foreach ($positions as $row) {
            foreach ($row as $key => $value) {
                $totals[$key] += $value;
            }
        }

        [, $stages] = (new RecruitingAnalytics($this->owner, $this->start, $this->end, $this->company->id, $this->listing))->pipeline();

        return compact('totals', 'positions', 'stages');
    }

    private function jobs(): Builder
    {
        return $this->company->jobListings()->when($this->listing, fn ($q) => $q->whereKey($this->listing))
            ->select('id')->toBase();
    }

    private function sessions(): Builder
    {
        // As in listing analytics, IDs preserve the order of events within one second.
        $sessions = DB::table('listing_events')->whereIn('job_listing_id', $this->jobs())
            ->whereBetween('created_at', [$this->start, $this->end])
            ->whereNotNull('visitor_id')->where('has_screening', true)
            ->whereIn('event', ['apply_start', 'apply_submit'])
            ->groupBy('job_listing_id', 'visitor_id')
            ->selectRaw("job_listing_id, min(case when event = 'apply_start' then id end) as first_open,
                max(case when event = 'apply_start' then created_at end) as last_open,
                max(case when event = 'apply_submit' then id end) as submission");

        $cutoff = $this->end->subDay();

        return DB::query()->fromSub($sessions, 'sessions')->whereNotNull('first_open')->groupBy('job_listing_id')
            ->selectRaw('job_listing_id, count(*) as starts,
                count(case when submission > first_open then 1 end) as completed,
                count(case when coalesce(submission, 0) <= first_open and last_open <= ? then 1 end) as abandoned,
                count(case when coalesce(submission, 0) <= first_open and last_open > ? then 1 end) as pending', [$cutoff, $cutoff]);
    }

    private function applications(): Builder
    {
        $round = Interview::completed()->whereColumn('interviews.application_submission_id', 'application_submissions.id')
            ->whereColumn('interviews.job_listing_id', 'application_submissions.job_listing_id')
            ->whereColumn('interviews.starts_at', '>=', 'application_submissions.created_at')
            ->where('active_until', '<=', $this->end)->selectRaw('1')->limit(1);
        $applications = ApplicationSubmission::receivedBy($this->owner)
            ->whereIn('job_listing_id', $this->jobs())->whereBetween('created_at', [$this->start, $this->end])
            ->select('job_listing_id', 'has_screening')->selectSub($round, 'met');

        return DB::query()->fromSub($applications->toBase(), 'applications')->groupBy('job_listing_id')
            ->selectRaw('job_listing_id, count(*) as applications, count(met) as interviewed,
                count(case when has_screening = 1 then 1 end) as screened,
                count(case when has_screening = 1 then met end) as screened_interviews,
                count(case when has_screening = 0 then 1 end) as plain,
                count(case when has_screening = 0 then met end) as plain_interviews');
    }

    private function addFinalists(array &$positions): void
    {
        // Join one confirmed hire per person and position, regardless of offer revisions.
        $hires = JobOffer::visibleTo($this->owner)->where('owner_id', $this->owner->id)
            ->where('employer_id', $this->company->id)->whereNull('superseded_at')->where('status', 'accepted')
            ->when($this->listing, fn ($q) => $q->where('job_listing_id', $this->listing))
            ->whereBetween('hired_at', [$this->start, $this->end])
            ->groupBy('job_listing_id', 'candidate_id')
            ->selectRaw('job_listing_id as position_id, candidate_id as person, max(hired_at) as confirmed');

        // Keep the source access check at the top level. Nesting the full policy in a
        // derived table exceeds SQLite's parser depth. Stream only the reporting fields.
        $finalists = Finalist::visibleTo($this->owner)->where('owner_id', $this->owner->id)
            ->whereIn('job_listing_id', $this->jobs())->whereBetween('created_at', [$this->start, $this->end])
            ->leftJoinSub($hires, 'hires', fn ($join) => $join->on('hires.position_id', 'finalists.job_listing_id')
                ->on('hires.person', 'finalists.candidate_id')->on('hires.confirmed', '>=', 'finalists.created_at'))
            ->select('finalists.id', 'job_listing_id', 'status', 'hires.confirmed')
            ->withCount([
                'reviews as requested' => fn ($q) => $q->whereNull('cancelled_at'),
                'reviews as submitted' => fn ($q) => $q->whereNull('cancelled_at')->where('submitted_at', '<=', $this->end),
            ]);

        foreach ($finalists->toBase()->lazyById(250, 'finalists.id', 'id') as $row) {
            $id = $row->job_listing_id;
            $positions[$id] ??= self::EMPTY_ROW;
            $positions[$id]['finalists']++;
            $positions[$id][$row->status]++;
            $positions[$id]['hired'] += (int) ($row->confirmed !== null);
            $positions[$id]['requested'] += $row->requested;
            $positions[$id]['submitted'] += $row->submitted;
        }
    }
}
