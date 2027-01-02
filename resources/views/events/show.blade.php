<x-employer.layout :title="$event->visit_type ? 'Visit reservation' : 'Event RSVP'">
    <div class="em-editor">
        <a href="{{ route('candidate.events.index') }}" class="em-link">← My events</a>
        <div class="em-heading">
            <div class="min-w-0 wrap-anywhere"><div class="em-kicker">{{ $event->company->name }}</div><h1>{{ $event->title }}</h1></div>
            <a href="{{ $event->publicUrl() }}" class="em-btn">View event <flux:icon.arrow-up-right class="size-4"/></a>
        </div>
        <section class="em-card em-fields wrap-anywhere">
            <h2 class="em-row"><flux:icon.calendar-days class="size-5"/> {{ $event->schedule() }}</h2>
            @if ($event->cancelled_at)
                <strong>Event cancelled</strong><p>{{ $event->visit_type ? 'The host cancelled this visit.' : 'The host cancelled this event and all interview times.' }} Remove any saved calendar entries.</p>
            @else
                <p>{{ $event->venue ? $event->venue.' · '.$event->address.', '.$event->location().' '.$event->zip_code : 'Virtual event' }}</p>
                @if ($event->visit_type)
                    <div>
                        <div class="em-kicker">{{ $event->visitLabel() }}</div>
                        <p class="whitespace-pre-line mt-2">{{ $event->description }}</p>
                    </div>
                    <div class="rounded-xl bg-[var(--soft)] p-4">
                        <strong>Visitor requirements</strong>
                        <p class="whitespace-pre-line mt-1">{{ $event->visitor_requirements }}</p>
                    </div>
                    <strong>Arrival and check-in</strong>
                @endif
                <p class="whitespace-pre-line">{{ $event->instructions }}</p>
                @if (!$event->registrationClosed())
                    <small>Registration closes {{ ($event->registration_closes_at ?? $event->starts_at)->setTimezone($event->timezone)->format('M j, Y · g:i A T') }}</small>
                @endif
            @endif
        </section>
        @unless ($event->cancelled_at)
            @if (!$entry || $entry->status === 'cancelled')
                <section class="em-card em-fields">
                    @if ($entry)<h2>{{ $event->visit_type ? 'Reservation cancelled' : 'RSVP cancelled' }}</h2>@endif
                    @if ($blocked || $event->registrationClosed())
                        <p>{{ $blocked ? 'Registration unavailable for this account.' : 'Registration closed' }}</p>
                    @else
                        <h2>{{ $event->full() ? 'Join the waitlist' : 'Reserve your spot' }}</h2>
                        <p>Spots are assigned in signup order. If the event fills up, you’ll join the waitlist and automatically move up when a spot opens before registration closes.</p>
                        <form method="post" action="{{ route('candidate.events.update',$event) }}" class="em-fields" data-confirm="Confirm your registration with {{ $event->company->name }}? If the event is full you’ll join the waitlist.">
                            @include('events.fields',['action'=>'join'])
                            @if ($event->visit_type)
                                <label class="em-check"><input type="checkbox" name="consent" value="1" required>I’ve reviewed the visitor requirements and agree to share my name and reservation status with the host.</label>
                                <small>This visit does not submit an application or give the host permission to contact you for recruiting.</small>
                            @else
                                <label class="em-check"><input type="checkbox" name="consent" value="1" required>Share my name, RSVP status and any interview time with this event’s host.</label>
                            @endif
                            <div><button class="em-btn primary"><flux:icon.ticket class="size-4"/> {{ $event->registrationLabel() }}</button></div>
                        </form>
                    @endif
                </section>
            @else
                <section class="em-card em-fields">
                    @if ($entry->status === 'waiting')
                        <h2>Waitlisted{{ $blocked ? '' : ' · #'.$position }}</h2>
                        <p>{{ $blocked || $event->registrationClosed() ? 'You do not have a confirmed spot.' : 'If a spot opens before registration closes, we’ll confirm RSVPs in order. Check My events for updates.' }}</p>
                    @else
                        <h2 class="em-row"><flux:icon.check-circle class="size-5 text-emerald-500"/> {{ $event->visit_type ? 'Visit confirmed' : 'RSVP confirmed' }}</h2>
                        @if ($entry->visit)
                            <p>{{ $entry->visit->checked_in_at ? 'Checked in' : 'Marked absent' }} · Contact the host for corrections.</p>
                        @endif
                        <div class="em-row">
                            <a class="em-btn primary" href="{{ route('events.calendar',[$event,'event']) }}"><flux:icon.calendar-days class="size-4"/> {{ $event->visit_type ? 'Add visit to calendar' : 'Add event to calendar' }}</a>
                        </div>
                        <small>Calendar downloads are snapshots. Update your calendar if plans change.</small>
                    @endif
                </section>
                @if ($entry->slot || $slots->isNotEmpty() || ($entry->status === 'confirmed' && $event->slots()->exists()))
                    <section class="em-card em-fields">
                        <h2>{{ $entry->slot ? 'Your interview' : 'Optional interview' }}</h2>
                        @if ($entry->slot)
                            <strong>{{ $entry->slot->label($event->timezone) }}</strong>
                            <div class="em-row">
                                <a class="em-btn" href="{{ route('events.calendar',[$event,'interview']) }}"><flux:icon.calendar-days class="size-4"/> Add interview to calendar</a>
                                @if ($event->starts_at->isFuture() && !$entry->visit)
                                    <form method="post" action="{{ route('candidate.events.update',$event) }}" data-confirm="Release your interview time and keep your RSVP?">
                                        @include('events.fields',['action'=>'release'])
                                        <button class="em-btn danger">Release interview</button>
                                    </form>
                                @endif
                            </div>
                        @endif
                        @if ($slots->isNotEmpty())
                            <form method="post" class="em-fields" action="{{ route('candidate.events.update',$event) }}" data-confirm="Reserve this interview time? It will replace any previous time at this event.">
                                @include('events.fields',['action'=>'book'])
                                <label>{{ $entry->slot ? 'Choose a replacement time' : 'Choose an interview time' }}
                                    <select name="slot" required>
                                        <option value="">Select a time</option>
                                        @foreach ($slots as $slot)
                                            <option value="{{ $slot->id }}">{{ $slot->label($event->timezone) }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <small>We check existing interviews and connected calendars when you book.</small>
                                <div><button class="em-btn primary"><flux:icon.clock class="size-4"/> {{ $entry->slot ? 'Change interview time' : 'Book interview' }}</button></div>
                            </form>
                        @elseif (!$entry->slot)
                            <p>No interview times available. Your event spot is confirmed.</p>
                        @endif
                    </section>
                @endif
                @if ($event->starts_at->isFuture() && !$entry->visit)
                    <form method="post" class="em-footer justify-end" action="{{ route('candidate.events.update',$event) }}" data-confirm="{{ $event->visit_type ? 'Cancel your visit reservation? Remove the visit from any saved calendars.' : 'Leave this event and release any interview time? Rejoining puts you at the back of any waitlist.' }}">
                        @include('events.fields',['action'=>'cancel'])
                        <button class="em-btn danger"><flux:icon.x-circle class="size-4"/> {{ $entry->status === 'waiting' ? 'Leave waitlist' : ($event->visit_type ? 'Cancel reservation' : 'Cancel RSVP') }}</button>
                    </form>
                @endif
            @endif
        @endunless
    </div>
</x-employer.layout>
