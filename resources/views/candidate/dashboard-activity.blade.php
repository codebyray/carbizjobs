@if (($savedCount ?? 0) || ($sentCount ?? 0) || ($scheduledCount ?? 0) || ($pendingOffers ?? 0))
    <div class="portal-metrics dashboard-metrics">
        @isset($savedCount)
            <x-portal.metric icon="bookmark" label="Saved jobs" :value="$savedCount" :href="route('candidate.saved')"/>
        @endisset
        @isset($sentCount)
            <x-portal.metric icon="paper-airplane" tone="green" label="Quick Apply submissions" :value="$sentCount" :href="route('candidate.submissions.index')"/>
        @endisset
        @isset($scheduledCount)
            <x-portal.metric icon="calendar-days" tone="purple" label="Interviews booked" :value="$scheduledCount" :href="route('interviews.index')"/>
        @endisset
        @isset($pendingOffers)
            <x-portal.metric icon="briefcase" tone="amber" label="Pending offers" :value="$pendingOffers" :href="route('offers.index', ['view' => 'pending'])"/>
        @endisset
    </div>
@endif

@if ($actionCenter['total'] ?? 0)
    @include('candidate.actions.list', $actionCenter)
@endif

@if (($scheduledCount ?? 0) || ($sentCount ?? 0))
    <div class="portal-columns mb-5">
        @if ($sentCount)
            <section class="portal-section">
                <x-portal.section-title icon="paper-airplane" title="Recent applications"
                    :href="route('candidate.submissions.index')" action="View all"/>
                <div class="submission-panel">
                    @foreach ($recentSubmissions as $entry)
                        @include('candidate.submission-row')
                    @endforeach
                </div>
            </section>
        @endif
        @if ($scheduledCount ?? 0)
            <section class="portal-section">
                <x-portal.section-title icon="calendar-days" title="Upcoming interviews"
                    :href="route('interviews.index')" action="All interviews"/>
                @foreach ($meetings as $meeting)
                    @php($start = $meeting->starts_at->setTimezone($meeting->timezone))
                    <div class="prep-row">
                        <a class="listing-line" href="{{ route('interviews.show', $meeting) }}">
                            <time class="iv-date shrink-0" datetime="{{ $start->toIso8601String() }}">{{ $start->format('M') }}<strong>{{ $start->format('j') }}</strong></time>
                            <div class="em-main">
                                <strong>{{ $meeting->position() }}</strong>
                                <p>{{ $meeting->companyName() }}</p>
                                <p>{{ $start->format('D, g:i A T') }} · {{ $meeting->duration }} min · {{ \App\Models\Interview::FORMATS[$meeting->format] }}</p>
                            </div>
                            <flux:icon.chevron-right class="size-4 shrink-0"/>
                        </a>
                        @include('interviews.prepare-link')
                    </div>
                @endforeach
            </section>
        @endif
    </div>
@endif
