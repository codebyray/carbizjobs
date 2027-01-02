<?php

namespace App\Http\Controllers;

use App\Models\Interview;
use App\Models\InterviewPreparation;
use App\Models\User;
use App\Services\InterviewPreparationWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class InterviewPreparationController
{
    private function scheduled(User $candidate): Builder
    {
        return Interview::visibleTo($candidate)->forCandidate($candidate->id)->scheduled();
    }

    public function show(Request $request, int $interview, InterviewPreparationWorkspace $workspace): Response
    {
        $candidate = $request->user();
        $meeting = $this->scheduled($candidate)->findOrFail($interview);
        $draft = InterviewPreparation::where('user_id', $candidate->id)->where('interview_id', $meeting->id)->first();

        return $this->page($workspace->forInterview($meeting), $draft);
    }

    private function page(array $context, ?InterviewPreparation $draft, bool $conflict = false): Response
    {
        return response()->view('interviews.prepare', $context + compact('draft', 'conflict'), $conflict ? 409 : 200)
            ->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, int $interview, InterviewPreparationWorkspace $workspace): RedirectResponse|Response
    {
        $candidate = $request->user();

        return DB::transaction(function () use ($candidate, $interview, $request, $workspace) {
            // Serialize first saves as well as edits, and check the current booking again.
            $meeting = $this->scheduled($candidate)->lockForUpdate()->findOrFail($interview);
            $context = $workspace->forInterview($meeting);
            $validator = Validator::make($request->only('revision', 'completed', 'notes', 'talking_points', 'questions'), [
                'revision' => ['required', 'integer', 'min:0'],
                'completed' => ['sometimes', 'array', 'list', 'max:'.count($context['checklist'])],
                'completed.*' => ['string', 'distinct', Rule::in(array_keys($context['checklist']))],
                'talking_points' => ['present', 'nullable', 'string', 'max:3000'],
                'questions' => ['nullable', 'string', 'max:3000'],
                'notes' => ['present', 'nullable', 'string', 'max:5000'],
            ]);
            // Do not flash private text to the session, even on validation failure.
            if ($validator->fails()) {
                return to_route('interviews.prepare', $meeting)->withErrors($validator);
            }
            $data = $validator->validated();
            $draft = InterviewPreparation::where('user_id', $candidate->id)
                ->where('interview_id', $meeting->id)->lockForUpdate()->first() ?? new InterviewPreparation;
            $revision = $draft->revision ?? 0;
            $draft->user_id = $candidate->id;
            $draft->interview_id = $meeting->id;
            $draft->completed = $data['completed'] ?? [];
            $draft->notes = $data['notes'];
            if (array_key_exists('questions', $data)) {
                $draft->questions = $data['questions'];
            }
            $draft->talking_points = $data['talking_points'];
            if ((int) $data['revision'] !== $revision) {
                return $this->page($context, $draft, true);
            }
            $draft->revision = $revision + 1;
            $draft->save();

            return to_route('interviews.prepare', $meeting)->with('notice', 'Interview preparation saved.');
        });
    }
}
