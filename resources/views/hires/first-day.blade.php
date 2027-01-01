@php
    $published = (bool) $hire->first_day_shared_at;
    $plan = ($published || $owner) ? $hire->first_day : null;
    $arrival = $plan ? \Carbon\CarbonImmutable::parse($plan['start'])->setTimezone($zone) : null;
    $finish = $plan ? \Carbon\CarbonImmutable::parse($plan['end'])->setTimezone($zone) : null;
    $overnight = $finish && !$finish->isSameDay($arrival);
    $canEdit = $viewer->can('applications.own.update');
@endphp
<section id="first-day" class="em-card scroll-mt-28">
    <header class="portal-section-title flex-wrap gap-2">
        <h2><flux:icon.calendar-days class="size-5"/> First-day plan</h2>
        @if ($published)
            <span class="em-badge {{ $hire->first_day_acknowledged_at ? 'active' : 'pending' }}">{{ $hire->first_day_acknowledged_at ? 'Acknowledged' : 'Awaiting acknowledgment' }}</span>
        @endif
    </header>
    <div class="offer-body">
        @if ($published)
            <div class="rounded-xl bg-[var(--soft)] p-4">
                <div class="em-kicker">{{ $arrival->format('l, M j, Y') }}</div>
                <strong class="text-xl">{{ $arrival->format('g:i A T') }} – {{ $finish->format('g:i A T') }}{{ $overnight ? ' (next day)' : '' }}</strong>
                <p class="mt-2 flex items-start gap-2"><flux:icon.map-pin class="mt-1 size-4 shrink-0"/> {{ $details['location'] }}</p>
            </div>
            @foreach (['arrival' => 'When you arrive', 'schedule' => 'First-day schedule', 'dress' => 'Dress code', 'bring' => 'What to bring', 'provided' => 'Equipment provided'] as $key => $label)
                @if (filled($plan[$key]))
                    <div>
                        <h2>{{ $label }}</h2>
                        <p class="whitespace-pre-line">{{ $plan[$key] }}</p>
                    </div>
                @endif
            @endforeach
            <div>
                <a class="em-btn" href="{{ route('hires.calendar', $hire) }}" download><flux:icon.arrow-down-tray class="size-4"/> Add to calendar (.ics)</a>
                <small class="mt-2 block">The file includes your shift and location. Import it again if your schedule changes.</small>
            </div>
            <div class="border-t border-[var(--line)] pt-4">
                <p class="text-sm">Shared {{ $hire->first_day_shared_at->setTimezone($zone)->format('M j, Y · g:i A T') }}</p>
                @if ($hire->first_day_acknowledged_at)
                    <p class="text-sm">Acknowledged {{ $hire->first_day_acknowledged_at->setTimezone($zone)->format('M j, Y · g:i A T') }}</p>
                @elseif (!$owner && $canEdit)
                    @if ($hire->stage === 'ready')
                        <form class="mt-3" method="post" action="{{ route('hires.first-day', $hire) }}" data-confirm="Tell {{ $terms['company'] }} you’ve read the first-day plan? This does not record attendance.">
                            @csrf @method('PATCH')
                            <input type="hidden" name="version" value="{{ $hire->version }}">
                            <input type="hidden" name="revision" value="{{ $hire->first_day_revision }}">
                            <input type="hidden" name="action" value="acknowledge">
                            <button class="em-btn primary"><flux:icon.check class="size-4"/> Acknowledge first-day plan</button>
                        </form>
                    @else
                        <p>Confirm your start details above before acknowledging this plan.</p>
                    @endif
                @endif
            </div>
        @elseif (!$owner || !$canEdit)
            <p>{{ $hire->first_day_revision ? 'The start details changed. An updated plan will appear here once shared.' : 'Arrival time and instructions will appear here once the employer shares a plan.' }}</p>
        @elseif (!$shared || $hire->correction)
            <p>Share the current start date and reporting location before preparing arrival instructions.</p>
            <a class="em-btn primary compact" href="#start-details">Go to start details <flux:icon.arrow-down class="size-4"/></a>
        @endif
        @if ($owner && $canEdit && $shared && !$hire->correction)
            @include('hires.first-day-form')
        @endif
    </div>
</section>
