<section class="em-card" id="interview-history">
    <h2><flux:icon.calendar-days/> Interviews</h2>
    @forelse ($meetings as $meeting)
        <a class="record-link" href="{{ route('interviews.show', $meeting) }}">
            <span>
                <strong>{{ $meeting->roundLabel() }} · {{ $meeting->outcome() }}</strong>
                <small>
                    @if ($meeting->starts_at)
                        {{ $meeting->starts_at->setTimezone($meeting->timezone)->format('M j, Y · g:i A T') }} · {{ $meeting->duration }} min
                    @else
                        Invited {{ $meeting->created_at->format('M j, Y') }}
                    @endif
                    @if ($meeting->reschedule_requested_at) · Reschedule requested @endif
                </small>
            </span>
            <flux:icon.chevron-right class="size-4 shrink-0"/>
        </a>
    @empty
        <p class="record-content">{{ $entry?->invited_at ? 'Invitation sent '.$entry->invited_at->format('M j, Y').' · '.$entry->status() : 'No interviews for this position yet.' }}</p>
    @endforelse
</section>
<section class="em-card">
    <h2><flux:icon.document-text/> Offer history</h2>
    @forelse ($offers as $offer)
        <a class="record-link" href="{{ route('offers.show', $offer) }}">
            <span>
                <strong>Offer {{ $offer->revision }} · {{ ucfirst($offer->state()) }}</strong>
                <small>Sent {{ $offer->created_at->format('M j, Y') }}
                    @if ($offer->state() === 'pending') · Expires {{ $offer->expires_at->format('M j, Y · g:i A T') }} @endif
                </small>
            </span>
            <flux:icon.chevron-right class="size-4 shrink-0"/>
        </a>
    @empty
        <p class="record-content">No offers for this position yet.</p>
    @endforelse
</section>
