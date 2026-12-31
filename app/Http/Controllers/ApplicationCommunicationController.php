<?php

namespace App\Http\Controllers;

use App\Enums\ApplicationTemplate;
use App\Events\PortalChanged;
use App\Models\ApplicationResponseTemplate;
use App\Models\JobOffer;
use App\Services\ApplicationMessenger;
use App\Services\ApplicationNotices;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ApplicationCommunicationController
{
    private function messageRules(): array
    {
        return [
            'kind' => ['required', Rule::enum(ApplicationTemplate::class)],
            'communication_body' => ['required', 'string', 'min:10', 'max:2000', function ($attribute, $value, $fail) {
                if (is_string($value) && strpbrk(str_replace(['{name}', '{job}', '{company}'], '', $value), '{}') !== false) {
                    $fail('Use only {name}, {job} or {company} as placeholders.');
                }
            }],
        ];
    }

    public function compose(Request $request, ApplicationMessenger $messenger): View
    {
        $data = $request->validate([
            'interview' => 'sometimes|boolean',
            'applications' => 'required|array|list|min:1|max:12',
            'applications.*' => 'required|integer|min:1|distinct',
        ]);
        $owner = $request->user();
        $entries = $messenger->recipients($owner, $data['applications']);
        $choices = $messenger->choices($entries);
        $interview = $request->boolean('interview');
        if ($interview) {
            $choices = array_values(array_filter($choices, fn ($type) => in_array($type, [
                ApplicationTemplate::Phone, ApplicationTemplate::Video, ApplicationTemplate::InPerson,
            ], true)));
            if (! $choices || $entries->count() !== 1) {
                throw ValidationException::withMessages(['applications' => 'An interview invitation is no longer available. Refresh Applicants to check the current status.'])
                    ->redirectTo(route('employer.applicants.index'));
            }
        }
        $templates = ApplicationResponseTemplate::where('user_id', $owner->id)->whereIn('kind', $choices)->orderBy('name')->get();
        $review = [];
        if ($request->isMethod('post')) {
            try {
                $rules = $this->messageRules();
                if ($interview) {
                    $rules['kind'][] = Rule::in($choices);
                }
                $draft = $request->validate($rules + [
                    'next_steps' => ['prohibited_if:kind,rejection', 'nullable', 'string', 'max:500', 'not_regex:/[{}]/'],
                    'expected_response_on' => ['prohibited_if:kind,rejection', 'nullable', 'date_format:Y-m-d',
                        'after_or_equal:'.now('America/New_York')->toDateString()],
                ], ['next_steps.not_regex' => 'Enter next steps without placeholders. Each recipient sees the same instructions.']);
            } catch (ValidationException $error) {
                throw $error->redirectTo(route('employer.applicants.compose', ['applications' => $entries->modelKeys(), 'interview' => $interview ? 1 : null]));
            }
            $review = $messenger->preview($owner, $entries, ApplicationTemplate::from($draft['kind']), $draft['communication_body'],
                $draft['next_steps'] ?? null, $draft['expected_response_on'] ?? null);
        }

        return view('employer.communications.compose', compact('entries', 'choices', 'templates', 'interview') + $review + ['draft' => $draft ?? null]);
    }

    public function send(Request $request, ApplicationMessenger $messenger): RedirectResponse
    {
        $data = $request->validate(['communication_preview' => 'required|string', 'confirmed' => 'accepted']);
        $ids = $messenger->send($request->user(), $data['communication_preview']);

        return to_route('employer.applicants.index', count($ids) === 1 ? ['application' => $ids[0]] : [])
            ->with('notice', count($ids) === 1 ? 'Application update sent.' : count($ids).' private updates sent.');
    }

    public function answer(Request $request, int $id, int $message): RedirectResponse
    {
        $data = $request->validate(['candidate_answer' => 'required|string|max:2000']);

        DB::transaction(function () use ($request, $id, $message, $data) {
            $entry = $request->user()->submissions()->contactable()->lockForUpdate()->findOrFail($id);
            $latest = $entry->latestCommunication;
            if ($entry->hired_at || $entry->rejected_at || $entry->invited_at || $latest?->id !== $message
                || ! $latest->awaitingAnswer() || JobOffer::forApplication($entry)->undecidedOrAccepted()->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['candidate_answer' => 'This request is no longer waiting for a reply.']);
            }
            $latest->answer = $data['candidate_answer'];
            $latest->answered_at = now();
            $latest->saveOrFail();
            ApplicationNotices::communication($entry, $latest, true);
            PortalChanged::notify($request->user());
        }, 3);

        return to_route('candidate.submissions.show', $id)->with('notice', 'Your reply was sent to the listing owner.');
    }

    public function templates(Request $request): View
    {
        $templates = ApplicationResponseTemplate::where('user_id', $request->user()->id)->orderBy('name')->get();

        return view('employer.communications.templates', compact('templates'));
    }

    public function save(Request $request, ?int $template = null): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:80'] + $this->messageRules());
        $owner = $request->user()->id;
        $record = $template === null ? new ApplicationResponseTemplate
            : ApplicationResponseTemplate::where('user_id', $owner)->findOrFail($template);
        $record->user_id = $owner;
        $record->name = $data['name'];
        $record->kind = $data['kind'];
        $record->body = $data['communication_body'];
        $record->saveOrFail();

        return to_route('employer.applicants.templates')->with('notice', 'Response template saved.');
    }

    public function delete(Request $request, int $template): RedirectResponse
    {
        ApplicationResponseTemplate::where('user_id', $request->user()->id)->findOrFail($template)->delete();

        return to_route('employer.applicants.templates')->with('notice', 'Response template deleted.');
    }
}
