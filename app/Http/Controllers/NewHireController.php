<?php

namespace App\Http\Controllers;

use App\Models\HireChecklist;
use App\Models\NewHire;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class NewHireController
{
    public function index(Request $request): Response
    {
        $viewer = $request->user();
        $filter = $request->validate(['view' => 'sometimes|in:all,action,waiting,ready,withdrawn'])['view'] ?? 'all';

        // A person can be the listing owner on one hire and the candidate on another.
        $open = 'select 1 from hire_tasks t where t.job_offer_id = new_hires.job_offer_id and t.completed_at is null';
        $questions = 'select 1 from hire_questions q where q.job_offer_id = new_hires.job_offer_id and q.answered_at is null';
        $bucket = "case when candidate_withdrew_at is not null then 4
            when (stage = 'ready' and check_in_opens_at <= ?
                and ((candidate_id = ? and candidate_confirmed_at is null) or (owner_id = ? and employer_confirmed_at is null))) then 1
            when stage = 'ready' and (check_in_opens_at > ? or (candidate_confirmed_at is not null and employer_confirmed_at is not null)) and not exists ($open) and not exists ($questions)
                and (first_day_revision = 0 or first_day_acknowledged_at is not null) then 3
            when (candidate_id = ? and (stage = 'review' or (first_day_shared_at is not null and first_day_acknowledged_at is null)))
                or (owner_id = ? and (stage in ('setup', 'changes') or exists ($questions)
                    or (first_day_revision > 0 and first_day_shared_at is null)))
                or exists ($open and t.assignee = case when owner_id = ? then 'employer' else 'candidate' end) then 1
            else 2 end";
        $now = now();
        $bindings = [$now, $viewer->id, $viewer->id, $now, $viewer->id, $viewer->id, $viewer->id];
        $query = NewHire::visibleTo($viewer)->join('job_offers', 'job_offers.id', '=', 'new_hires.job_offer_id');
        $counts = (clone $query)->selectRaw("$bucket as priority, count(*) as total", $bindings)
            ->groupBy('priority')->pluck('total', 'priority');
        $priority = ['action' => 1, 'waiting' => 2, 'ready' => 3, 'withdrawn' => 4][$filter] ?? null;
        $hires = $query->select('new_hires.*')->withQuestionCounts()->selectRaw("$bucket as priority", $bindings)
            ->when($priority, fn ($q) => $q->whereRaw("($bucket) = ?", [...$bindings, $priority]))
            ->with(['offer:id,terms,owner_id,candidate_id', 'tasks:id,job_offer_id,assignee,day_offset,completed_at'])->orderBy('priority')->latest('new_hires.updated_at')
            ->orderByDesc('job_offer_id')->paginate(12)->withQueryString();

        return response()->view('hires.index', compact('viewer', 'filter', 'counts', 'hires'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $offer): Response
    {
        $viewer = $request->user();
        $hire = NewHire::visibleTo($viewer)->withQuestionCounts()->with(['offer', 'tasks'])->findOrFail($offer);
        if ($hire->candidate_withdrew_at) {
            return response()->view('hires.withdrawn', compact('hire', 'viewer'))->header('Cache-Control', 'private, no-store');
        }

        $questions = $hire->questions()->orderByRaw('case when answered_at is null then 0 else 1 end')
            ->latest('updated_at')->latest('id')->paginate(8)->fragment('questions');
        $owner = $hire->isOwner($viewer);

        $templates = $owner && $viewer->can('applications.own.update')
            ? HireChecklist::availableFor($hire)->get() : collect();

        return response()->view('hires.show', compact('hire', 'owner', 'viewer', 'templates', 'questions'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, int $offer): RedirectResponse
    {
        return DB::transaction(function () use ($request, $offer) {
            $viewer = $request->user();
            $hire = NewHire::visibleTo($viewer)->ongoing()->with('offer')->lockForUpdate()->findOrFail($offer);
            $owner = $hire->isOwner($viewer);
            $input = $request->validate([
                'version' => 'required|integer|min:1',
                'action' => ['required', Rule::in($owner ? ['share'] : ['confirm', 'correct'])],
            ]);
            if ((int) $input['version'] !== $hire->version) {
                return to_route('hires.show', $offer)->withErrors(['version' => 'The workspace changed. Review the latest details and try again.']);
            }

            if ($owner) {
                $data = $request->validate([
                    'start' => 'required|date_format:Y-m-d',
                    'location' => 'required|string|max:250',
                    'contact' => 'required|string|max:100',
                    'email' => 'required_without:phone|nullable|email:rfc|max:254',
                    'phone' => ['required_without:email', 'nullable', 'string', 'max:35', 'regex:/^\+?[\d ().-]{7,24}(?: *(?:x|ext\.?) *\d{1,6})?$/i', 'regex:/^(?:\D*\d){7}/'],
                ], [
                    'phone.regex' => 'Enter a work phone number including the area code.',
                    'email.required_without' => 'Enter a work email or phone number.',
                ]);
                $data = array_replace(['email' => null, 'phone' => null], $data);
                if ($hire->details === $data) {
                    return to_route('hires.show', $offer)->withErrors(['details' => 'Change at least one detail before sharing again.']);
                }
                $hire->details = $data;
                $hire->stage = 'review';
                $hire->correction = null;
                $notice = 'Start details shared with the candidate.';
            } elseif ($input['action'] === 'confirm') {
                abort_unless($hire->stage === 'review', 409);
                $hire->stage = 'ready';
                $notice = 'Start details confirmed.';
            } else {
                abort_unless(in_array($hire->stage, ['review', 'ready'], true), 409);
                $data = $request->validate(['correction' => ['required', Rule::in(array_keys(NewHire::CORRECTIONS))]]);
                $hire->stage = 'changes';
                $hire->correction = $data['correction'];
                $notice = 'Correction requested from the employer.';
            }

            // A correction pauses the published schedule. Keep the owner's copy for review.
            if ($hire->first_day_revision && $input['action'] !== 'confirm') {
                $hire->first_day_shared_at = null;
                $hire->first_day_acknowledged_at = null;
            }

            $hire->version++;
            $hire->saveOrFail();
            $hire->notifyParticipant();

            return to_route('hires.show', $offer)->with('notice', $notice);
        }, 3);
    }
}
