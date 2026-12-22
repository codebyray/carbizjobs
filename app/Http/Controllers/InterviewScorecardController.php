<?php

namespace App\Http\Controllers;

use App\Enums\NoticeTopic;
use App\Models\Interview;
use App\Models\InterviewScorecard;
use App\Models\PipelineEntry;
use App\Models\User;
use App\Services\NoticeCenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class InterviewScorecardController
{
    public function index(Request $request): View
    {
        $viewer = $request->user();
        $filter = $request->validate(['view' => 'sometimes|in:pending,submitted,all'])['view'] ?? 'all';
        $mine = fn ($cards) => $cards->where('reviewer_id', $viewer->id);
        $submitted = fn ($cards) => $mine($cards)->whereNotNull('submitted_at');
        $interviews = Interview::reviewableBy($viewer)
            ->when($filter === 'pending', fn ($q) => $q->whereDoesntHave('scorecards', $submitted))
            ->when($filter === 'submitted', fn ($q) => $q->whereHas('scorecards', $submitted))
            ->with(['listing:id,title,employer_id', 'listing.employer:id,user_id',
                'scorecards' => fn ($cards) => $mine($cards)->select('interview_id', 'submitted_at')])
            ->latest('starts_at')->latest('id')->paginate(12)->withQueryString();

        $interviews->getCollection()->filter(fn ($meeting) => $meeting->listing->employer->user_id === $viewer->id)
            ->load(['submission', 'contact.profile:id,display_name'])
            ->loadCount(['scorecards as submitted_count' => fn ($cards) => $cards->whereNotNull('submitted_at')]);

        return view('interviews.scorecards', compact('interviews', 'viewer', 'filter'));
    }

    public function show(Request $request, int $interview): View
    {
        $viewer = $request->user();
        $meeting = Interview::reviewableBy($viewer)->with(['listing:id,title,employer_id', 'listing.employer:id,user_id'])->findOrFail($interview);
        $owner = $meeting->listing->employer->user_id === $viewer->id;
        $mine = $meeting->scorecards()->where('reviewer_id', $viewer->id)->first();
        $rounds = $owner ? $meeting->rounds()->completed()->ownedBy($viewer)
            ->with(['scorecards' => fn ($cards) => $cards->whereNotNull('submitted_at')
                ->with('reviewer:id,name')->orderBy('submitted_at')])
            ->orderByDesc('id')->get()->sortByDesc(fn ($round) => $round->is($meeting)) : collect();

        $canOffer = $owner && $viewer->can('applications.own.update')
            && ($meeting->application_submission_id || ($meeting->pipeline_entry_id && PipelineEntry::accessibleTo($viewer)
                ->whereKey($meeting->pipeline_entry_id)->whereNotIn('stage', PipelineEntry::CLOSED)->exists()));

        return view('interviews.scorecard', compact('meeting', 'mine', 'owner', 'rounds', 'canOffer'));
    }

    public function save(Request $request, int $interview): RedirectResponse
    {
        $viewer = $request->user();
        $submit = $request->input('action') === 'submit';
        $criteria = array_keys(InterviewScorecard::CRITERIA);
        $rules = [
            'action' => 'required|in:draft,submit',
            'revision' => 'required|integer|min:0',
            'ratings' => ['required_if:action,submit', 'array:'.implode(',', $criteria)],
            'recommendation' => ['required_if:action,submit', 'nullable', 'string', Rule::in(array_keys(InterviewScorecard::RECOMMENDATIONS))],
        ];
        foreach ($criteria as $key) {
            $rules["ratings.$key"] = ['required_if:action,submit', 'integer', Rule::in(array_keys(InterviewScorecard::RATINGS))];
        }
        foreach (InterviewScorecard::NOTES as $key => $label) {
            $rules[$key] = ['nullable', 'string', 'max:2000'];
        }
        $data = $request->validate($rules, [
            'ratings.*.required_if' => 'Rate each skill or choose N/A for skills you didn’t assess.',
            'ratings.required_if' => 'Choose a rating for each skill.',
            'recommendation.required_if' => 'Choose your recommendation before submitting.',
        ]);
        $ratings = array_map('intval', $data['ratings'] ?? []);
        if ($submit && ! array_filter($ratings)) {
            throw ValidationException::withMessages(['ratings' => 'Assess at least one skill before submitting.']);
        }
        if ($submit && ! collect($data)->only(array_keys(InterviewScorecard::NOTES))->contains(fn ($note) => filled($note))) {
            throw ValidationException::withMessages(['notes' => 'Add at least one example to explain your assessment.']);
        }

        DB::transaction(function () use ($viewer, $interview, $submit, $data, $ratings) {
            // Serialize with attendance corrections, team removal and concurrent submissions.
            $meeting = Interview::reviewableBy($viewer)->lockForUpdate()->findOrFail($interview);
            $card = $meeting->scorecards()->where('reviewer_id', $viewer->id)->lockForUpdate()->first()
                ?? new InterviewScorecard;
            if ($card->submitted_at || ($card->revision ?? 0) !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'This scorecard changed. Refresh to see the latest version.']);
            }

            $card->reviewer_id = $viewer->id;
            $card->revision = (int) $data['revision'] + 1;
            $card->feedback = [
                'ratings' => $ratings, 'recommendation' => $data['recommendation'] ?? null,
                'strengths' => $data['strengths'] ?? null, 'concerns' => $data['concerns'] ?? null,
                'notes' => $data['notes'] ?? null,
            ];
            $card->submitted_at = $submit ? now() : null;
            $card->interview_id = $meeting->id;
            $card->saveOrFail();

            if ($submit && $meeting->ownerId() !== $viewer->id) {
                NoticeCenter::send(User::findOrFail($meeting->ownerId()), NoticeTopic::Interviews, 'Interview feedback submitted',
                    'Open the scorecard to review the interviewer’s feedback.', 'interviews.scorecards.show',
                    ['interview' => $meeting->id], 'scorecard-submitted-'.$card->id, ['submitted' => $card->id]);
            }
        }, 3);

        return to_route('interviews.scorecards.show', $interview)
            ->with('notice', $submit ? 'Interview feedback submitted.' : 'Private draft saved.');
    }
}
