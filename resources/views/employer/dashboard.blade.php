<x-employer.layout :title="$title">
    <div data-announcement-preview>@include('announcements.dashboard')</div>
    <div class="em-heading">
        <div>
            <h1>{{ $title }}</h1>
            <p>{{ isset($newApplications) ? 'Review applicants, plan interviews and manage your openings.' : 'Manage your openings and track candidate interest.' }}</p>
        </div>
        <div class="em-row hiring-shortcuts">
            @isset($newApplications)
                <a class="em-btn" href="{{ route('employer.applicants.index') }}"><flux:icon.inbox class="size-4"/> Applicants</a>
                <a class="em-btn" href="{{ route('employer.pipeline.index') }}"><flux:icon.view-columns class="size-4"/> Recruiting pipeline</a>
            @endisset
            <a class="em-btn" href="{{ route('employer.listings.index') }}"><flux:icon.briefcase class="size-4"/> Job listings</a>
            @if (! $setup && auth()->user()->can('jobs.own.create') && \App\Models\PlatformSetting::option('posting'))
                <a class="em-btn primary" href="{{ route('employer.listings.create') }}"><flux:icon.plus class="size-4"/> Post a job</a>
            @endif
        </div>
    </div>

    @if ($setup)
        @include('employer.onboarding')
    @elseif ($restoreGuide)
        <x-portal.welcome-tour restore/>
    @endif

    @if (! $setup || $counts->sum())
        <div class="portal-metrics dashboard-metrics">
            <x-portal.metric icon="briefcase" tone="green" label="Live jobs" :value="$liveCount" :href="route('employer.listings.index', ['status' => 'live'])"/>
            @isset($newApplications)
                <x-portal.metric icon="inbox" label="New applications" :value="$newApplications" :href="route('employer.applicants.index', ['status' => 'new'])"/>
            @endisset
            @isset($scheduledCount)
                <x-portal.metric icon="calendar-days" tone="purple" label="Interviews booked" :value="$scheduledCount" :href="route('interviews.index')"/>
            @endisset
            @isset($pendingOffers)
                <x-portal.metric icon="document-text" tone="amber" label="Pending offers" :value="$pendingOffers" :href="route('offers.index', ['view' => 'pending'])"/>
            @endisset
        </div>
    @endif

    @if ($actionCenter !== null)
        <div data-live-list="action-preview">
            @include('employer.actions.list', $actionCenter)
        </div>
    @endif

    @if (! $setup || $counts->sum())
        <div class="portal-columns mb-5">
            @isset($meetings)
                <section class="portal-section">
                    <x-portal.section-title icon="calendar-days" title="Upcoming interviews"
                        :href="route('interviews.calendar.index')" action="Calendar" />
                    @forelse ($meetings as $meeting)
                        @php
                            $assigned = in_array($meeting->id, $assignedIds, true);
                            $start = $meeting->starts_at->setTimezone($meeting->timezone);
                        @endphp
                        <a class="listing-line" href="{{ route($assigned ? 'interviews.brief' : 'interviews.show', $meeting) }}">
                            <time class="iv-date shrink-0" datetime="{{ $start->toIso8601String() }}">{{ $start->format('M') }}<strong>{{ $start->format('j') }}</strong></time>
                            <div class="em-main">
                                <strong>{{ $assigned ? $meeting->listing->title : $meeting->candidateName() }}</strong>
                                <p>{{ $assigned ? 'Interviewer assignment' : $meeting->position().' · '.$meeting->companyName() }}</p>
                                <p>{{ $start->format('D, g:i A T') }} · {{ $meeting->duration }} min · {{ \App\Models\Interview::FORMATS[$meeting->format] }}</p>
                            </div>
                            <flux:icon.chevron-right class="size-4 shrink-0"/>
                        </a>
                    @empty
                        <div class="em-empty">
                            <flux:icon.calendar-days/>
                            <strong>No interviews scheduled</strong>
                            <p>Confirmed interviews and interviewer assignments will appear here.</p>
                        </div>
                    @endforelse
                    <a class="em-link block border-t border-[var(--stroke)] px-5 py-3 text-sm" href="{{ route('interviews.index') }}">View interviews and invitations →</a>
                </section>
            @endisset

            <section class="portal-section">
                <x-portal.section-title icon="heart" title="Listing health" :href="route('employer.listings.health')" action="View health" />
                @foreach ([
                    ['link', 'Broken application links', $broken, 'broken'],
                    ['clock', 'Expiring in 7 days', $expiring, 'expiring'],
                    ['exclamation-circle', 'Needs changes', $counts->get('rejected', 0), 'rejected'],
                    ['pencil-square', 'Drafts', $counts->get('draft', 0), 'draft'],
                    ['clipboard-document-check', 'In review', $counts->get('pending', 0), 'pending'],
                ] as [$icon, $label, $count, $key])
                    <a class="dashboard-queue" href="{{ route('employer.listings.health', ['filter' => $key]) }}">
                        <flux:icon :icon="$icon" class="size-5 shrink-0"/>
                        {{ $label }}
                        <strong @class(['has-work' => $count])>{{ number_format($count) }}</strong>
                        <flux:icon.chevron-right class="size-4 shrink-0"/>
                    </a>
                @endforeach
            </section>
        </div>

        <section class="em-card em-list" aria-label="Your jobs">
            <x-portal.section-title icon="briefcase" title="Recently updated jobs"
                :href="route('employer.listings.index')" :action="'All listings ('.number_format($counts->sum()).')'" />
            @include('employer.listings.rows')
        </section>
    @endif
</x-employer.layout>
