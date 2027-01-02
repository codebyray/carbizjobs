<?php

namespace App\Services;

use App\Models\Interview;
use App\Models\InterviewAnswer;
use App\Models\InterviewPractice;
use App\Models\InterviewPreparation;
use App\Models\InterviewQuestion;
use App\Models\JobApplication;
use App\Models\JobCategory;
use App\Models\JobOffer;
use App\Models\User;
use App\Support\CareerPaths;
use Carbon\CarbonImmutable;

final class InterviewReadiness
{
    public const PERIODS = [7, 30, 90];

    public function __construct(private readonly InterviewPreparationWorkspace $workspace) {}

    public function report(User $candidate, int $days): array
    {
        $now = CarbonImmutable::now(JobApplication::TIMEZONE);
        $start = $now->startOfDay()->subDays($days - 1);
        $next = $this->nextInterview($candidate);
        $practice = $this->practice($candidate, $start, $now, $days);
        $outcomes = $this->outcomes($candidate, $start, $now);
        $library = InterviewAnswer::ownedBy($candidate)->selectRaw('kind, count(*) as total')->groupBy('kind')->pluck('total', 'kind');
        $due = InterviewPreparation::pendingFor($candidate)->where('follow_up_at', '<=', $now->utc())
            ->orderBy('follow_up_at')->value('interview_id');
        $recommendations = $this->recommendations($candidate, $next, $practice, $outcomes, $library->get('star', 0), $due);

        return compact('now', 'start', 'days', 'next', 'practice', 'outcomes', 'library', 'recommendations');
    }

    private function nextInterview(User $candidate): ?array
    {
        $meeting = Interview::visibleTo($candidate)->forCandidate($candidate->id)->scheduled()
            ->orderBy('starts_at')->orderBy('id')->first([
                'id', 'application_submission_id', 'contact_request_id', 'job_listing_id',
                'starts_at', 'timezone', 'round_number', 'round_type', 'format',
            ]);
        if (! $meeting) {
            return null;
        }

        $job = $this->workspace->visibleJob($meeting);
        $role = $job ? JobCategory::whereKey($job->job_category_id)->value('slug') : null;
        $tasks = $this->workspace->checklist($meeting, $job);
        $draft = InterviewPreparation::where('user_id', $candidate->id)->where('interview_id', $meeting->id)
            ->first(['completed', 'questions', 'talking_points']);
        $remaining = array_diff_key($tasks, array_flip($draft?->completed ?? []));
        $rehearsed = InterviewPractice::where('user_id', $candidate->id)->where('interview_id', $meeting->id)
            ->whereNotNull('completed_at')->exists();

        return [
            'id' => $meeting->id, 'job' => $meeting->position(), 'company' => $meeting->companyName(),
            'round' => $meeting->roundLabel(), 'start' => $meeting->starts_at->setTimezone($meeting->timezone),
            'role' => $role, 'total' => count($tasks), 'done' => count($tasks) - count($remaining),
            'first' => reset($remaining) ?: null, 'questions' => filled($draft?->questions),
            'talking' => filled($draft?->talking_points), 'rehearsed' => $rehearsed,
        ];
    }

