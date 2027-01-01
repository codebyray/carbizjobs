<section class="em-card" id="record-contact">
    <h2><flux:icon.chat-bubble-left-right/> Contact &amp; consent</h2>
    <div class="record-content">
        @if ($entry)
            <strong>Quick Apply · Job #{{ $listing->id }}</strong>
            <p>{{ $entry->share_with_recruiter ? 'The owner and assigned recruiter can read this application and any attached resume.' : 'Only the listing owner can read this application and any attached resume.' }}</p>
            <p>Application updates are for this job only.</p>
            @if ($owner && !$contactable && !$entry->rejected_at && !$entry->hired_at)
                <p>Sending updates is currently unavailable.</p>
            @endif
        @endif
        @if (!$owner)
            <p>Only the listing owner can manage contact, interview invitations and offers.</p>
        @else
            @foreach ($contacts as $connection)
                @if ($saved || $connection->employer_id === $company->id)
                    <strong>{{ $connection->company->name }}</strong>
                    @if ($connection->status === 'accepted')
                        <p>Contact accepted. You can discuss other jobs at this company in the same conversation.</p>
                        @can('use-messages')
                            <a class="em-btn compact primary" href="{{ route('messages.show', $connection->id) }}">
                                <flux:icon.chat-bubble-left-right class="size-4"/> Open conversation
                            </a>
                        @endcan
                    @else
                        <a class="em-link" href="{{ route('employer.contacts.index', ['request' => $connection->id]) }}">Contact pending →</a>
                    @endif
                @endif
            @endforeach
            @if (!$saved && !$contact)
                <strong>{{ $company->name }}</strong>
                <p>No active conversation with this company.</p>
                @if ($pending = $contacts->firstWhere('status', 'pending'))
                    <p>Waiting for a reply to your request from {{ $pending->company->name }}.</p>
                @elseif ($other = $contacts->firstWhere('status', 'accepted'))
                    <p>Your conversation with {{ $other->company->name }} only covers jobs at that company.</p>
                @endif
            @elseif ($saved && $contacts->isEmpty())
                <p>No active contact requests or conversations.</p>
            @endif
            @if ($contactOptions && !$contact)
                @if ($entry)
                    <p>Request contact to discuss other positions. This application already allows job-specific updates.</p>
                @endif
                <button class="em-btn primary compact" type="button" aria-haspopup="dialog"
                    data-origin="{{ \App\Services\SourcingAttribution::origin($profile->id, $company?->id, $listing?->id) }}"
                    data-contact-url="{{ route('employer.contacts.store', $profile->handle) }}" data-contact-name="{{ $profile->display_name }}"
                    @if ($listing) data-employer="{{ $company->id }}" data-job="{{ $listing->id }}" @endif>
                    <flux:icon.paper-airplane class="size-4"/> Request contact
                </button>
            @elseif (!$entry && !$contact && !$saved && !$contacts->contains('status', 'pending'))
                <p>Contact requests are currently unavailable.</p>
            @endif
        @endif
    </div>
</section>
