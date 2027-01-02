<x-employer.layout title="My events">
    <div class="em-heading">
        <div><h1>My events</h1><p>Manage upcoming RSVPs, waitlists and interview times.</p></div>
        <div class="em-row">
            <a class="em-btn" href="{{ route('events.index', ['format' => 'visits']) }}"><flux:icon.map-pin class="size-4"/> Find tours &amp; visits</a>
            <a class="em-btn primary" href="{{ route('events.index') }}"><flux:icon.magnifying-glass class="size-4"/> Find events</a>
        </div>
    </div>
    @if ($invitations->isNotEmpty())
        <section class="portal-section mb-5">
            <header class="portal-section-title"><h2><flux:icon.envelope class="size-5"/> Event invitations</h2></header>
            @foreach ($invitations as $invite)
                @php($event = $invite->event)
                <article class="grid gap-3 border-b border-[var(--stroke)] p-5 wrap-anywhere">
                    <div>
                        <h3 class="font-bold">{{ $event->title }}</h3>
                        <p>{{ $event->company->name }} · {{ $event->location() }}</p>
                        <p>{{ $event->schedule() }}</p>
                    </div>
                    <x-recruiting-identity :company="$event->company" :sender="$invite->sender_id" context="invitation"/>
                    @if ($invite->message)<blockquote class="whitespace-pre-line rounded-xl bg-[var(--subtle)] p-4">{{ $invite->message }}</blockquote>@endif
                    <div class="em-row">
                        <a class="em-btn primary" href="{{ $event->accept_rsvps ? route('candidate.events.show',$event) : $event->publicUrl() }}">{{ $event->accept_rsvps ? 'Review RSVP' : 'View event' }}</a>
                        <form method="post" action="{{ route('candidate.events.dismiss',$invite) }}" data-confirm="Dismiss this invitation? You can still find the public event later.">
                            @csrf @method('DELETE')
                            <button class="em-btn">Dismiss invitation</button>
                        </form>
                    </div>
                </article>
            @endforeach
            {{ $invitations->links() }}
        </section>
    @endif
    <section class="em-card em-list">
        @forelse ($entries as $entry)
            @php($event = $entry->event)
            <a class="listing-line" href="{{ route('candidate.events.show', $event) }}">
                <flux:icon.calendar-days class="size-6 text-blue-500"/>
                <div class="em-main">
                    @if ($event->visit_type)<div class="em-kicker">{{ $event->visitLabel() }}</div>@endif
                    <strong class="em-link">{{ $event->title }}</strong>
                    <p>{{ $event->company->name }} · {{ $event->location() }}</p>
                    <small>{{ $event->schedule() }}</small>
                    @if (!$event->cancelled_at && $entry->slot)
                        <p>Interview · {{ $entry->slot->label($event->timezone) }}</p>
                    @endif
                </div>
                <span class="em-badge {{ !$event->cancelled_at && $entry->status === 'confirmed' ? 'active' : 'draft' }}">{{ $event->cancelled_at ? 'Event cancelled' : $entry->label() }}</span>
                <flux:icon.chevron-right class="size-4"/>
            </a>
        @empty
            <div class="em-empty">
                <flux:icon.calendar-days class="size-8"/><h2>No upcoming RSVPs</h2>
                <p>Explore local hiring days and virtual events. RSVPs made here will appear in this list.</p>
            </div>
        @endforelse
    </section>
    {{ $entries->links() }}
</x-employer.layout>