    private function practice(User $candidate, CarbonImmutable $start, CarbonImmutable $now, int $days): array
    {
        $sessions = InterviewPractice::where('user_id', $candidate->id);
        $draft = $sessions->clone()->whereNull('completed_at')->latest('updated_at')->latest('id')->first(['id', 'role_name']);
        $topics = array_fill_keys(array_keys(InterviewQuestion::TOPICS), [
            'ready' => 0, 'building' => 0, 'retry' => 0, 'total' => 0, 'previous' => 0, 'previousReady' => 0,
        ]);
        $history = [];
        $finished = $rated = $confident = 0;

        // Only completed sessions have a single reliable date for all submitted ratings.
        $completed = $sessions->whereBetween('completed_at', [$start->subDays($days)->utc(), $now->utc()])
            ->select(['id', 'role_name', 'topic', 'questions', 'responses', 'completed_at'])
            ->latest('completed_at')->latest('id');
        foreach ($completed->lazy(100) as $session) {
            $current = $session->completed_at->gte($start);
            $questions = $session->questions;
            $count = $ready = 0;
            foreach ($session->responses as $index => $response) {
                if (! $response['submitted']) {
                    continue;
                }
                $topic = $questions[$index]['topic'];
                $rating = $response['rating'];
                if (! $current) {
                    $topics[$topic]['previous']++;
                    $topics[$topic]['previousReady'] += (int) ($rating === 'ready');

                    continue;
                }
                $topics[$topic]['total']++;
                $topics[$topic][$rating]++;
                $count++;
                $ready += (int) ($rating === 'ready');
            }
            if ($current) {
                $finished++;
                $rated += $count;
                $confident += $ready;
                if (count($history) < 5) {
                    $history[] = [
                        'id' => $session->id, 'role' => $session->role_name,
                        'topic' => InterviewQuestion::TOPICS[$session->topic] ?? 'Mixed practice',
                        'date' => $session->completed_at->setTimezone(JobApplication::TIMEZONE),
                        'count' => $count, 'ready' => $ready,
                    ];
                }
            }
        }

        return compact('finished', 'rated', 'confident', 'topics', 'history', 'draft');
    }

    private function outcomes(User $candidate, CarbonImmutable $start, CarbonImmutable $now): array
    {
        // Follow the same job AND application or accepted contact. No employer attendance or evaluations.
        $source = static fn ($row) => implode(':', [$row->job_listing_id, $row->application_submission_id, $row->contact_request_id]);
        $bookings = Interview::visibleTo($candidate)->forCandidate($candidate->id)
            ->whereNotNull('starts_at')->whereNotIn('status', ['cancelled', 'declined'])
            ->where('active_until', '>=', $start->utc())->latest('active_until')->latest('id')
            ->get(['id', 'job_listing_id', 'application_submission_id', 'contact_request_id', 'round_number', 'active_until']);
        $past = $bookings->filter(fn ($meeting) => $meeting->active_until->lte($now))->keyBy('id');
        $rounds = [];
        $reflected = 0;
        $latest = $past->first()?->id;
        $review = null;
        if ($past->isEmpty()) {
            return compact('rounds', 'reflected', 'latest', 'review');
        }

        $notes = InterviewPreparation::where('user_id', $candidate->id)->whereIn('interview_id', $past->modelKeys())
            ->get(['interview_id', 'reflection'])->keyBy('interview_id');
        $offers = JobOffer::visibleTo($candidate)->where('candidate_id', $candidate->id)->where('revision', 1)
            ->whereBetween('created_at', [$start->utc(), $now->utc()])
            ->get(['job_listing_id', 'application_submission_id', 'contact_request_id', 'created_at'])->keyBy($source);
        foreach ($bookings->groupBy($source) as $key => $group) {
            $offer = $offers->get($key);
            $highest = 0;
            foreach ($group as $meeting) {
                $round = $meeting->round_number;
                if ($past->has($meeting->id)) {
                    $rounds[$round] ??= ['past' => 0, 'advanced' => 0, 'offers' => 0, 'reflected' => 0];
                    $rounds[$round]['past']++;
                    $rounds[$round]['advanced'] += (int) ($highest > $round);
                    // Credit an initial offer once, to the most recent round that ended before it.
                    if ($offer && $offer->created_at->gte($meeting->active_until)) {
                        $rounds[$round]['offers']++;
                        $offer = null;
                    }
                    $reflection = $notes->get($meeting->id)?->reflection ?? [];
                    if (array_filter(array_intersect_key($reflection, InterviewPreparation::REFLECTION_PROMPTS), filled(...))) {
                        $rounds[$round]['reflected']++;
                        $reflected++;
                    } elseif ($meeting->id === $latest) {
                        $review = $latest;
                    }
                }
                $highest = max($highest, $round);
            }
        }
        ksort($rounds);

        return compact('rounds', 'reflected', 'latest', 'review');
    }

