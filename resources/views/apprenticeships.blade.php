<x-board.layout>
    <x-slot:head>
        <x-board.meta title="Automotive apprenticeships and trainee jobs" :canonical="route('apprenticeships.index')" :indexable="$indexable"
            description="Explore automotive apprenticeships, trainee positions and jobs with paid training. Compare starting pay, mentorship, tools and certification support."/>
    </x-slot:head>
    <main class="company-directory training">
        <section class="board-hero" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
            <div class="board-wrap">
                <h1>Apprenticeships &amp; trainee jobs</h1>
                <p>Learn on the job at a dealership or repair shop. Compare starting pay, training and where each role could lead.</p>
                <form class="company-search" action="{{ route('apprenticeships.index') }}" role="search">
                    <label>
                        <flux:icon.magnifying-glass class="size-5"/>
                        <input type="search" aria-label="Job title, keyword or company" name="q" maxlength="100" placeholder="Job title, keyword or company" value="{{ $q }}">
                    </label>
                    <label>
                        <flux:icon.map-pin class="size-5"/>
                        <input type="search" aria-label="City, state or ZIP" name="location" maxlength="100" placeholder="City, state or ZIP" value="{{ $location }}">
                    </label>
                    <label>
                        <select name="radius" aria-label="Search radius">
                            @foreach (\App\Support\JobLocation::JOB_DISTANCES as $miles)
                                <option value="{{ $miles }}" @selected((string) $miles === $radius)>{{ \App\Support\JobLocation::radiusLabel($miles) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        <select name="program" aria-label="Training program">
                            <option value="">All training jobs</option>
                            @foreach (\App\Support\AutomotiveDetails::PROGRAMS as $slug => $label)
                                <option value="{{ $slug }}" @selected($program === $slug)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    @foreach (Arr::only($filters, ['experience', 'benefits']) as $key => $value)
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endforeach
                    <button class="board-button">Search</button>
                </form>
            </div>
        </section>

        <div class="board-wrap company-results">
            <nav class="training-types" aria-label="Filter training jobs">
                @foreach ($toggles as [$label, $active, $changes])
                    <a class="inline-flex items-center gap-1.5" href="{{ route('apprenticeships.index', $changes + $filters) }}"
                        @if ($active) aria-current="true" aria-label="Remove {{ $label }}" @endif>
                        @if ($active)<flux:icon.check class="size-4"/>@endif{{ $label }}
                    </a>
                @endforeach
                @if ($filters)<a class="board-clear" href="{{ route('apprenticeships.index') }}">Clear all</a>@endif
            </nav>
            <section id="training-jobs" aria-labelledby="jobs-heading">
                <h2 id="jobs-heading">Training opportunities <span>{{ number_format($jobs->total()) }}</span></h2>
                @if ($location !== '')<p class="company-area">Jobs {{ $area->summary }}. {{ $area->hint }}</p>@endif
                @if ($jobs->isNotEmpty())
                    <div class="company-grid">
                        @foreach ($jobs as $job)
                            <x-board.training-job :job="$job" detailed/>
                        @endforeach
                    </div>
                    {{ $jobs->links('pagination::tailwind') }}
                @else
                    <div class="company-empty">
                        <flux:icon.academic-cap class="size-9"/>
                        <h3>{{ $filters ? 'No training jobs match your search' : 'No training jobs are open right now' }}</h3>
                        @if ($filters)
                            <p>Try a wider area or remove a filter.</p>
                            <a class="board-button" href="{{ route('apprenticeships.index') }}">Show all training jobs</a>
                        @else
                            <p>Explore other openings that welcome first-time applicants.</p>
                            <a class="board-button" href="{{ route('jobs.index', ['experience' => '0']) }}">Find jobs with no experience required</a>
                        @endif
                    </div>
                @endif
            </section>
            @if (auth()->user()?->can(['candidate-portal','job-alerts.own.view','job-alerts.own.create']))
                <div class="em-row mb-5 flex flex-wrap gap-3">
                    <a class="board-button" href="{{ route('candidate.alerts.create', ['program'=>$filters['program'] ?? 'apprenticeship'] + $filters) }}">
                        <flux:icon.bell class="size-4"/> {{ ($filters['program'] ?? '') === 'trainee' ? 'Get trainee job alerts' : 'Get apprenticeship alerts' }}
                    </a>
                    <a class="regional-row" href="{{ route('candidate.recommendations.index') }}">Recommended jobs <flux:icon.arrow-right class="size-4"/></a>
                </div>
            @endif
            @can('profile.own.update')
                @if (auth()->user()->can('candidate-portal'))
                    <div class="regional-card mb-5 flex flex-wrap items-center justify-between gap-4">
                        <div>
                            <h3>Show employers what you’ve practiced</h3>
                            <p>Add hands-on skills, training and availability to your career profile.</p>
                        </div>
                        <a class="board-button" href="{{ route('candidate.profile.edit') }}#early-career">Edit early career details</a>
                    </div>
                @endif
            @endcan
            <div class="regional-card">
                <h3>Choosing a training opportunity</h3>
                <p>Employers describe their own programs. Ask how training hours are paid, who provides tools and what it takes to advance. Confirm registered apprenticeship status directly with the employer.</p>
                <a class="regional-row" href="{{ route('schools.index') }}">Find verified schools and campus events <flux:icon.arrow-right class="size-4"/></a>
                <a class="regional-row" href="{{ route('training.index', Arr::only($filters, ['location', 'radius'])) }}">
                    Browse training and certification courses <flux:icon.arrow-right class="size-4 shrink-0"/>
                </a>
            </div>
        </div>
    </main>
</x-board.layout>
