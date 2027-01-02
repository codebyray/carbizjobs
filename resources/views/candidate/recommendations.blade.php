<x-employer.layout title="Recommended jobs">
    <div class="em-heading">
        <div>
            <h1>{{ $feed->personalized ? 'Recommended for you' : 'Latest openings' }}</h1>
            @if ($feed->personalized)
                <p>Ranked by your preferences and activity. Jobs you’ve saved or tracked are left out.</p>
            @else
                <p>Set preferences, save a job or follow an employer to personalize this list.</p>
            @endif
        </div>
        <div class="em-row">
            <a class="em-btn" href="{{ route('candidate.employers.index') }}"><flux:icon.building-office class="size-5"/> Employer matches</a>
            <a class="em-btn" href="{{ route('candidate.skills-gap') }}"><flux:icon.arrow-trending-up class="size-5"/> Skills gap</a>
            <a class="em-btn primary" href="{{ route('candidate.recommendations.preferences') }}">
                <flux:icon.adjustments-horizontal class="size-5"/> Job preferences
            </a>
        </div>
    </div>
    @if ($feed->earlyCareer())
        <section class="em-card em-fields mb-5">
            <div class="em-row justify-between">
                <div>
                    <h2>Early career matches</h2>
                    <p>Your training goals and preferred schedule help rank opportunities. Check requirements with the employer.</p>
                </div>
                <div class="em-row">
                    @can('profile.own.update')
                        <a class="em-btn compact" href="{{ route('candidate.profile.edit') }}#early-career">Edit goals</a>
                    @endcan
                    <a class="em-btn compact primary" href="{{ route('apprenticeships.index') }}">Browse training jobs</a>
                </div>
            </div>
        </section>
    @endif
    @if ($feed->area->summary || !empty($preferences['categories']) || !empty($preferences['workplace']))
        <div class="recommendation-filters">
            @if ($feed->area->summary)<span>Jobs {{ $feed->area->summary }}</span>@endif
            @if (!empty($preferences['workplace']))<span>{{ $facets->options['workplace'][$preferences['workplace']] }}</span>@endif
            @foreach ($preferences['categories'] ?? [] as $slug)
                <span>{{ $facets->options['category'][$slug] ?? $slug }}</span>
            @endforeach
        </div>
        @if ($feed->area->hint)<p class="mb-4">{{ $feed->area->hint }}</p>@endif
    @endif
    @if (session('dismissed'))
        <form class="message" method="POST" action="{{ route('candidate.recommendations.dismiss', session('dismissed')) }}">
            @csrf @method('DELETE')
            <span role="status">Job hidden from recommendations.</span>
            <button class="em-btn compact">Undo</button>
        </form>
    @endif
    @foreach (['Direct listings' => $direct, 'Partner listings' => $partners] as $title => $jobs)
        @if ($jobs->isNotEmpty())
            <section class="portal-section mb-6">
                <header class="portal-section-title">
                    <h2>
                        <flux:icon :icon="$loop->first ? 'briefcase' : 'globe-alt'" class="size-5"/>
                        {{ $title }}
                    </h2>
                    <span class="em-badge">{{ $jobs->count() }}</span>
                </header>
                @foreach ($jobs as $job)
                    @include('candidate.recommended-job', ['compact' => false])
                @endforeach
            </section>
        @endif
    @endforeach
    @if ($direct->isEmpty() && $partners->isEmpty())
        <section class="em-card em-empty">
            <flux:icon.magnifying-glass class="size-8"/>
            <h2>No new matches right now</h2>
            <p>Try a wider radius, change your preferences or check back as new jobs are posted.</p>
            <a class="em-link" href="{{ route('jobs.index') }}">Browse all jobs →</a>
        </section>
    @endif
</x-employer.layout>
