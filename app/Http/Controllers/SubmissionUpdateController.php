<?php

namespace App\Http\Controllers;

use App\Enums\ApplicationTemplate;
use App\Events\PortalChanged;
use App\Models\ApplicationSubmission;
use App\Models\JobOffer;
use App\Services\ApplicationNotices;
use App\Services\PipelineProgress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SubmissionUpdateController
{
    public function send(Request $request, int $id): RedirectResponse
    {
        $input = $request->validate([
            'template' => ['required', Rule::enum(ApplicationTemplate::class)->except([ApplicationTemplate::Question, ApplicationTemplate::Consideration])],
            'status' => 'required|string|max:40',
        ]);
        $template = ApplicationTemplate::from($input['template']);
        $reject = $template === ApplicationTemplate::Rejection;

        DB::transaction(function () use ($request, $id, $input, $template, $reject) {
            $entry = ApplicationSubmission::receivedBy($request->user())->contactable()->lockForUpdate()->findOrFail($id);
            if ($entry->status() !== $input['status'] || $entry->hired_at || $entry->rejected_at || ($entry->invited_at && ! $reject)) {
                throw ValidationException::withMessages(['status' => 'This application changed. Review its latest status before sending an update.']);
            }

            if (JobOffer::forApplication($entry)->undecidedOrAccepted()->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['status' => 'This application has a pending or accepted job offer.']);
            }

            $entry->reviewed_at ??= now();
            if ($reject) {
                if ($entry->latestInterview?->active_until->isFuture()) {
                    throw ValidationException::withMessages(['status' => 'Cancel the active interview before sending a final decision.']);
                }
                $entry->rejected_at = now();
            } else {
                $entry->invitation = $template;
                $entry->invited_at = now();
            }
            $entry->save();
            if (! $reject) {
                PipelineProgress::contacted($entry);
            }
            ApplicationNotices::candidate($entry, $reject ? 'rejected' : 'invited');
        }, 3);

        return to_route('employer.applicants.index', ['application' => $id])
            ->with('notice', $reject ? 'Decision sent.' : 'Interview invitation sent.');
    }

    public function reply(Request $request, int $id): RedirectResponse
    {
        $input = $request->validate(['reply' => 'required|in:interested,declined']);

        DB::transaction(function () use ($request, $id, $input) {
            $entry = $request->user()->submissions()->contactable()->lockForUpdate()->findOrFail($id);
            if (! $entry->invited_at || $entry->hired_at || $entry->replied_at || $entry->rejected_at
                || JobOffer::forApplication($entry)->undecidedOrAccepted()->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['reply' => 'This application has no pending interview invitation.']);
            }
            $entry->interview_reply = $input['reply'];
            $entry->replied_at = now();
            $entry->save();
            if ($entry->interview_reply === 'interested') {
                PipelineProgress::interested($entry);
            }
            ApplicationNotices::employer($entry, 'replied');
            PortalChanged::notify($request->user());
        }, 3);

        return to_route('candidate.submissions.show', $id)->with('notice', 'Interview response sent.');
    }
}
