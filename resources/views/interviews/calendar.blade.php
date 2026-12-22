<x-employer.layout title="Interview calendar">
    @php
        $link = fn ($date) => route('interviews.calendar.index', ['date' => $date->toDateString(), 'zone' => $zone]);
        $zones = \App\Services\InterviewTimes::zones();
    @endphp
    <div class="em-heading">
        <div>
            <h1>Interview calendar</h1>
            <p>Confirmed times and past appointments. Invitations awaiting a time are under Upcoming.</p>
        </div>
        @if ($needsReview)
            <a class="em-btn primary" href="{{ route('interviews.index', ['view' => 'attendance']) }}">
                <flux:icon.clipboard-document-list class="size-4"/> Record attendance ({{ $needsReview }})
            </a>
        @endif
    </div>
    @include('interviews.tabs', ['tab' => 'calendar'])
    <div class="iv-calendar">
        <section class="em-card iv-month" aria-labelledby="month-heading">
            <header>
                <h2 id="month-heading">{{ $day->format('F Y') }}</h2>
                <div class="em-row">
                    <a class="em-btn compact" href="{{ $link($day->subMonthNoOverflow()) }}" aria-label="Previous month"><flux:icon.chevron-left class="size-4"/></a>
                    <a class="em-btn compact" href="{{ $link($today) }}">Today</a>
                    <a class="em-btn compact" href="{{ $link($day->addMonthNoOverflow()) }}" aria-label="Next month"><flux:icon.chevron-right class="size-4"/></a>
                </div>
            </header>
            <div class="iv-days">
                @foreach (['Sun','Mon','Tue','Wed','Thu','Fri','Sat'] as $weekday)
                    <span>{{ $weekday }}</span>
                @endforeach
                @for ($date = $first; $date < $until; $date = $date->addDay())
                    @php
                        $events = $days->get($date->toDateString(), collect());
                    @endphp
                    <a href="{{ $link($date) }}#agenda"
                       @class(['other' => $day->month !== $date->month, 'today' => $date->isSameDay($today)])
                       @if ($day->isSameDay($date)) aria-current="date" @endif
                       aria-label="{{ $date->format('l, F j') }} · {{ $events->count() }} {{ Str::plural('appointment', $events->count()) }}">
                        <strong>{{ $date->day }}</strong>
                        @if ($events->isNotEmpty())
                            <small>{{ $events->count() }}<span> {{ Str::plural('slot', $events->count()) }}</span></small>
                        @endif
                    </a>
                @endfor
            </div>
            <form class="iv-zone em-fields" method="get">
                <input type="hidden" name="date" value="{{ $day->toDateString() }}">
                <label>Calendar time zone
                    <select name="zone">
                        @foreach ($zones as $value => $label)
                            <option value="{{ $value }}" @selected($zone === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="em-btn compact primary">Apply</button>
            </form>
        </section>
        <section id="agenda" class="em-card iv-agenda" aria-labelledby="day-heading">
            <header>
                <div>
                    <p class="em-kicker">{{ $day->format('l') }}</p>
                    <h2 id="day-heading">{{ $day->format('F j, Y') }}</h2>
                </div>
                <span class="em-badge draft">{{ $agenda->count() }}</span>
            </header>
            @forelse ($agenda as $meeting)
                @php
                    $assigned = in_array($meeting->id, $assignedIds, true);
                    $start = $meeting->starts_at->setTimezone($zone);
                @endphp
                <a class="iv-event" href="{{ route($assigned ? 'interviews.brief' : 'interviews.show', $meeting) }}">
                    <div class="em-row">
                        <time datetime="{{ $start->toAtomString() }}">{{ $start->format('g:i A T') }} · {{ $meeting->duration }} min</time>
                        <flux:icon.chevron-right class="size-4"/>
                    </div>
                    <strong>{{ $assigned ? $meeting->listing->title : $meeting->candidateName() }}</strong>
                    @unless ($assigned)
                        <p>{{ $meeting->position() }} · {{ $meeting->companyName() }}</p>
                    @endunless
                    <p>{{ $meeting->roundLabel() }} · {{ \App\Models\Interview::FORMATS[$meeting->format] }}</p>
                    <span class="em-badge {{ $meeting->canRecord() && ! $meeting->attendance ? 'pending' : 'draft' }}">{{ $assigned ? 'Assigned to you' : $meeting->outcome() }}</span>
                </a>
            @empty
                <div class="em-empty">
                    <flux:icon.calendar-days class="size-8"/>
                    <h2>No appointments</h2>
                    <p>Select another date to see its interviews.</p>
                </div>
            @endforelse
        </section>
    </div>
</x-employer.layout>
