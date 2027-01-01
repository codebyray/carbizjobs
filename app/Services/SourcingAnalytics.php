<?php

namespace App\Services;

use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\Employer;
use App\Models\Interview;
use App\Models\JobInvitation;
use App\Models\JobOffer;
use App\Models\TalentPool;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;

final readonly class SourcingAnalytics
{
    private const EMPTY_ROW = [
        'sent' => 0, 'accepted' => 0, 'declined' => 0, 'converted' => 0,
        'applications' => 0, 'interviews' => 0, 'hires' => 0,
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
        abort_unless($this->company->user_id === $this->owner->id, 403);
        $totals = self::EMPTY_ROW;
        $channels = [];
        $pools = [];
        $sources = $this->invites();
        $outcomes = $this->outcomes();
        foreach ([$sources, $outcomes] as $rows) {
            foreach ($rows as $row) {
                $channel = $row->channel;
                $channels[$channel] ??= self::EMPTY_ROW;
                $pool = $channel === 'pool' ? $row->pool : null;
                if ($pool) {
                    $pools[$pool] ??= self::EMPTY_ROW;
                }
                foreach (array_keys(self::EMPTY_ROW) as $metric) {
                    $amount = (int) ($row->$metric ?? 0);
                    $totals[$metric] += $amount;
                    $channels[$channel][$metric] += $amount;
                    if ($pool) {
                        $pools[$pool][$metric] += $amount;
                    }
                }
            }
        }
        $poolNames = TalentPool::forCompany($this->company)->whereKey(array_keys($pools))->pluck('name', 'id');
        $pools = array_intersect_key($pools, $poolNames->all());
        $engagement = $this->engagement();

        return compact('totals', 'channels', 'pools', 'poolNames', 'engagement');
    }

    private function engagement(): array
    {
        // A candidate/job pair contributes at most one to each measure across the whole window.
        $pairs = DB::table('candidate_suggestion_days')->where('owner_id', $this->owner->id)
            ->where('employer_id', $this->company->id)
            ->whereIn('job_listing_id', $this->positions())
            ->whereIn('candidate_profile_id', CandidateProfile::query()->shared()->where('discoverable', true)
                ->whereDoesntHave('contactRequests', fn ($requests) => $requests->where('sender_id', $this->owner->id)->where('status', 'blocked'))
                ->select('id'))
            ->whereBetween('shown_on', [$this->start->toDateString(), $this->end->toDateString()])
            ->groupBy('job_listing_id', 'candidate_profile_id')
            ->selectRaw('max(viewed) as viewed, max(saved) as saved, max(pooled) as pooled, max(contacted) as contacted, max(invited) as invited');
        $counts = DB::query()->fromSub($pairs, 'pairs')
            ->selectRaw('count(*) as shown, sum(viewed) as viewed, sum(saved) as saved, sum(pooled) as pooled,
                sum(contacted) as contacted, sum(invited) as invited,
                sum(case when viewed + saved + pooled + contacted + invited > 0 then 1 else 0 end) as engaged')->first();

        return array_map('intval', (array) $counts);
    }

    private function positions(): Query
    {
        return $this->company->jobListings()->when($this->listing, fn ($jobs) => $jobs->whereKey($this->listing))
            ->select('id')->toBase();
    }

    private function invitations(): Builder
    {
        return JobInvitation::sentBy($this->owner)->where('employer_id', $this->company->id)
            ->whereIn('job_listing_id', $this->positions());
    }

    // Decisions and conversions follow the invitations sent in this period.
    private function invites(): iterable
    {
        $converted = ApplicationSubmission::contactable()->where('owner_id', $this->owner->id)
            ->where('created_at', '<=', $this->end)->select(['id as application', 'job_listing_id as position_id']);

        return $this->invitations()->whereBetween('job_invitations.created_at', [$this->start, $this->end])
            ->leftJoinSub($converted, 'applied', fn ($join) => $join
                ->on('applied.application', 'job_invitations.application_submission_id')
                ->on('applied.position_id', 'job_invitations.job_listing_id'))
            ->selectRaw("coalesce(sourcing_channel, 'invitation') as channel, talent_pool_id as pool, count(*) as sent,
                count(case when status = 'accepted' then 1 end) as accepted,
                count(case when status = 'declined' then 1 end) as declined, count(applied.application) as converted")
            ->groupBy('sourcing_channel', 'talent_pool_id')->toBase()->get();
    }

    // Each outcome uses its own date and the exact submission or conversation that produced it.
    private function outcomes(): iterable
    {
        $range = [$this->start, $this->end];
        $applications = ApplicationSubmission::contactable()->where('owner_id', $this->owner->id)
            ->whereIn('job_listing_id', $this->positions())->whereBetween('created_at', $range)
            ->selectRaw("id as application, null as introduction, job_listing_id as position_id, 'application' as kind");

        $rounds = Interview::completed()->whereBetween('interviews.active_until', $range)
            ->whereIn('interviews.job_listing_id', $this->positions())
            ->where(fn ($source) => $source
                ->whereHas('submission', fn ($q) => $q->contactable()->where('owner_id', $this->owner->id)
                    ->whereColumn('application_submissions.job_listing_id', 'interviews.job_listing_id'))
                ->orWhereHas('contact', fn ($q) => $q->activeConversation()->where('sender_id', $this->owner->id)
                    ->where('employer_id', $this->company->id)))
            ->leftJoin('application_submissions as applicant', 'applicant.id', 'interviews.application_submission_id')
            ->leftJoin('contact_requests as thread', 'thread.id', 'interviews.contact_request_id')
            ->leftJoin('candidate_profiles as person', 'person.id', 'thread.candidate_profile_id')
            ->selectRaw('interviews.application_submission_id as application, interviews.contact_request_id as introduction,
                interviews.job_listing_id as position_id, row_number() over (
                partition by interviews.job_listing_id, coalesce(applicant.user_id, person.user_id)
                order by interviews.active_until, interviews.id) as round_number');
        $interviews = DB::query()->fromSub($rounds->toBase(), 'rounds')->where('round_number', 1)
            ->selectRaw("application, introduction, position_id, 'interview' as kind");

        $hires = JobOffer::visibleTo($this->owner)->where('owner_id', $this->owner->id)
            ->whereIn('job_listing_id', $this->positions())->whereBetween('hired_at', $range)->whereNull('superseded_at')
            ->selectRaw("application_submission_id as application, contact_request_id as introduction, job_listing_id as position_id, 'hire' as kind");

        $events = $applications->toBase()->unionAll($interviews)->unionAll($hires->toBase());
        $invitations = $this->invitations()->whereNotNull('application_submission_id')
            ->select(['application_submission_id', 'job_listing_id', 'sourcing_channel', 'talent_pool_id']);
        $attributed = DB::query()->fromSub($events, 'events')
            ->leftJoinSub($invitations, 'invite', fn ($join) => $join
                ->on('invite.application_submission_id', 'events.application')->on('invite.job_listing_id', 'events.position_id'))
            ->leftJoin('contact_requests as contact', fn ($join) => $join->on('contact.id', 'events.introduction')
                ->where('contact.employer_id', $this->company->id)->where('contact.sender_id', $this->owner->id))
            ->selectRaw("events.kind, invite.talent_pool_id as pool, case
                when invite.application_submission_id is not null then coalesce(invite.sourcing_channel, 'invitation')
                when events.application is not null then 'apply'
                when contact.job_listing_id is null or contact.job_listing_id = events.position_id then coalesce(contact.sourcing_channel, 'contact')
                else 'contact' end as channel");

        return DB::query()->fromSub($attributed, 'attributed')->groupBy('channel', 'pool')
            ->selectRaw("channel, pool, count(case when kind = 'application' then 1 end) as applications,
                count(case when kind = 'interview' then 1 end) as interviews, count(case when kind = 'hire' then 1 end) as hires")->get();
    }
}
