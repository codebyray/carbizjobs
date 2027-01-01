<?php

namespace App\Services;

use App\Enums\HiringStage;
use App\Models\Interview;
use App\Models\JobOffer;
use App\Models\PipelineEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class RecruitingAnalytics
{
    private const EMPTY_TOTALS = [
        'entries' => 0, 'hired' => 0, 'rejected' => 0, 'hiringSeconds' => 0, 'timedHires' => 0,
        'invited' => 0, 'accepted' => 0, 'declined' => 0, 'pending' => 0, 'expired' => 0, 'withdrawn' => 0,
    ];

    public function __construct(
        private User $owner,
        private CarbonImmutable $start,
        private CarbonImmutable $end,
        private ?int $company,
        private ?int $listing,
    ) {}

    public function report(): array
    {
        [$positions, $stages] = $this->pipeline();

        // Invitations have their own sent date and can outlive removal of a pipeline card.
        $invites = $this->period(Interview::query())
            ->where(fn ($source) => $source
                ->whereHas('contact', fn ($q) => $q->activeConversation()->whereColumn('contact_requests.employer_id', 'jobs.employer_id')
                    ->whereHas('company', fn ($company) => $company->hiringFor($this->owner))
                    ->whereHas('profile', fn ($p) => $p->where('user_id', '!=', $this->owner->id)))
                ->orWhereHas('submission', fn ($entry) => $entry->interviewEligible()
                    ->whereColumn('application_submissions.job_listing_id', 'interviews.job_listing_id')
                    ->whereHas('listing.employer', fn ($company) => $company->hiringFor($this->owner))))
            ->when($this->company, fn ($q, $id) => $q->where('jobs.employer_id', $id))
            ->join('job_listings as jobs', 'jobs.id', '=', 'interviews.job_listing_id')
            ->whereNull('jobs.deleted_at')
            ->select(['interviews.job_listing_id', 'jobs.employer_id'])
            ->selectRaw("case when interviews.starts_at is not null then 'accepted'
                when interviews.status = 'declined' then 'declined'
                when interviews.status = 'cancelled' then 'withdrawn'
                when interviews.active_until <= ? then 'expired' else 'pending' end as outcome, count(*) as amount", [$this->end])
            ->groupBy('interviews.job_listing_id', 'jobs.employer_id', 'outcome')->toBase()->get();

        foreach ($invites as $row) {
            $id = $row->job_listing_id;
            $positions[$id] ??= self::EMPTY_TOTALS + ['company' => $row->employer_id];
            $positions[$id]['invited'] += $row->amount;
            $positions[$id][$row->outcome] += $row->amount;
        }

        $totals = self::EMPTY_TOTALS;
        $companies = [];
        foreach ($positions as $position) {
            $id = $position['company'];
            $companies[$id] ??= self::EMPTY_TOTALS;
            foreach (array_keys(self::EMPTY_TOTALS) as $key) {
                $companies[$id][$key] += $position[$key];
                $totals[$key] += $position[$key];
            }
        }

        $hiring = $this->hiring();

        return compact('totals', 'stages', 'hiring') + ['breakdown' => ['listing' => $positions, 'company' => $companies]];
    }

    // Private offer reporting is limited to positions owned by the viewer, even in a shared team.
    private function hiring(): array
    {
        $range = [$this->start, $this->end];
        $offers = JobOffer::visibleTo($this->owner)->where('owner_id', $this->owner->id)
            ->when($this->company, fn ($q, $id) => $q->where('employer_id', $id))
            ->when($this->listing, fn ($q, $id) => $q->where('job_listing_id', $id));

        // Keep the first send date across revisions, with the decision from the current letter.
        $first = (clone $offers)->where('revision', 1)
            ->select(['candidate_id as person', 'job_listing_id as position_id', 'created_at as sent_at']);
        $current = (clone $offers)->whereNull('superseded_at')
            ->joinSub($first->toBase(), 'original', fn ($join) => $join->on('candidate_id', 'original.person')
                ->on('job_listing_id', 'original.position_id'))->whereBetween('original.sent_at', $range)
            ->leftJoin('new_hires as placement', 'placement.job_offer_id', '=', 'job_offers.id')
            ->selectRaw("count(*) as sent, count(case when status = 'accepted' then 1 end) as accepted,
                count(case when placement.candidate_confirmed_at is not null and placement.employer_confirmed_at is not null
                    and placement.candidate_withdrew_at is null then 1 end) as starts,
                count(placement.candidate_withdrew_at) as withdrawals")
            ->toBase()->first();

        // Starts in the reporting window can come from offers first sent in an earlier period.
        $placements = (clone $offers)->whereNull('superseded_at')->where('status', 'accepted')->whereNotNull('hired_at')
            ->join('new_hires as placement', 'placement.job_offer_id', '=', 'job_offers.id');
        $starts = (clone $placements)->whereBetween('placement.check_in_opens_at', $range)
            ->whereNull('placement.candidate_withdrew_at')->whereNotNull('placement.candidate_confirmed_at')
            ->whereNotNull('placement.employer_confirmed_at')
            ->selectRaw('count(*) as total, count(placement.days_to_start) as measured, avg(placement.days_to_start) as days')
            ->toBase()->first();
        $withdrawals = $placements->whereBetween('placement.candidate_withdrew_at', $range)->count();

        $hires = $seconds = 0;
        (clone $offers)->whereBetween('hired_at', $range)->select('id', 'hired_at', 'hiring_started_at')
            ->eachById(function ($offer) use (&$hires, &$seconds) {
                $hires++;
                $seconds += max(0, $offer->hired_at->timestamp - $offer->hiring_started_at->timestamp);
            });

        // Keep completed rounds for applicants who were subsequently marked not selected.
        $completed = Interview::completed()->whereBetween('interviews.active_until', $range)
            ->whereHas('listing.employer', fn ($company) => $company->hiringFor($this->owner)->where('user_id', $this->owner->id)
                ->when($this->company, fn ($q, $id) => $q->whereKey($id)))
            ->when($this->listing, fn ($q, $id) => $q->where('interviews.job_listing_id', $id))
            ->where(fn ($source) => $source
                ->whereHas('submission', fn ($q) => $q->contactable()->where('owner_id', $this->owner->id)
                    ->whereColumn('application_submissions.job_listing_id', 'interviews.job_listing_id'))
                ->orWhereHas('contact', fn ($q) => $q->activeConversation()->where('sender_id', $this->owner->id)))
            ->leftJoin('application_submissions as applications', 'applications.id', 'interviews.application_submission_id')
            ->leftJoin('contact_requests as contacts', 'contacts.id', 'interviews.contact_request_id')
            ->leftJoin('candidate_profiles as profiles', 'profiles.id', 'contacts.candidate_profile_id')
            ->selectRaw('interviews.job_listing_id as job, coalesce(applications.user_id, profiles.user_id) as candidate, min(interviews.active_until) as finished_at')
            ->groupBy('interviews.job_listing_id')->groupByRaw('coalesce(applications.user_id, profiles.user_id)');

        $interviews = DB::query()->fromSub($completed->toBase(), 'rounds')
            ->leftJoinSub($first->toBase(), 'letters', fn ($join) => $join->on('rounds.job', 'letters.position_id')
                ->on('rounds.candidate', 'letters.person')->on('letters.sent_at', '>=', 'rounds.finished_at')
                ->where('letters.sent_at', '<=', $this->end))
            ->selectRaw('count(*) as interviewed, count(letters.sent_at) as offered')->first();

        return [
            'sent' => (int) $current->sent, 'accepted' => (int) $current->accepted,
            'interviewed' => (int) $interviews->interviewed, 'offered' => (int) $interviews->offered,
            'hires' => $hires, 'seconds' => $seconds,
            'starts' => (int) $starts->total, 'withdrawals' => $withdrawals,
            'measuredStarts' => (int) $starts->measured,
            'averageStartDays' => $starts->days === null ? null : round((float) $starts->days, 1),
            'offerStarts' => (int) $current->starts, 'offerWithdrawals' => (int) $current->withdrawals,
            'pendingStarts' => (int) $current->accepted - $current->starts - $current->withdrawals,
        ];
    }

    public function pipeline(): array
    {
        $stages = [];
        foreach (HiringStage::cases() as $stage) {
            $stages[$stage->value] = [
                'label' => $stage->label(), 'reached' => 0, 'advanced' => 0, 'current' => 0,
                'visits' => 0, 'seconds' => 0, 'waitingSeconds' => 0,
            ];
        }

        $positions = [];
        $this->period(PipelineEntry::forTeam($this->owner))
            ->when($this->company, fn ($q, $id) => $q->where('employer_id', $id))
            ->select(['id', 'job_listing_id', 'employer_id', 'stage', 'created_at'])
            ->with(['activities' => fn ($q) => $q->whereNotNull('stage')->where('created_at', '<=', $this->end)
                ->orderBy('created_at')->orderBy('id')->select(['id', 'pipeline_entry_id', 'stage', 'previous_stage', 'created_at'])])
            ->eachById(function (PipelineEntry $entry) use (&$positions, &$stages) {
                $id = $entry->job_listing_id;
                $positions[$id] ??= self::EMPTY_TOTALS + ['company' => $entry->employer_id];
                $this->track($entry, $positions[$id], $stages);
            }, 250);

        return [$positions, $stages];
    }

    private function period(Builder $query): Builder
    {
        return $query->whereBetween($query->qualifyColumn('created_at'), [$this->start, $this->end])
            ->when($this->listing, fn ($q, $id) => $q->where($q->qualifyColumn('job_listing_id'), $id));
    }

    private function track(PipelineEntry $entry, array &$position, array &$stages): void
    {
        $position['entries']++;
        $first = $entry->activities->first();
        $stage = $first?->previous_stage ?? $first?->stage ?? $entry->stage;
        $since = $entry->created_at->timestamp;
        $seen = [$stage->value => true];
        $advanced = [];
        $rank = array_flip(array_keys($stages));

        foreach ($entry->activities as $event) {
            $next = $event->stage;
            if ($stage === $next) {
                continue;
            }
            $at = max($since, $event->created_at->timestamp);
            $key = $stage->value;
            if (! in_array($stage, PipelineEntry::CLOSED, true)) {
                $stages[$key]['seconds'] += $at - $since;
                $stages[$key]['visits']++;
                if ($next !== HiringStage::Rejected && $rank[$next->value] > $rank[$key]) {
                    $advanced[$key] = true;
                }
            }
            $seen[$next->value] = true;
            $stage = $next;
            $since = $at;
        }

        // Count each entry once per stage, including moves backwards and later re-entry.
        foreach (array_keys($seen) as $key) {
            $stages[$key]['reached']++;
        }
        foreach (array_keys($advanced) as $key) {
            $stages[$key]['advanced']++;
        }
        $stages[$entry->stage->value]['current']++;
        if ($entry->stage === HiringStage::Hired) {
            $position['hired']++;
            // A card created as hired has no observed hiring interval.
            if ($stage === HiringStage::Hired && count($seen) > 1) {
                $position['timedHires']++;
                $position['hiringSeconds'] += $since - $entry->created_at->timestamp;
            }
        } elseif ($entry->stage === HiringStage::Rejected) {
            $position['rejected']++;
        } else {
            $stages[$entry->stage->value]['waitingSeconds'] += max(0, $this->end->timestamp - $since);
        }
    }

    public static function rate(int $part, int $total): string
    {
        return $total ? rtrim(rtrim(number_format(100 * $part / $total, 1), '0'), '.').'%' : '—';
    }

    public static function average(int $seconds, int $count): string
    {
        if (! $count) {
            return '—';
        }
        $average = $seconds / $count;
        if ($average < 60) {
            return '<1 min';
        }
        if ($average < 3600) {
            return round($average / 60).' min';
        }
        $days = $average >= 86400;
        $value = round($average / ($days ? 86400 : 3600), 1);

        return $value.($days ? ($value == 1 ? ' day' : ' days') : ' hr');
    }
}
