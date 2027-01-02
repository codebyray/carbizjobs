<?php

namespace App\Http\Controllers;

use App\Events\PortalChanged;
use App\Models\Interview;
use App\Models\InterviewPreparation;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class InterviewFollowUpController
{
    private function record(Interview $meeting, bool $lock = false): InterviewPreparation
    {
        return InterviewPreparation::where('user_id', $meeting->candidateId())->where('interview_id', $meeting->id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first() ?? new InterviewPreparation;
    }

    public function show(Request $request, int $interview): Response
    {
        $meeting = Interview::endedFor($request->user())->findOrFail($interview);
        $draft = $this->record($meeting);

        return $this->page($meeting, $draft, ($draft->reflection ?? []) + [
            'follow_up_on' => $draft->follow_up_at?->setTimezone($meeting->timezone)->toDateString(),
            'follow_up_done' => (bool) $draft->follow_up_done_at,
        ]);
    }

    private function page(Interview $meeting, InterviewPreparation $draft, array $fields, array $errors = [], int $status = 200): Response
    {
        $role = $meeting->position();
        $company = $meeting->companyName();
        $workplace = $company === __('Confidential') ? 'your workplace' : $company;
        $signoff = "\n\nBest,\n".$meeting->candidateName();
        $templates = [
            'Brief thank-you' => "Hello,\n\nThank you for taking the time to discuss the $role position at $workplace. I appreciate learning more about the team and look forward to hearing about next steps.".$signoff,
            'Highlight a skill' => "Hello,\n\nThank you for speaking with me about the $role position at $workplace. I enjoyed discussing [specific challenge]. My experience with [skill or project] could help your team [specific benefit]. I would be glad to share more details.".$signoff,
            'After a shop visit' => "Hello,\n\nThank you for showing me around $workplace and introducing me to the team. I especially enjoyed seeing [part of the shop or process]. The visit strengthened my interest in the $role position. Please let me know if I can provide anything else.".$signoff,
        ];

        return response()->view('interviews.follow-up', compact('meeting', 'draft', 'fields', 'templates') + [
            'prompts' => InterviewPreparation::REFLECTION_PROMPTS, 'problems' => $errors, 'conflict' => $status === 409,
        ], $status)->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, int $interview): RedirectResponse|Response
    {
        $candidate = $request->user();

        return DB::transaction(function () use ($candidate, $interview, $request) {
            $meeting = Interview::endedFor($candidate)->lockForUpdate()->findOrFail($interview);
            $draft = $this->record($meeting, true);
            $previous = $draft->follow_up_at?->setTimezone($meeting->timezone)->toDateString();
            $rules = array_fill_keys(array_keys(InterviewPreparation::REFLECTION_PROMPTS), 'present|nullable|string|max:2000') + [
                'thank_you' => 'present|nullable|string|max:3000',
                'thank_you_sent' => 'sometimes|boolean',
                'follow_up_on' => 'present|nullable|date_format:Y-m-d',
                'follow_up_done' => 'sometimes|boolean',
                'revision' => 'required|integer|min:0',
            ];
            $input = $request->only(array_keys($rules));
            $validator = Validator::make($input, $rules);
            $date = $input['follow_up_on'] ?? null;
            if ($date && ($date !== $previous || ($draft->follow_up_done_at && ! $request->boolean('follow_up_done')))) {
                $validator->addRules(['follow_up_on' => 'after_or_equal:'.today($meeting->timezone)->toDateString()]);
            }
            // Render private edits in this response only. Never put them in session old input.
            if ($validator->fails()) {
                return $this->page($meeting, $draft, array_filter($input, 'is_scalar'), $validator->errors()->all(), 422);
            }
            $data = $validator->validated();
            if ((int) $data['revision'] !== ($draft->revision ?? 0)) {
                return $this->page($meeting, $draft, $data, [], 409);
            }

            $draft->user_id = $candidate->id;
            $draft->interview_id = $meeting->id;
            if (! $draft->exists) {
                $draft->completed = [];
            }
            $draft->reflection = Arr::except($data, ['revision', 'follow_up_on', 'follow_up_done']);
            $done = $request->boolean('follow_up_done');
            if ($date !== $previous || $done !== (bool) $draft->follow_up_done_at) {
                $draft->follow_up_at = $date ? CarbonImmutable::parse($date, $meeting->timezone)->setTime(9, 0)->utc() : null;
                $draft->follow_up_done_at = $done ? now() : null;
                $draft->follow_up_reminded_at = null;
                $draft->follow_up_version = ($draft->follow_up_version ?? 0) + 1;
            }
            $draft->revision = ($draft->revision ?? 0) + 1;
            $draft->saveOrFail();
            PortalChanged::notify($candidate);

            return to_route('interviews.follow-up', $meeting)->with('notice', 'Interview follow-up saved privately.');
        });
    }
}
