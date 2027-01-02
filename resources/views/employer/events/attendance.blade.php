<section class="em-card em-fields">
    <div class="em-row justify-between">
        <h2>Guest list</h2>
        <span class="em-badge active">{{ $event->confirmed_count }} confirmed · {{ $event->waiting_count }} waitlisted</span>
    </div>
    @if ($event->cancelled_at)
        <p>{{ $event->visit_type ? 'This visit was cancelled.' : 'This event and its interview times have been cancelled.' }} Counts reflect signups before cancellation.</p>
    @endif
    @forelse ($guests as $guest)
        <div class="em-row justify-between border-t border-[var(--line)] pt-3 wrap-anywhere">
            <div><strong>{{ $guest->user->name }}</strong>
                @if ($guest->slot)<p>Interview · {{ $guest->slot->label($event->timezone) }}</p>@endif
            </div>
            @if ($guest->visit && !$event->cancelled_at)
                <a class="em-link" href="{{ route('employer.events.visit',[$event,$guest->visit]) }}">{{ $guest->visit->checked_in_at ? 'Checked in' : 'No-show' }} →</a>
            @else
                <span>{{ $guest->label() }}</span>
            @endif
        </div>
    @empty
        <p>No visible guests yet. Candidates can RSVP after you publish.</p>
    @endforelse
    {{ $guests->links() }}
</section>
@unless ($event->visit_type)
<section class="em-card em-fields">
    <h2>Interview slots</h2>
    <p>Offer optional one-on-one interviews during the event. Confirmed attendees can reserve one time each.</p>
    @foreach ($slots as $slot)
        <div class="em-row justify-between border-t border-[var(--line)] pt-3">
            <strong>{{ $slot->label($event->timezone) }}</strong>
            @if ($event->cancelled_at)
                <small>Cancelled</small>
            @elseif ($slot->booking_exists)
                <span>{{ $slot->booking?->user->name ?? 'Reserved' }}</span>
                @if ($slot->booking && $event->ends_at->isFuture())
                    <a class="em-btn small" href="{{ route('events.calendar',[$event,'interview','booking'=>$slot->booking->id]) }}"><flux:icon.calendar-days class="size-4"/> Add to calendar</a>
                @endif
            @elseif (!$event->registrationClosed())
                <form method="post" action="{{ route('employer.events.slots',$event) }}" data-confirm="Remove this interview time?">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $event->revision }}">
                    <input type="hidden" name="remove" value="{{ $slot->id }}">
                    <button class="em-btn small danger">Remove slot</button>
                </form>
            @else
                <small>Unfilled</small>
            @endif
        </div>
    @endforeach
    @if (!$event->registrationClosed())
        <form method="post" class="em-fields" action="{{ route('employer.events.slots',$event) }}">
            @csrf
            <input type="hidden" name="revision" value="{{ $event->revision }}">
            <x-date-time id="first" label="First interview" name="start" :zone="$event->timezone" :value="old('start',$event->starts_at->setTimezone($event->timezone)->format('Y-m-d\TH:i'))"/>
            <div class="grid gap-3 sm:grid-cols-2">
                <label>Length
                    <select name="duration">
                        @foreach ([15,30,45,60] as $duration)
                            <option value="{{ $duration }}" @selected(old('duration',30) == $duration)>{{ $duration }} minutes</option>
                        @endforeach
                    </select>
                </label>
                <label>Consecutive slots<input type="number" name="count" min="1" max="24" required value="{{ old('count',1) }}"></label>
            </div>
            <small>Use the event time zone ({{ $event->timezone }}). Leave space between batches if you need a break.</small>
            <div><button class="em-btn primary"><flux:icon.plus class="size-4"/> Add interview slots</button></div>
        </form>
    @endif
</section>
@endunless
