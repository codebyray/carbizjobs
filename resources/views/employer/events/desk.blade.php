<x-employer.layout title="Check-in desk">
    @php($live = $event->starts_at->lte(now()) && $event->ends_at->isFuture())
    @php($full = $event->capacity !== null && $used >= $event->capacity)
    <div class="em-row mb-4 justify-between">
        <a class="em-link" href="{{ route('employer.events.show',$event) }}">← Event details</a>
        @can('applications.own.view')
            <a class="em-btn small" href="{{ route('employer.analytics.events',['event'=>$event->id]) }}"><flux:icon.chart-bar class="size-4"/> Event analytics</a>
        @endcan
    </div>
    <div x-data="{ walkIn: @js($errors->hasAny(['name','consent','permission','email'])) }">
        <div class="em-heading">
            <div class="min-w-0 wrap-anywhere">
                <div class="em-kicker">{{ $event->company->name }} · Check-in desk</div>
                <h1>{{ $event->title }}</h1>
                <p>{{ $event->schedule() }}</p>
            </div>
            @if ($live && !$event->visit_type)
                <button class="em-btn primary" @click="walkIn = !walkIn; if (walkIn) $nextTick(() => $refs.name.focus())"
                        :aria-expanded="walkIn" aria-controls="walk-in" @disabled($full)>
                    <flux:icon.user-plus class="size-4"/> Add walk-in
                </button>
            @endif
        </div>
        @if ($live && !$full && !$event->visit_type)
            <form x-show="walkIn" x-cloak id="walk-in" class="em-card em-fields" method="post"
                action="{{ route('employer.events.walk-in',$event) }}" data-confirm="Record this walk-in as present? No account or application will be created.">
                @csrf
                <input type="hidden" name="key" value="{{ Illuminate\Support\Str::uuid() }}">
                <input type="hidden" name="revision" value="{{ $event->revision }}">
                <div><h2>Check in a walk-in</h2><p>Use the guest list for anyone who already registered or joined the waitlist.</p></div>
                <div class="em-pair">
                    <label>Guest name<input name="name" required maxlength="100" autocomplete="off" x-ref="name" value="{{ old('name') }}"></label>
                    <label>Email for follow-up (optional)<input type="email" name="email" maxlength="254" autocomplete="off" value="{{ old('email') }}"></label>
                </div>
                <label class="em-check"><input type="checkbox" name="consent" required value="1">The guest agreed to have their name and attendance recorded.</label>
                <label class="em-check"><input type="checkbox" name="permission" value="1">The guest agreed to email follow-up about this event (required for email).</label>
                <div class="em-row">
                    <button class="em-btn primary"><flux:icon.check class="size-4"/> Check in walk-in</button>
                    <button type="button" class="em-btn" @click="walkIn = false">Cancel</button>
                </div>
            </form>
        @endif
    </div>
    <section class="em-card em-fields">
        <div class="em-row justify-between">
            <h2 class="em-row"><flux:icon.user-group class="size-5"/> Attendance</h2>
            <span class="em-badge {{ $full ? 'pending' : 'active' }}">{{ number_format($used) }}{{ $event->capacity ? ' of '.number_format($event->capacity) : '' }} seats held</span>
        </div>
        <p>
            @if ($event->visit_type)
                Check in reserved visitors from one hour before the start. Once the visit starts you can mark no-shows or admit waitlisted visitors if space opens up.
            @elseif (!$event->deskOpen())
                Check-in opens one hour before the event. Walk-ins and waitlist admissions open at the start.
            @elseif ($event->starts_at->isFuture())
                Confirmed guests can check in now. Waitlist admissions and walk-ins open at the start.
            @elseif ($event->ends_at->isPast())
                This event has ended. Reconcile the guest list and finish outstanding follow-ups.
            @else
                Confirmed guests hold their seats until marked absent. Give people on the waitlist first priority for open seats.
            @endif
        </p>
        <nav class="em-tabs !mb-0" aria-label="Attendance filters">
            @foreach ($tabs as $key=>[$label,$count])
                @continue(!$event->accept_rsvps && !in_array($key,['here','queue','follow']))
                <a href="{{ route('employer.events.desk',[$event,'tab'=>$key,'q'=>$search ?: null]) }}" @if ($key===$tab) aria-current="page" @endif>{{ $label }} · {{ number_format($count) }}</a>
            @endforeach
        </nav>
        <form class="flex flex-wrap items-center gap-2" method="get">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <label class="min-w-0 flex-1 basis-44"><span class="sr-only">Guest name</span>
                <input type="search" class="!mt-0" name="q" placeholder="Search by name" maxlength="100" value="{{ $search }}">
            </label>
            <button class="em-btn primary"><flux:icon.magnifying-glass class="size-4"/> Search</button>
            @if ($search !== '')<a class="em-btn" href="{{ route('employer.events.desk',[$event,'tab'=>$tab]) }}">Clear</a>@endif
        </form>
    </section>
    @if (session('desk_visit'))
        <div class="mb-4 em-row">
            <a class="em-btn" href="{{ route('employer.events.visit',[$event,session('desk_visit')]) }}">
                <flux:icon.arrow-right class="size-4"/> Open last attendance record
            </a>
        </div>
    @endif
    <section class="em-card em-list">
        @forelse ($rows as $row)
            @php($entry = $registered ? $row : $row->registration)
            @php($name = $registered ? $row->user->name : $row->name())
            <article class="listing-line">
                <div class="em-main wrap-anywhere">
                    <strong>{{ $name }}</strong>
                    <p>
                        @if (!$entry)Walk-in @elseif (!$registered && $row->from_waitlist)From waitlist @else RSVP #{{ $entry->id }} @endif
                        @if (!$registered && $row->checked_in_at) · Recorded {{ $row->checked_in_at->setTimezone($event->timezone)->format('M j, g:i A T') }} @endif
                        @if ($entry?->slot) · Interview {{ $entry->slot->label($event->timezone) }} @endif
                    </p>
                    @if (!$registered && $row->checked_in_at && ($row->interview || $entry?->slot_id))<small>Interview · {{ $row->interviewLabel() }}</small>@endif
                </div>
                @if ($registered && $event->deskOpen())
                    <form method="post" action="{{ route('employer.events.attendance',$event) }}" class="em-row"
                        data-confirm="Confirm attendance for {{ $name }}?" x-data
                        @click="if ($event.target.closest('button')) $el.dataset.confirm = $event.target.closest('button').innerText + ' · ' + $el.dataset.guest + '?'"
                        data-guest="{{ $name }}">
                        @csrf
                        <input type="hidden" name="revision" value="{{ $event->revision }}">
                        <input type="hidden" name="entry" value="{{ $entry->id }}">
                        <input type="hidden" name="version" value="{{ $entry->version }}">
                        @if ($tab==='expected')
                            <button class="em-btn primary" name="action" value="check"><flux:icon.check class="size-4"/> Check in</button>
                            @if (!$event->starts_at->isFuture())
                                <button class="em-btn" name="action" value="absent"><flux:icon.user-minus class="size-4"/> No-show</button>
                            @endif
                        @elseif ($live)
                            <button class="em-btn primary" name="action" value="admit" @disabled($full)>Admit from waitlist</button>
                        @endif
                    </form>
                @elseif (!$registered)
                    @if ($row->follow_up_on && !$row->completed_at)
                        <span class="em-badge pending">Follow up {{ $row->follow_up_on->format('M j, Y') }}</span>
                    @endif
                    <a class="em-btn {{ $row->checked_in_at ? 'primary' : '' }}" href="{{ route('employer.events.visit',[$event,$row]) }}">
                        <flux:icon.clipboard-document-list class="size-4"/> {{ $event->visit_type ? 'Review attendance' : ($row->checked_in_at ? 'Interview & follow-up' : 'Review absence') }}
                    </a>
                @endif
            </article>
        @empty
            <div class="em-empty"><flux:icon.clipboard-document-list class="size-7"/>
                <h2>{{ $search !== '' ? 'No matching guests' : 'No entries in this group' }}</h2>
                <p>{{ $search !== '' ? 'Try a different name or attendance filter.' : 'Choose another group to review attendance.' }}</p>
            </div>
        @endforelse
    </section>
    {{ $rows->links() }}
</x-employer.layout>
