<?php

namespace App\Services;

use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\EmployerFaq;
use App\Models\EmployerQuestion;
use App\Models\EventRegistration;
use App\Models\HiringEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class EngagementAnalytics
{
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
        $series = [];
        for ($day = $this->start; $day <= $this->end; $day = $day->addDay()) {
            $series[$day->toDateString()] = ['label' => $day->format('M j'), 'questions' => 0, 'introductions' => 0];
        }

        $questions = $this->questions($series);
        $interest = $this->interest($series);
        $visits = ! $this->listing && $this->owner->can(HiringEvent::PERMISSIONS) ? $this->visits() : null;
        $series = array_values($series);

        return compact('questions', 'interest', 'visits', 'series');
    }

    private function questions(array &$series): array
    {
        $topics = array_fill_keys(array_keys(EmployerQuestion::TOPICS), [
            'questions' => 0, 'answered' => 0, 'seconds' => 0, 'faqs' => 0, 'votes' => 0, 'helpful' => 0,
        ]);
        $threads = EmployerQuestion::conversationsFor($this->owner)->where('owner_id', $this->owner->id)
            ->where('employer_id', $this->company->id)->whereBetween('created_at', [$this->start, $this->end])
            ->when($this->listing, fn ($q) => $q->where('job_listing_id', $this->listing))
            ->select(['topic', 'created_at', 'first_answered_at', 'answered_at'])->cursor();

        $times = [];
        $followUps = 0;
        foreach ($threads as $thread) {
            $series[$thread->created_at->toDateString()]['questions']++;
            $topics[$thread->topic]['questions']++;
            $reply = $thread->first_answered_at;
            if ($reply && $reply->betweenIncluded($thread->created_at, $this->end)) {
                $seconds = $reply->timestamp - $thread->created_at->timestamp;
                $times[] = $seconds;
                $topics[$thread->topic]['answered']++;
                $topics[$thread->topic]['seconds'] += $seconds;
                if (! $thread->answered_at) {
                    $followUps++;
                }
            }
        }

        if (! $this->listing) {
            $feedback = EmployerFaq::forCompany($this->company)->whereNotNull('published_at')
                ->leftJoin('employer_faq_votes as v', fn ($join) => $join->on('v.employer_faq_id', 'employer_faqs.id')
                    ->whereBetween('v.updated_at', [$this->start, $this->end]))
                ->groupBy('topic')->selectRaw('topic, count(distinct employer_faqs.id) as faqs, count(v.helpful) as votes, sum(v.helpful) as helpful')
                ->toBase()->get();
            foreach ($feedback as $row) {
                foreach (['faqs', 'votes', 'helpful'] as $key) {
                    $topics[$row->topic][$key] = (int) $row->$key;
                }
            }
        }

        $total = array_sum(array_column($topics, 'questions'));
        $answered = count($times);
        $median = $answered ? (int) round(collect($times)->median()) : null;
        $topics = collect($topics)->filter(fn ($row) => $row['questions'] || $row['faqs'])->sortByDesc('questions')->all();

        return compact('total', 'answered', 'median', 'followUps', 'topics');
    }

    private function interest(array &$series): array
    {
        // Only explicit submission links qualify. A company introduction alone cannot
        // be matched to an unrelated application at the same employer.
        $applications = ApplicationSubmission::contactable()->where('owner_id', $this->owner->id)
            ->whereHas('listing', fn ($job) => $job->where('employer_id', $this->company->id))
            ->whereBetween('created_at', [$this->start, $this->end])
            ->select(['id', 'user_id', 'job_listing_id', 'created_at'])->withHiringOutcomes($this->company, $this->end);

        $groups = DB::table('candidate_interests as i')
            ->where('i.owner_id', $this->owner->id)->where('i.employer_id', $this->company->id)
            ->whereNull('i.withdrawn_at')->whereNull('i.closed_at')
            ->whereBetween('i.created_at', [$this->start, $this->end])
            ->when($this->listing, fn ($q) => $q->where('i.job_listing_id', $this->listing))
            ->leftJoinSub($applications, 'a', fn ($join) => $join->on('a.id', 'i.application_submission_id')
                ->on('a.user_id', 'i.user_id')->on('a.created_at', '>=', 'i.created_at')
                ->on('a.job_listing_id', '=', DB::raw('coalesce(i.invited_job_id, i.job_listing_id)')))
            ->selectRaw("date(i.created_at) as sent_on, case when i.job_listing_id is null then 'company' else 'listing' end as source,
                count(*) as introductions, count(i.reviewed_at) as reviewed, count(i.community_at) as members,
                count(i.invited_at) as invitations, count(a.id) as applications,
                count(case when i.invited_at <= a.created_at then a.id end) as invited_applications,
                count(a.completed_round) as interviews, count(a.placement) as hires")
            ->groupBy('sent_on', 'source')->get();

        $empty = array_fill_keys(['introductions', 'reviewed', 'members', 'invitations', 'applications', 'invited_applications', 'interviews', 'hires'], 0);
        $totals = $empty;
        $sources = $this->listing ? ['listing' => $empty] : ['company' => $empty, 'listing' => $empty];
        foreach ($groups as $row) {
            $series[$row->sent_on]['introductions'] += (int) $row->introductions;
            foreach (array_keys($empty) as $key) {
                $sources[$row->source][$key] += (int) $row->$key;
                $totals[$key] += (int) $row->$key;
            }
        }

        return compact('totals', 'sources');
    }

    private function visits(): array
    {
        $sessions = HiringEvent::ownedBy($this->owner)->where('employer_id', $this->company->id)
            ->whereIn('visit_type', array_keys(HiringEvent::VISIT_TYPES))->whereNotNull('published_at')
            ->whereNull('cancelled_at')->whereBetween('starts_at', [$this->start, $this->end])
            ->where('ends_at', '<=', $this->end)->select('id', 'visit_type');
        $guests = EventRegistration::eligibleForHost($this->owner->id)->where('status', 'confirmed')
            ->select('id', 'hiring_event_id');

        $groups = DB::query()->fromSub($sessions, 's')
            ->leftJoinSub($guests, 'r', 'r.hiring_event_id', '=', 's.id')
            ->leftJoin('event_visits as v', fn ($join) => $join->on('v.event_registration_id', 'r.id')->on('v.hiring_event_id', 's.id'))
            ->selectRaw('s.visit_type, count(distinct s.id) as sessions, count(r.id) as confirmed,
                count(v.checked_in_at) as attended, count(v.id) - count(v.checked_in_at) as absent,
                count(r.id) - count(v.id) as unmarked')
            ->groupBy('s.visit_type')->get();

        $types = [];
        foreach ($groups as $row) {
            $type = $row->visit_type;
            unset($row->visit_type);
            $types[$type] = array_map('intval', (array) $row);
        }

        return $types;
    }
}
