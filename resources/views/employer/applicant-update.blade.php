<div class="applicant-actions">
    @php
        $jobOffer = $offers->get($entry->job_listing_id.'-'.$entry->user_id);
        $hasOffer = in_array($jobOffer?->state(), ['pending', 'accepted', 'hired'], true);
    @endphp
    <strong>Candidate updates</strong>
    @if ($entry->owner_id === auth()->id() && $entry->communications->isNotEmpty())
        @include('employer.communications.history', ['history' => $entry->communications])
    @endif
    @if ($entry->invited_at && ! $entry->hired_at)
        <p>{{ $entry->invitation->label() }} invitation sent {{ $entry->invited_at->format('M j, Y') }}.
            @if ($entry->replied_at)
                {{ $entry->interview_reply === 'interested' ? 'Interested' : 'Declined' }} on {{ $entry->replied_at->format('M j, Y') }}.
            @elseif (! $entry->rejected_at && ! $hasOffer)
                Awaiting reply.
            @endif
        </p>
    @endif
    @if ($entry->hired_at)
        <p>Hired · {{ $entry->hired_at->format('M j, Y') }}</p>
        @if ($jobOffer)
            <a class="em-btn compact" href="{{ route('offers.show', $jobOffer) }}"><flux:icon.document-check class="size-4"/> View hire</a>
        @endif
    @elseif ($entry->rejected_at)
        <p>Not selected · Decision sent {{ $entry->rejected_at->format('M j, Y') }}</p>
    @elseif ($entry->owner_id !== auth()->id())
        <p>Only the listing owner can send invitations and decisions.</p>
    @elseif ($contactable->contains($entry->id) && auth()->user()->can('applications.own.update'))
        @if ($jobOffer)
            <a class="em-btn compact primary" href="{{ route('offers.show', $jobOffer) }}">
                <flux:icon.document-text class="size-4"/> {{ $jobOffer->state() === 'accepted' ? 'Complete hiring' : 'Job offer · '.ucfirst($jobOffer->state()) }}
            </a>
        @else
            <a class="em-btn compact primary" href="{{ route('offers.create', ['application', $entry]) }}">
                <flux:icon.document-text class="size-4"/> Prepare job offer
            </a>
        @endif
        @if ($entry->interview_reply === 'interested')
            @if ($entry->latestInterview)
                @include('interviews.application', ['meeting' => $entry->latestInterview])
                @if ($entry->latestInterview->attendance === 'completed')
                    <a class="em-btn compact" href="{{ route('interviews.scorecards.show', $entry->latestInterview) }}">
                        <flux:icon.clipboard-document-check class="size-4"/> Interview scorecard
                    </a>
                @endif
            @endif
        @endif
        @if ($hasOffer)
            <p>Review the offer and response in Job offers.</p>
        @elseif ($entry->latestInterview?->active_until->isFuture())
            <p>Open the interview to change times or cancel before sending a final decision.</p>
        @else
            <a class="em-btn primary" href="{{ route('employer.applicants.compose', ['applications' => [$entry->id]]) }}">
                <flux:icon.envelope class="size-4"/> {{ ($entry->communications->first()?->awaitingAnswer() || ($entry->invited_at && !$entry->latestInterview?->canRecord())) ? 'Send decision' : 'Message candidate' }}
            </a>
            <p>Updates appear on the candidate’s application. Pipeline stages and notes stay private.</p>
        @endif
    @else
        <p>Sending updates is currently unavailable.</p>
    @endif
</div>
