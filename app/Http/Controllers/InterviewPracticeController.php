<?php

namespace App\Http\Controllers;

use App\Models\Interview;
use App\Models\InterviewPractice;
use App\Models\InterviewQuestion;
use App\Models\JobCategory;
use App\Services\InterviewPreparationWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class InterviewPracticeController
{
    public function __construct(private readonly InterviewPreparationWorkspace $workspace) {}

    private function sessions(Request $request): Builder
    {
        return InterviewPractice::where('user_id', $request->user()->id);
    }

    private function bookings(Request $request): Builder
    {
        return Interview::visibleTo($request->user())->forCandidate($request->user()->id)->scheduled();
    }

    private function selection(Request $request): array
    {
        $roles = InterviewQuestion::roles();
        $filters = $request->validate([
            'role' => ['nullable', 'string', Rule::in(array_keys($roles))],
            'topic' => ['nullable', 'string', Rule::in(array_keys(InterviewQuestion::TOPICS))],
            'interview' => 'nullable|integer|min:1',
        ]);
        $meeting = isset($filters['interview']) ? $this->bookings($request)->findOrFail($filters['interview']) : null;
        $role = $filters['role'] ?? null;
        if ($meeting && ! $request->has('role')) {
            $job = $this->workspace->visibleJob($meeting);
            $slug = $job ? JobCategory::whereKey($job->job_category_id)->value('slug') : null;
            $role = isset($roles[$slug]) ? $slug : null;
        }
        $topic = $filters['topic'] ?? null;
        $library = InterviewQuestion::library($role, $topic);

        return compact('roles', 'role', 'topic', 'meeting', 'library');
    }

    public function index(Request $request): Response
    {
        $sessions = $this->sessions($request)->latest('updated_at')->latest('id')->paginate(6)->withQueryString();

        return response()->view('interviews.practice.index', $this->selection($request) + compact('sessions'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): RedirectResponse
    {
        $selection = $this->selection($request);
        $request->validate(['question' => 'nullable|integer|min:1']);
        $library = $selection['library'];
        if ($request->filled('question')) {
            $library = $library->where('id', $request->integer('question'));
        }
        if ($library->isEmpty()) {
            throw ValidationException::withMessages(['question' => 'No published questions match this selection. Try another focus.']);
        }

        // Freeze the wording and coaching prompts so later library edits never change an answer's context.
        $practice = InterviewPractice::forceCreate([
            'user_id' => $request->user()->id, 'interview_id' => $selection['meeting']?->id,
            'role_name' => $selection['roles'][$selection['role']] ?? 'All automotive roles',
            'topic' => $request->filled('question') ? $library->first()->topic : $selection['topic'],
            'questions' => InterviewQuestion::draw($library, $selection['topic']), 'responses' => [],
        ]);

        return to_route('interviews.practice.show', $practice);
    }

    public function show(Request $request, int $id): Response
    {
        $practice = $this->sessions($request)->findOrFail($id);
        $meeting = $practice->interview_id ? $this->bookings($request)->find($practice->interview_id) : null;

        return response()->view('interviews.practice.show', compact('practice', 'meeting'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function answer(Request $request, int $id): RedirectResponse|Response
    {
        return DB::transaction(function () use ($request, $id) {
            $practice = $this->sessions($request)->lockForUpdate()->findOrFail($id);
            $validator = Validator::make($request->only('revision', 'answer', 'rating', 'reflection', 'action'), [
                'revision' => 'required|integer|min:1',
                'action' => 'required|in:draft,next',
                'answer' => 'present|nullable|string|max:4000',
                'reflection' => 'present|nullable|string|max:1000',
                'rating' => ['required_if:action,next', 'nullable', 'string', Rule::in(array_keys(InterviewPractice::RATINGS))],
            ], ['rating.required_if' => 'Choose a self-assessment before continuing.']);
            // Never flash private responses into session-wide old input.
            if ($validator->fails()) {
                return to_route('interviews.practice.show', $practice)->withErrors($validator);
            }
            $data = $validator->validated();
            if ($practice->completed_at || $practice->revision !== (int) $data['revision']) {
                return response()->view('interviews.practice.conflict', compact('practice', 'data'), 409)
                    ->header('Cache-Control', 'private, no-store');
            }

            $responses = $practice->responses;
            $index = $practice->answered();
            $responses[$index] = [
                'answer' => $data['answer'], 'reflection' => $data['reflection'],
                'rating' => $data['rating'] ?? null, 'submitted' => $data['action'] === 'next',
            ];
            $practice->responses = $responses;
            $practice->revision++;
            if ($practice->answered() === count($practice->questions)) {
                $practice->completed_at = now();
            }
            $practice->saveOrFail();

            return to_route('interviews.practice.show', $practice)->with('notice', $data['action'] === 'draft'
                ? 'Practice draft saved.' : ($practice->completed_at ? 'Practice complete.' : 'Self-assessment saved.'));
        });
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $request->validate(['revision' => 'required|integer|min:1']);
        $deleted = $this->sessions($request)->whereKey($id)->where('revision', $request->integer('revision'))->delete();
        if (! $deleted) {
            $this->sessions($request)->findOrFail($id);

            return to_route('interviews.practice.show', $id)->withErrors(['revision' => 'This session changed. Review it before deleting.']);
        }

        return to_route('interviews.practice.index')->with('notice', 'Practice session deleted.');
    }
}
