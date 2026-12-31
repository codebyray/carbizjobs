<x-employer.layout title="Candidate dashboard">
    <section class="candidate-search" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
        <h1>Welcome, {{ Str::before($user->name, ' ') }}</h1>
        <p>Search automotive jobs at dealerships and repair shops across the US.</p>
        @php($remember = $recommendations && ($user->recommendation_preferences['use_history'] ?? false))
        <form class="portal-filter" action="{{ route($remember ? 'candidate.recommendations.search' : 'jobs.index') }}" method="{{ $remember ? 'POST' : 'GET' }}" role="search">
            @if ($remember) @csrf @endif
            <label>
                <flux:icon.magnifying-glass class="size-5"/>
                <input name="q" type="search" maxlength="100" placeholder="Job title or keyword" aria-label="Job title or keyword">
            </label>
            <label>
                <flux:icon.map-pin class="size-5"/>
                <input name="location" maxlength="100" placeholder="City, state or ZIP" aria-label="City, state or ZIP">
            </label>
            <select name="radius" aria-label="Search radius">
                @foreach (\App\Support\JobLocation::DISTANCES as $miles)
                    <option value="{{ $miles }}" @selected((string) $miles === \App\Support\JobLocation::DEFAULT_MILES)>{{ $miles ? $miles.' miles' : 'Exact location' }}</option>
                @endforeach
            </select>
            <button class="em-btn primary" type="submit">Find jobs <flux:icon.arrow-right class="size-4"/></button>
        </form>
    </section>
    @if ($setup?->next)
        @if ($user->onboarding_dismissed_at)
            <x-portal.welcome-tour restore/>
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
        @can('profile.own.view')
            <section class="portal-section col-span-full">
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
                </div>
            </section>
        @endcan
        @can('jobs.saved.view')
            <section class="portal-section">
                <x-portal.section-title icon="bookmark" title="Recently saved" :href="route('candidate.saved')" action="All saved jobs"/>
                @include('candidate.saved-list', ['compact' => true])
            </section>
        @endcan
        @can('applications.own.view')
            @if ($followUps->isNotEmpty())
                <section class="portal-section col-span-full order-first">
                    <x-portal.section-title icon="calendar-days" title="Application follow-ups" :href="route('candidate.applications.index')" action="View tracker"/>
                    @include('candidate.application-list', ['applications' => $followUps, 'today' => now(App\Models\JobApplication::TIMEZONE)->toDateString()])
                </section>
            @endif
        @endcan
        @can('job-alerts.own.view')
            <section class="portal-section">
                <x-portal.section-title icon="envelope" title="Job alerts" :href="route('candidate.alerts.index')" action="Manage alerts"/>
                @include('candidate.alert-list', ['compact' => true])
            </section>
            <section class="portal-section col-span-full">
                <x-portal.section-title icon="heart" title="Employers you follow" :href="route('candidate.following.index')" action="Manage"/>
                @include('candidate.follow-list', ['compact' => true])
            </section>
        @endcan
    </div>
</x-employer.layout>
