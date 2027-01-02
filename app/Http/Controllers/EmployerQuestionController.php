<?php

namespace App\Http\Controllers;

use App\Actions\SendPrivateMessage;
use App\Events\PortalChanged;
use App\Models\CandidateInterest;
use App\Models\EmployerQuestion;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class EmployerQuestionController
{
    private function destination(User $candidate, string $slug, ?int $listing, bool $lock = false): array
    {
        abort_unless($candidate->can(['candidate-portal', 'profile.own.view', 'profile.own.update']), 403);
        $company = EmployerQuestion::accepting($candidate)->where('profile_slug', $slug)
            ->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $job = $listing === null ? null : $company?->publicOpenings()->forHiring()
            ->when($lock, fn ($q) => $q->lockForUpdate())->find($listing);
        if (! $company || ($listing !== null && ! $job)) {
            // Avoid revealing a block, account restriction or confidential listing.
            abort(response()->view('messages.question-unavailable', [], 404));
        }
        $recipient = hash('sha256', serialize([$candidate->id, $candidate->name, $company->id, $company->user_id, $company->name, $job?->id, $job?->title]));

        return compact('company', 'job', 'recipient');
    }

    public function create(Request $request, string $slug, ?int $listing = null): View
    {
        return view('messages.ask', $this->destination($request->user(), $slug, $listing));
    }

    public function store(Request $request, string $slug, ?int $listing = null): RedirectResponse
    {
        $data = $request->validate([
            'recipient' => 'required|string|size:64',
            'topic' => ['required', 'string', Rule::in(array_keys(EmployerQuestion::TOPICS))],
            'question_body' => SendPrivateMessage::BODY,
            'client_id' => 'required|uuid',
            'share_name' => 'sometimes|boolean',
        ], ['question_body.regex' => 'Enter a question before sending.']);

        $thread = DB::transaction(function () use ($request, $slug, $listing, $data) {
            $candidate = User::lockForUpdate()->findOrFail($request->user()->id);
            $target = $this->destination($candidate, $slug, $listing, true);
            $company = $target['company'];
            if (! hash_equals($target['recipient'], $data['recipient'])) {
                throw ValidationException::withMessages(['recipient' => 'These details changed. Review the recipient and try again.']);
            }

            $previous = EmployerQuestion::where('candidate_id', $candidate->id)
                ->whereHas('messages', fn ($q) => $q->where('sender_id', $candidate->id)->where('client_id', $data['client_id']))->first();
            if ($previous) {
                $original = $previous->messages()->oldest('id')->firstOrFail();
                if ($previous->closed_at || $previous->owner_id !== $company->user_id || $previous->employer_id !== $company->id
                    || $previous->job_listing_id !== $listing || $previous->topic !== $data['topic']
                    || $previous->shared_name !== ($request->boolean('share_name') ? $candidate->name : null)
                    || $original->client_id !== $data['client_id'] || $original->body !== $data['question_body']) {
                    throw ValidationException::withMessages(['question_body' => 'This form was already used. Start a new question to send different details.']);
                }

                return $previous;
            }

            $thread = new EmployerQuestion;
            $thread->candidate_id = $candidate->id;
            $thread->owner_id = $company->user_id;
            $thread->employer_id = $company->id;
            $thread->job_listing_id = $listing;
            $thread->topic = $data['topic'];
            $thread->shared_name = $request->boolean('share_name') ? $candidate->name : null;
            $thread->saveOrFail();
            SendPrivateMessage::handle($thread, $candidate, ['body' => $data['question_body'], 'client_id' => $data['client_id']]);

            return $thread;
        });

        return to_route('messages.questions.show', $thread)->with('notice', 'Question sent. You can track replies in Messages.');
    }

    public function block(Request $request, int $question): RedirectResponse
    {
        $viewer = $request->user();
        DB::transaction(function () use ($viewer, $question) {
            $pair = EmployerQuestion::conversationsFor($viewer)->findOrFail($question);
            User::lockForUpdate()->findOrFail($pair->candidate_id);
            $thread = EmployerQuestion::conversationsFor($viewer)->lockForUpdate()->findOrFail($question);
            abort_unless($thread->isEmployer($viewer) || $viewer->can('profile.own.update'), 403);
            CandidateInterest::closeBetween($thread->candidate_id, $thread->owner_id);
            $thread->blocked_by = $viewer->id;
            $thread->saveOrFail();
            EmployerQuestion::where('candidate_id', $thread->candidate_id)->where('owner_id', $thread->owner_id)
                ->whereNull('closed_at')->update(['closed_at' => now()]);
            PortalChanged::notify($viewer, $thread->otherParticipant($viewer));
        });

        return to_route('messages.questions.blocks')->with('notice', 'Questions blocked across this employer’s companies.');
    }

    public function blocks(Request $request): View
    {
        return view('messages.blocks', [
            'blocks' => EmployerQuestion::where('blocked_by', $request->user()->id)->with('company')->latest('updated_at')->paginate(15),
        ]);
    }

    public function unblock(Request $request, int $question): RedirectResponse
    {
        $thread = EmployerQuestion::where('blocked_by', $request->user()->id)->findOrFail($question);
        abort_unless($thread->isEmployer($request->user()) || $request->user()->can('profile.own.update'), 403);
        $thread->blocked_by = null;
        $thread->saveOrFail();

        return to_route('messages.questions.blocks')->with('notice', 'New questions allowed. Previous conversations stay closed.');
    }
}
