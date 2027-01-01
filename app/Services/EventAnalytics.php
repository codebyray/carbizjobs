<?php

namespace App\Services;

use App\Models\Employer;
use App\Models\EventRegistration;
use App\Models\JobOffer;
use App\Models\PipelineEntry;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class EventAnalytics
{
    private const COUNTS = [
        'confirmed', 'waiting', 'cancelled', 'slots', 'booked', 'registeredHere', 'absent', 'unmarked', 'admitted',
        'walkIns', 'attended', 'interviews', 'scheduledCompleted', 'declined', 'missed', 'queued', 'followed', 'pending', 'overdue',
        'invited', 'inviteSignups', 'inviteAttendance', 'links', 'offers', 'accepted', 'hires', 'starts', 'withdrawals',
    ];

    public function __construct(private User $owner, private Employer $company) {}

    public function report(array $ids): array
    {
        $empty = array_fill_keys(self::COUNTS, 0);
        $totals = $empty;
        $rows = array_fill_keys($ids, $empty);
        $channels = $jobs = [];
        if (! $ids) {
            return compact('totals', 'rows', 'channels', 'jobs');
        }

        $slots = DB::table('event_slots')->whereIntegerInRaw('hiring_event_id', $ids)
            ->groupBy('hiring_event_id')->selectRaw('hiring_event_id, count(*) as total')->pluck('total', 'hiring_event_id');
        foreach ($slots as $eventId => $total) {
            $rows[$eventId]['slots'] = (int) $total;
        }

        $this->registrations($ids, $rows, $channels);
        $this->attendance($ids, $rows);
        $this->recruiting($ids, $rows, $jobs);
        foreach ($rows as $row) {
            foreach ($row as $metric => $value) {
                $totals[$metric] += $value;
            }
        }

        return compact('totals', 'rows', 'channels', 'jobs');
    }

    private function registrations(array $ids, array &$rows, array &$channels): void
    {
        $channel = ['visits' => 0, 'confirmed' => 0, 'attended' => 0];
        $traffic = DB::table('event_share_totals')->whereIntegerInRaw('hiring_event_id', $ids)
            ->groupBy('channel')->selectRaw('channel, sum(visits) as total')->get();
        foreach ($traffic as $item) {
            $channels[$item->channel] = ['visits' => (int) $item->total] + $channel;
        }
        $sent = DB::table('event_invitations')->whereIntegerInRaw('hiring_event_id', $ids)->where('sender_id', $this->owner->id)
            ->groupBy('hiring_event_id')->selectRaw('hiring_event_id, count(*) as total')->get();
        foreach ($sent as $item) {
            $rows[$item->hiring_event_id]['invited'] = (int) $item->total;
        }
        // A row without a desk decision is still outstanding, even after the event ends.
        $groups = EventRegistration::eligibleForHost($this->owner->id)->whereIntegerInRaw('event_registrations.hiring_event_id', $ids)
            ->leftJoin('event_visits as v', 'v.event_registration_id', '=', 'event_registrations.id')
            ->leftJoin('event_invitations as i', fn ($j) => $j->on('i.hiring_event_id', 'event_registrations.hiring_event_id')
                ->on('i.user_id', 'event_registrations.user_id')->where('i.sender_id', $this->owner->id)
                ->on('i.created_at', '<=', 'event_registrations.created_at'))
            ->groupBy('event_registrations.hiring_event_id', 'event_registrations.source')
            ->selectRaw("event_registrations.hiring_event_id as event_id, event_registrations.source,
                count(case when status = 'confirmed' then 1 end) as confirmed,
                count(case when status = 'waiting' then 1 end) as waiting,
                count(case when status = 'cancelled' then 1 end) as cancelled,
                count(case when status = 'confirmed' then slot_id end) as booked,
                count(case when status = 'confirmed' then v.checked_in_at end) as registeredHere,
                count(case when status = 'confirmed' and v.id is not null and v.checked_in_at is null then 1 end) as absent,
                count(case when status = 'confirmed' and v.id is null then 1 end) as unmarked,
                count(case when v.from_waitlist = 1 then 1 end) as admitted,
                count(case when status = 'confirmed' then i.id end) as inviteSignups,
                count(case when i.id is not null then v.checked_in_at end) as inviteAttendance")->toBase()->get();
        foreach ($groups as $group) {
            $source = $group->source ?? 'direct';
            if ($group->confirmed) {
                $channels[$source] ??= $channel;
                $channels[$source]['confirmed'] += (int) $group->confirmed;
                $channels[$source]['attended'] += (int) $group->registeredHere;
            }
            foreach (array_intersect_key((array) $group, $rows[$group->event_id]) as $name => $count) {
                $rows[$group->event_id][$name] += (int) $count;
            }
        }
    }

    private function attendance(array $ids, array &$rows): void
    {
        $groups = DB::table('event_visits as v')->whereIntegerInRaw('v.hiring_event_id', $ids)->whereNotNull('v.checked_in_at')
            ->leftJoin('event_registrations as r', 'r.id', '=', 'v.event_registration_id')
            ->where(fn ($q) => $q->whereNotNull('v.walk_in_key')->orWhereIn('r.id', EventRegistration::eligibleForHost($this->owner->id)
                ->where('status', 'confirmed')->whereIntegerInRaw('hiring_event_id', $ids)->select('id')))
            ->groupBy('v.hiring_event_id')
            ->selectRaw("v.hiring_event_id, count(*) as attended, count(v.walk_in_key) as walkIns,
                count(case when v.interview = 'completed' then 1 end) as interviews,
                count(case when v.interview = 'completed' then r.slot_id end) as scheduledCompleted,
                count(case when v.interview = 'declined' then 1 end) as declined,
                count(case when v.interview = 'missed' then 1 end) as missed,
                count(case when v.interview in ('queued','interviewing') or (v.interview is null and r.slot_id is not null) then 1 end) as queued,
                count(v.completed_at) as followed,
                count(case when v.completed_at is null then v.follow_up_on end) as pending,
                count(case when v.completed_at is null and v.follow_up_on < ? then 1 end) as overdue",
                [now(PipelineEntry::TIMEZONE)->toDateString()])->get();
        foreach ($groups as $group) {
            foreach (array_intersect_key((array) $group, $rows[$group->hiring_event_id]) as $name => $count) {
                $rows[$group->hiring_event_id][$name] = (int) $count;
            }
        }
    }

    private function linkedVisits(): Builder
    {
        $cards = PipelineEntry::accessibleTo($this->owner)->where('employer_id', $this->company->id)->select(['id', 'job_listing_id']);

        return DB::table('event_visits as v')->whereNotNull('v.checked_in_at')
            ->joinSub($cards, 'card', 'card.id', '=', 'v.pipeline_entry_id')
            ->join('hiring_events as host', 'host.id', '=', 'v.hiring_event_id')
            ->where('host.owner_id', $this->owner->id)->where('host.employer_id', $this->company->id)
            ->whereNotNull('host.published_at')->whereNull('host.cancelled_at')
            ->joinSub(EventRegistration::eligibleForHost($this->owner->id)->where('status', 'confirmed')->select('id', 'user_id', 'hiring_event_id'),
                'r', fn ($j) => $j->on('r.id', 'v.event_registration_id')->on('r.hiring_event_id', 'host.id'));
    }

    private function recruiting(array $ids, array &$rows, array &$jobs): void
    {
        // Attribute once across the company's entire history before narrowing the report.
        // Revisions do not move the first offer date or credit a later event.
        $current = JobOffer::visibleTo($this->owner)->where('owner_id', $this->owner->id)
            ->where('employer_id', $this->company->id)->whereNull('superseded_at')
            ->select('id', 'owner_id', 'candidate_id', 'job_listing_id', 'status', 'hired_at', 'pipeline_entry_id');
        $letters = DB::query()->fromSub($current, 'job_offers')
            ->join('job_offers as original', fn ($j) => $j->on('original.owner_id', 'job_offers.owner_id')
                ->on('original.job_listing_id', 'job_offers.job_listing_id')->on('original.candidate_id', 'job_offers.candidate_id')
                ->where('original.revision', 1))
            ->leftJoin('new_hires as placement', 'placement.job_offer_id', '=', 'job_offers.id')
            ->selectRaw('job_offers.id, job_offers.job_listing_id, job_offers.candidate_id, original.created_at as sent_at,
                job_offers.status, job_offers.hired_at, job_offers.pipeline_entry_id,
                placement.candidate_confirmed_at, placement.employer_confirmed_at, placement.candidate_withdrew_at');
        $credit = $this->linkedVisits()->joinSub($letters, 'letter', fn ($j) => $j->on('letter.job_listing_id', 'card.job_listing_id')
            ->on('letter.candidate_id', 'r.user_id')->on('v.checked_in_at', '<=', 'letter.sent_at'))
            ->selectRaw('v.id as visit_id, letter.*, row_number() over (partition by letter.id order by v.checked_in_at desc, v.id desc) as priority');
        $groups = $this->linkedVisits()->whereIntegerInRaw('v.hiring_event_id', $ids)
            ->join('job_listings as job', 'job.id', '=', 'card.job_listing_id')
            ->leftJoinSub($credit, 'outcome', fn ($j) => $j->on('outcome.visit_id', 'v.id')->where('outcome.priority', 1))
            ->groupBy('v.hiring_event_id', 'job.id', 'job.title')
            ->selectRaw("v.hiring_event_id, job.id as job_id, job.title, count(*) as links, count(outcome.id) as offers,
                count(case when outcome.status = 'accepted' then 1 end) as accepted,
                count(case when outcome.status = 'accepted' and outcome.pipeline_entry_id = v.pipeline_entry_id then outcome.hired_at end) as hires,
                count(case when outcome.status = 'accepted' and outcome.pipeline_entry_id = v.pipeline_entry_id and outcome.hired_at is not null
                    and outcome.candidate_confirmed_at is not null and outcome.employer_confirmed_at is not null and outcome.candidate_withdrew_at is null then 1 end) as starts,
                count(case when outcome.pipeline_entry_id = v.pipeline_entry_id then outcome.candidate_withdrew_at end) as withdrawals")
            ->orderBy('job.title')->get();

        foreach ($groups as $group) {
            $jobs[$group->job_id] ??= ['title' => $group->title, 'links' => 0, 'offers' => 0, 'accepted' => 0, 'hires' => 0, 'starts' => 0, 'withdrawals' => 0];
            foreach (['links', 'offers', 'accepted', 'hires', 'starts', 'withdrawals'] as $metric) {
                $rows[$group->hiring_event_id][$metric] += (int) $group->{$metric};
                $jobs[$group->job_id][$metric] += (int) $group->{$metric};
            }
        }
    }
}
