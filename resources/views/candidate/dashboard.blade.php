<x-employer.layout title="Candidate dashboard">
    <div data-announcement-preview>@include('announcements.dashboard')</div>
    <section class="candidate-search" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
        <div class="candidate-welcome">
            <h1>Welcome, {{ Str::before($user->name, ' ') }}</h1>
            <div class="candidate-shortcuts">
                @can('applications.own.view')
                    <a href="{{ route('candidate.applications.board') }}"><flux:icon.view-columns class="size-4"/> Job workspace</a>
                    <a href="{{ route('candidate.insights.index') }}"><flux:icon.chart-bar class="size-4"/> Search insights</a>
                @endcan
                @can('profile.own.view')
                    <a href="{{ route('candidate.resumes.index') }}"><flux:icon.document-text class="size-4"/> My resumes</a>
                @endcan
            </div>
        </div>
        @php($remember = $recommendations && ($user->recommendation_preferences['use_history'] ?? false))
        <form class="portal-filter" action="{{ route($remember ? 'candidate.recommendations.search' : 'jobs.index') }}" method="{{ $remember ? 'POST' : 'GET' }}" role="search">
            @if ($remember) @csrf @endif
            <label>
                <flux:icon.magnifying-glass class="size-5"/>
                <input name="q" type="search" maxlength="100" placeholder="Title or keyword" aria-label="Job title or keyword">
            </label>
            <label>
                <flux:icon.map-pin class="size-5"/>
                <input name="location" maxlength="100" placeholder="City, state or ZIP" aria-label="City, state or ZIP">
            </label>
            <select name="radius" aria-label="Search radius">
                @foreach (\App\Support\JobLocation::JOB_DISTANCES as $miles)
                    <option value="{{ $miles }}" @selected((string) $miles === \App\Support\JobLocation::DEFAULT_MILES)>{{ \App\Support\JobLocation::radiusLabel($miles, 'Exact location') }}</option>
                @endforeach
            </select>
            <button class="em-btn primary" type="submit">Find jobs <flux:icon.arrow-right class="size-4"/></button>
        </form>
    </section>
    <div @isset($activity['actionCenter']) data-live-list="candidate-preview" @endisset>
        @include('candidate.dashboard-activity', $activity)
    </div>
    @if ($setup?->next)
        @if ($user->onboarding_dismissed_at)
            <div class="mb-5"><x-portal.welcome-tour restore/></div>
        @else
            <x-portal.profile-progress :progress="$setup"/>
        @endif
    @endif
    <div class="portal-columns">
        @if ($preview?->isNotEmpty())
            <section class="portal-section col-span-full">
                <x-portal.section-title icon="sparkles" :title="$recommendations->personalized ? 'Recommended for you' : 'Latest openings'"
                    :href="route($recommendations->personalized ? 'candidate.recommendations.index' : 'candidate.recommendations.preferences')" :action="$recommendations->personalized ? 'View all' : 'Personalize'"/>
                <div class="recommendation-preview">
                    @foreach ($preview as $job)
                        @include('candidate.recommended-job', ['compact' => true])
                    @endforeach
                </div>
            </section>
        @endif
        @can('jobs.saved.view')
            <section class="portal-section">
                <x-portal.section-title icon="bookmark" title="Recently saved" :href="route('candidate.saved')" action="All saved jobs"/>
                @include('candidate.saved-list', ['compact' => true])
            </section>
        @endcan
        @can('job-alerts.own.view')
            <section class="portal-section">
                <x-portal.section-title icon="envelope" title="Job alerts" :href="route('candidate.alerts.index')" action="Manage alerts"/>
                @include('candidate.alert-list', ['compact' => true])
            </section>
        @endcan
        @can('profile.own.view')
            <section class="portal-section">
                <x-portal.section-title icon="flag" title="Career development" :href="route('candidate.development.index')" action="View my plan"/>
                <div class="development-row">
                    @if ($nextGoal)
                        <strong>{{ $nextGoal->title }}</strong>
                        <p>{{ $nextGoal->milestones ? $nextGoal->done().' of '.count($nextGoal->milestones).' milestones completed' : 'Active goal' }}
                            @if ($nextGoal->target_on) · Target {{ $nextGoal->target_on->format('M j, Y') }} @endif
                        </p>
                    @else
                        <p>Set a career goal, log your training and track certification renewals.</p>
                    @endif
                    <a class="em-link mt-3 inline-block" href="{{ route('candidate.profile.edit') }}">Edit professional profile →</a>
                </div>
            </section>
        @endcan
        @can('job-alerts.own.view')
            <section class="portal-section">
                <x-portal.section-title icon="heart" title="Employers you follow" :href="route('candidate.following.index')" action="Manage"/>
                @include('candidate.follow-list', ['compact' => true])
            </section>
        @endcan
    </div>
</x-employer.layout>
