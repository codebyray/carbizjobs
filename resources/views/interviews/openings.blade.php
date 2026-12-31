@php
    $zones = \App\Services\InterviewTimes::zones();
    $zoneChoice = request()->query('zone');
    $displayZone = is_string($zoneChoice) && isset($zones[$zoneChoice]) ? $zoneChoice : ($settings?->timezone ?? $meeting->timezone);
    $deadline = min($meeting->booking_until, $meeting->starts_at ?? $meeting->active_until);
    $days = collect($choices)->groupBy(fn ($instant) => $instant->setTimezone($displayZone)->format('D, M j'), preserveKeys: true);
@endphp
<div class="iv-stack">
    <div>
        <h2>{{ $employer ? 'Self-scheduling' : ($meeting->starts_at ? 'Choose a replacement' : 'Choose an interview time') }}</h2>
        <p>{{ $meeting->duration }} minutes · {{ $zones[$displayZone] }}</p>
        <p>Booking closes {{ $deadline->setTimezone($displayZone)->format('M j, Y · g:i A T') }}. Earlier times may close sooner.</p>
    </div>
    <form class="iv-display-zone" method="get" action="{{ route('interviews.show', $meeting) }}">
        <label>Display times in
            <select name="zone">
                @foreach ($zones as $value => $name)
                    <option value="{{ $value }}" @selected($value === $displayZone)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <button class="em-btn">Update</button>
    </form>
    @if ($meeting->starts_at)
        <p class="iv-callout">The current appointment stays confirmed until a replacement is booked.</p>
    @endif
    @if ($employer)
        <p>Only the invited candidate can book. Their personal availability is private.</p>
    @else
        <p>{{ $settings?->enabled ? 'Showing openings that fit your availability.' : 'These openings are first come, first served.' }}
            @can('applications.own.update')
                <a class="em-link" href="{{ route('interviews.availability') }}">My availability →</a>
            @endcan
        </p>
    @endif
    @forelse ($days as $date => $options)
        <details class="iv-openings" @if ($loop->first) open @endif>
            <summary>{{ $date }} · {{ count($options) }} {{ Str::plural('time', count($options)) }}</summary>
            <div>
                @foreach ($options as $index => $instant)
                    @php($local = $instant->setTimezone($displayZone))
                    @if (!$employer && $editable && !$paused)
                        <form method="post" action="{{ route('interviews.update', $meeting) }}"
                              data-confirm="Book {{ $meeting->duration }} minutes with {{ $meeting->companyName() }} on {{ $local->format('D, M j, Y · g:i A T') }}? {{ $meeting->starts_at ? 'This replaces your current appointment.' : 'The employer will be notified.' }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="revision" value="{{ $meeting->revision }}">
                            <input type="hidden" name="action" value="confirm">
                            <input type="hidden" name="slot" value="{{ $index }}">
                            <button class="em-btn primary" aria-label="Book {{ $local->format('M j, g:i A T') }}">{{ $local->format('g:i A T') }}</button>
                        </form>
                    @else
                        <span class="em-badge">{{ $local->format('g:i A T') }}</span>
                    @endif
                @endforeach
            </div>
        </details>
    @empty
        <p class="iv-callout">{{ $employer ? 'No open times remain. Offer new times below.' : 'No matching openings. Check your availability or request new times below.' }}</p>
    @endforelse
</div>
