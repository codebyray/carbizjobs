@if ($activeId)
    <a class="em-btn compact primary" href="{{ route('interviews.show', $activeId) }}" data-interview-action>
        <flux:icon.calendar-days class="size-4"/> View interview
    </a>
@elseif ($editableCard && $card->user_id === auth()->id() && !in_array($card->stage, \App\Models\PipelineEntry::CLOSED, true))
    @if ($application = $interviewApplications->get($card->application_submission_id))
        @include('employer.interview-action', ['entry' => $application, 'eligible' => true, 'waiting' => $application->latestCommunication?->awaitingAnswer()])
    @elseif (!$card->application_submission_id && $connected)
        <a class="em-btn compact primary" href="{{ route('interviews.create', $card) }}" data-interview-action>
            <flux:icon.calendar-days class="size-4"/> {{ $card->last_contact_interview === 'cancelled' ? 'Reschedule interview' : 'Schedule interview' }}
        </a>
    @elseif (!$card->application_submission_id && $card->profile)
        @php
            $connections = isset($existingContacts) ? $existingContacts->get($card->profile->id, collect()) : collect();
            $pending = $connections->firstWhere('status', 'pending');
            $other = $connections->firstWhere('status', 'accepted');
        @endphp
        @if ($pending)
            <a class="em-link" href="{{ route('employer.contacts.index', ['request' => $pending->id]) }}">Contact pending · {{ $pending->company->name }}</a>
        @elseif (!empty($contactOptions) && $contactOptions['eligible']->contains($card->profile->id) && !$connections->contains('employer_id', $card->employer_id))
            <button type="button" class="em-btn compact primary" data-contact-name="{{ $card->profile->display_name }}"
                data-contact-url="{{ route('employer.contacts.store', $card->profile->handle) }}"
                data-employer="{{ $card->employer_id }}" data-job="{{ $card->job_listing_id }}" aria-haspopup="dialog">
                <flux:icon.paper-airplane class="size-4"/> Request contact
            </button>
        @endif
        <small>
            @if ($other && $other->employer_id !== $card->employer_id)
                Your conversation is with {{ $other->company->name }}.
            @endif
            {{ $card->company->name }} needs an accepted contact request to schedule an interview.
        </small>
    @endif
@endif