    private function recommendations(User $candidate, ?array $next, array $practice, array $outcomes, int $stories, ?int $due): array
    {
        if (! $candidate->can('applications.own.update')) {
            return [];
        }

        $actions = [];
        if ($due) {
            $actions[] = ['Review your follow-up', 'Your reminder is due. Check the next steps you agreed on.', route('interviews.follow-up', $due)];
        }
        if ($next && ($next['first'] || ! $next['questions'])) {
            $actions[] = ['Prepare for '.$next['job'], $next['first'] ?? 'Write a question about the team or the expectations for this round.', route('interviews.prepare', $next['id'])];
        }
        if ($outcomes['review'] && $outcomes['review'] !== $due) {
            $actions[] = ['Reflect on your last interview', 'Capture one answer that went well and one to improve before your next conversation.', route('interviews.follow-up', $outcomes['review'])];
        }

        $topics = collect($practice['topics']);
        // Focus first on “Needs work”, then “Getting there”, then a topic with no practice.
        $focus = null;
        foreach (['retry', 'building'] as $rating) {
            if ($topics->max($rating)) {
                $focus = $topics->sortByDesc($rating)->keys()->first();
                break;
            }
        }
        $params = $next ? ['interview' => $next['id']] : [];
        if ($focus) {
            $coaching = [
                'technical' => 'Walk through a fault from the first symptom to the check that confirmed the repair.',
                'situational' => 'Explain how you would prioritize a safety issue when the shop is behind schedule.',
                'customer' => 'Practice explaining an unexpected repair, the options and the cost in plain language.',
                'conflict' => 'Describe a disagreement between departments and how you reached a workable handoff.',
            ];
            $count = $topics[$focus][$rating];
            $actions[] = ['Practice '.strtolower(InterviewQuestion::TOPICS[$focus]),
                'You rated '.$count.($count === 1 ? ' answer' : ' answers').' “'.InterviewPractice::RATINGS[$rating].'”. '.$coaching[$focus],
                route('interviews.practice.index', $params + ['topic' => $focus])];
        } elseif (! $practice['rated'] && $practice['draft']) {
            $actions[] = ['Finish your practice session', 'Complete the remaining questions to include this session in your ratings.', route('interviews.practice.show', $practice['draft'])];
        } elseif (! $practice['rated']) {
            $actions[] = ['Start a practice session', 'Rate your answers to see which topics need more practice.', route('interviews.practice.index', $params)];
        } elseif ($missing = $topics->where('total', 0)->keys()->first()) {
            $actions[] = ['Try '.strtolower(InterviewQuestion::TOPICS[$missing]), 'You haven’t rated this topic in the selected period.', route('interviews.practice.index', $params + ['topic' => $missing])];
        } else {
            $actions[] = ['Rehearse a mixed interview', 'You rated every answer confident. Try a different role or a fresh set of questions.', route('interviews.practice.index', $params)];
        }

        if (! $stories) {
            $actions[] = ['Build your first STAR answer', 'Turn a real accomplishment into a story about the situation, task, action and result.', route('interviews.answers.create')];
        } elseif ($next && ! $next['talking']) {
            $actions[] = ['Choose a story for this round', 'Add a saved example to your talking points and connect it to a job requirement.', route('interviews.prepare', $next['id']).'#prep-checklist'];
        }
        if ($focus === 'technical' && $candidate->can('jobs.view')) {
            $role = $next['role'] ?? null;
            $actions[] = ['Check role requirements', 'Compare your skills with current listings and choose one area to develop.',
                route('candidate.skills-gap', $role && isset(CareerPaths::roles(CareerPaths::guides())[$role]) ? ['role' => $role] : [])];
        } elseif ($practice['rated'] && $candidate->can('profile.own.view')) {
            $actions[] = ['Set a development goal', 'Use your self-ratings to pick a skill to practice and track your progress.', route('candidate.development.index').'#goals'];
        }

        return $actions;
    }
}
