@php($options = $meeting->openForBooking() ?: count($meeting->availableSlots()))
<div class="iv-application">
    <div>
        <strong>{{ $meeting->label() }}</strong>
        <p>{{ $meeting->roundLabel() }}</p>
        @if ($meeting->starts_at && $meeting->active_until->isFuture())
            <time datetime="{{ $meeting->starts_at->toAtomString() }}">{{ $meeting->starts_at->setTimezone($meeting->timezone)->format('D, M j · g:i A T') }} · {{ $meeting->duration }} min</time>
        @elseif ($meeting->status === 'cancelled' && $meeting->reschedule_requested_at)
            <p>Reschedule requested</p>
        @elseif ($options)
            <p>{{ $meeting->booking_until ? 'Check openings' : $options.' '.Str::plural('time', $options).' available' }} · {{ $meeting->duration }} min</p>
        @endif
    </div>
    <a class="em-btn compact primary" href="{{ route('interviews.show', $meeting) }}">
        <flux:icon.calendar-days class="size-4"/>
        {{ ($candidateView ?? false) && $options ? 'Choose a time' : 'View interview' }}
    </a>
</div>
