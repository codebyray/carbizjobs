@php
    $openCard = $card && !in_array($card->stage, \App\Models\PipelineEntry::CLOSED, true);
    $connected = $contact?->status === 'accepted';
    $jump = match ($guide->action) {
        'review' => ['submitted-application', 'Read application'],
        'reply' => ['latest-update', 'Read reply'],
        'history' => ['interview-history', 'Interview history'],
        'positions' => ['record-positions', 'View positions'],
        'contact' => ['record-contact', 'Contact options'],
        default => null,
    };
@endphp
@if ($jump)
    <a class="em-btn primary" href="#{{ $jump[0] }}"><flux:icon.arrow-down class="size-4"/> {{ $jump[1] }}</a>
@endif
@if ($saved)
    @if ($canEdit)
        <a @class(['em-btn', 'primary' => $guide->action === 'add']) href="{{ route('employer.pipeline.index', ['candidate' => $profile->id]) }}">
            <flux:icon.view-columns class="size-4"/> Add to pipeline
        </a>
    @endif
    <a class="em-btn" href="{{ route('employer.shortlists.index', ['q' => '@'.$profile->handle]) }}">
        <flux:icon.bookmark class="size-4"/> Manage shortlist
    </a>
@else
    @if ($listing && ($entry || $profile))
        @php($personId = $entry?->user_id ?? $profile->user_id)
        @include('employer.finalists.add', [
            'finalistLinks' => \App\Models\Finalist::links(auth()->user(), [[$listing->id, $personId]]),
            'position' => $listing->id, 'personId' => $personId, 'personName' => $name,
            'target' => $entry ? ['application', $entry] : ['pipeline', $card],
            'canNominate' => $owner && $canEdit && (!$card || $openCard) && !$entry?->rejected_at && !$entry?->hired_at,
        ])
    @endif
    @if ($active)
        <a @class(['em-btn', 'primary' => $guide->action === 'interview']) href="{{ route('interviews.show', $active) }}">
            <flux:icon.calendar-days class="size-4"/> View interview
        </a>
    @elseif ($owner && !$hasOffer && $canEdit)
        @if ($entry && $contactable)
            @include('employer.interview-action', ['compactInterviewAction' => false, 'primaryInterviewAction' => $guide->action === 'interview', 'eligible' => true, 'waiting' => $entry->latestCommunication?->awaitingAnswer()])
        @elseif (!$entry && $openCard && $connected)
            <a @class(['em-btn', 'primary' => $guide->action === 'interview']) href="{{ route('interviews.create', $card) }}">
                <flux:icon.calendar-days class="size-4"/> {{ $meetings->first()?->status === 'cancelled' ? 'Reschedule interview' : 'Schedule interview' }}
            </a>
        @endif
    @endif
    @if ($contactable && !$active && !$hasOffer)
        <a @class(['em-btn', 'primary' => $guide->action === 'message']) href="{{ route('employer.applicants.compose', ['applications' => [$entry->id]]) }}">
            <flux:icon.envelope class="size-4"/> {{ ($entry->latestCommunication?->awaitingAnswer() || ($entry->invited_at && !$entry->latestInterview?->canRecord())) ? 'Send decision' : 'Message candidate' }}
        </a>
    @endif
    @if ($currentOffer)
        <a @class(['em-btn', 'primary' => $guide->action === 'offer']) href="{{ route('offers.show', $currentOffer) }}">
            <flux:icon.document-text class="size-4"/> {{ $currentOffer->state() === 'accepted' ? 'Complete hiring' : 'View offer' }}
        </a>
    @elseif ($contactable || (!$entry && $owner && $canEdit && $openCard && $connected))
        <a class="em-btn" href="{{ route('offers.create', $entry ? ['application', $entry] : ['pipeline', $card]) }}">
            <flux:icon.document-text class="size-4"/> Prepare job offer
        </a>
    @endif
    @if ($card)
        <a @class(['em-btn', 'primary' => $guide->action === 'pipeline']) href="{{ route('employer.pipeline.index', ['entry' => $card->id, 'listing' => $listing->id]) }}">
            <flux:icon.view-columns class="size-4"/> Pipeline activity
        </a>
    @endif
    @if ($entry)
        <a @class(['em-btn', 'primary' => $guide->action === 'application']) href="{{ route('employer.applicants.index', ['application' => $entry->id]) }}">
            <flux:icon.inbox class="size-4"/> {{ !$card && $canEdit ? 'Manage application & pipeline' : 'Open application' }}
        </a>
    @endif
@endif
