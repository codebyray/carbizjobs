<div class="applicant-actions">
    @php
        $jobOffer = $offers->get($entry->job_listing_id.'-'.$entry->user_id);
        $hasOffer = in_array($jobOffer?->state(), ['pending', 'accepted', 'hired'], true);
    @endphp
    <strong>Candidate updates</strong>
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
            @if (! $hasOffer && (! $entry->latestInterview || $entry->latestInterview->canRetry() || $entry->latestInterview->attendance === 'completed'))
                <div>
                    <a class="em-btn primary" href="{{ route('interviews.application.create', $entry) }}">
                        <flux:icon.calendar-days class="size-4"/> {{ $entry->latestInterview?->attendance === 'completed' ? 'Schedule next round' : 'Schedule interview' }}
                    </a>
                </div>
            @endif
        @endif
        @if ($hasOffer)
            <p>Review the offer and response in Job offers.</p>
        @elseif ($entry->latestInterview?->active_until->isFuture())
            <p>Cancel the active interview before sending a final decision.</p>
        @else
            @php($templates = $entry->invited_at ? [\App\Enums\ApplicationTemplate::Rejection] : \App\Enums\ApplicationTemplate::cases())
            <form class="em-fields" method="POST" action="{{ route('employer.applicants.update', $entry) }}"
                  x-data="{ choice: '' }" data-confirm="Send this update to {{ $applicant['name'] }} for {{ $entry->job_title }}? This marks the application reviewed and can’t be undone.">
                @csrf
                <input type="hidden" name="status" value="{{ $entry->status() }}">
                <label>Message template
                    <select name="template" required x-model="choice">
                        <option value="">Choose an update</option>
                        @foreach ($templates as $template)
                            <option value="{{ $template->value }}">{{ $template->label() }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="em-btn compact primary" :disabled="!choice" :class="{ danger: choice === 'rejection' }">
                    <flux:icon.paper-airplane class="size-4"/>
                    <span x-text="choice === 'rejection' ? 'Send rejection' : (choice ? 'Send invitation' : 'Send update')">Send update</span>
                </button>
                @foreach ($templates as $template)
                    <p class="application-message" x-cloak x-show="choice === '{{ $template->value }}'">
                        <strong>{{ $template->label() }} · Candidate preview</strong>
                        {{ $template->message() }}
                    </p>
                @endforeach
            </form>
            <p>Updates appear on the candidate’s application. Pipeline stages and notes stay private.</p>
        @endif
    @else
        <p>Sending updates is currently unavailable.</p>
    @endif
</div>
