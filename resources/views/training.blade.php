<x-board.layout>
    <x-slot:head>
        <x-board.meta title="Automotive training and education" :canonical="route('training.index')" :indexable="$indexable"
            description="Find US automotive trade schools, certifications, apprenticeships and jobs with paid training or certification reimbursement."/>
    </x-slot:head>
    <main class="company-directory training">
        <section class="board-hero" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
            <div class="board-wrap">
                <h1>Automotive training &amp; education</h1>
                <p>Find a school, prepare for a certification or learn on the job.</p>
                <form class="company-search" action="{{ route('training.index') }}" role="search">
                    <label>
                        <flux:icon.magnifying-glass class="size-5"/>
                        <input type="search" aria-label="School, course or keyword" name="q" maxlength="100" placeholder="School, course or keyword" value="{{ $q }}">
                    </label>
                    <label>
                        <flux:icon.map-pin class="size-5"/>
                        <input type="search" aria-label="City, state or ZIP" name="location" maxlength="100" placeholder="City, state or ZIP" value="{{ $location }}">
                    </label>
                    <label>
                        <select name="radius" aria-label="Search radius">
                            @foreach (\App\Support\JobLocation::DISTANCES as $miles)
                                <option value="{{ $miles }}" @selected((string) $miles === $radius)>{{ $miles ? $miles.' miles' : 'Exact' }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        <select name="specialty" aria-label="Specialty">
                            <option value="">All specialties</option>
                            @foreach ($specialties as $slug => $label)
                                <option value="{{ $slug }}" @selected($specialty === $slug)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    @if ($type)<input type="hidden" name="type" value="{{ $type }}">@endif
                    <button class="board-button">Search</button>
                </form>
            </div>
        </section>

        <div class="board-wrap company-results">
            <nav class="training-types" aria-label="Training type">
                @foreach (['' => 'All training'] + $types as $slug => $label)
                    <a href="{{ route('training.index', $slug ? ['type' => $slug] + $filters : Arr::except($filters, 'type')) }}"
                        @if ($type === $slug) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
                @if ($filters)
                    <a class="board-clear" href="{{ route('training.index') }}">Clear all</a>
                @endif
            </nav>
            @if ($location !== '')
                <p class="company-area">Campuses and jobs {{ $area->summary }}. {{ $area->hint }}
                    <a class="board-clear" href="{{ route('training.index', Arr::except($filters, ['location', 'radius'])) }}">Search nationwide</a>
                </p>
            @endif

            @if ($jobs?->isNotEmpty())
                <section id="training-jobs" aria-labelledby="jobs-heading">
                    <h2 id="jobs-heading">Jobs with training <span>{{ number_format($jobs->total()) }}</span></h2>
                    <div class="company-grid">
                        @foreach ($jobs as $job)
                            <a class="regional-card training-job" href="{{ $job->publicUrl() }}">
                                <h3>{{ $job->title }} <flux:icon.arrow-right class="size-4 shrink-0"/></h3>
                                <p>{{ $job->publicCompanyName() }} · {{ $job->workplace === \App\Enums\Workplace::Remote ? 'Remote · '.implode(', ', $job->eligible_states ?: ['US']) : $job->city.', '.$job->state_code }}</p>
                                <div class="regional-tags">
                                    @if (Str::contains(strtolower($job->title), 'apprentice'))<span>Apprenticeship</span>@endif
                                    @if ($job->paid_training)<span class="regional-pay">Paid training</span>@endif
                                    @if ($job->certification_reimbursement)<span class="regional-pay">Certification reimbursement</span>@endif
                                </div>
                            </a>
                        @endforeach
                    </div>
                    {{ $jobs->links('pagination::tailwind') }}
                </section>
            @endif

            @if ($programs->isNotEmpty())
                <section aria-labelledby="programs-heading">
                    <h2 id="programs-heading">Programs and resources <span>{{ $programs->count() }}</span></h2>
                    <p class="company-area">Check availability, costs and requirements with each provider.</p>
                    <div class="company-grid">
                        @foreach ($programs as $program)
                            @php
                                $kind = $type ?: $program['types'][0];
                                [$badge, $icon] = match ($kind) {
                                    'school' => ['Trade school', 'academic-cap'],
                                    'certification' => ['Course or certification', 'book-open'],
                                    'apprenticeship' => ['Apprenticeship', 'wrench-screwdriver'],
                                    'sponsored' => ['Employer-sponsored', 'briefcase'],
                                };
                            @endphp
                            <article class="regional-card training-program">
                                <header>
                                    <span class="career-icon"><flux:icon :icon="$icon" class="size-6"/></span>
                                    <div>
                                        <span class="career-level">{{ $badge }}</span>
                                        <h3>{{ $program['provider'] }}</h3>
                                    </div>
                                </header>
                                <h4>{{ $program['title'] }}</h4>
                                <p>{{ $program['summary'] }}</p>
                                <footer>
                                    @if (isset($program['campus']))
                                        <span><flux:icon.map-pin class="size-4"/>{{ $program['campus'][0] }}, {{ $program['campus'][1] }}</span>
                                    @else
                                        <span><flux:icon.globe-alt class="size-4"/>{{ $program['format'] }}</span>
                                    @endif
                                    <a href="{{ $program['url'] }}" target="_blank" rel="noopener noreferrer"
                                        aria-label="Visit {{ $program['provider'] }} for {{ $program['title'] }} (opens in a new tab)">
                                        Visit site <flux:icon.arrow-up-right class="size-4"/>
                                    </a>
                                </footer>
                            </article>
                        @endforeach
                    </div>
                </section>
            @elseif (! $jobs?->isNotEmpty())
                <section class="company-empty">
                    <flux:icon.academic-cap class="size-9"/>
                    <h2>No matching training opportunities</h2>
                    <p>Try a different specialty, a wider radius or a shorter search.</p>
                    <a class="board-button" href="{{ route('training.index') }}">Browse all training</a>
                </section>
            @endif
            <a class="regional-row w-fit mt-5" href="{{ \App\Support\CareerPaths::forCategory($specialty) ?? route('careers.index') }}">
                Explore career paths <flux:icon.arrow-right class="size-4"/>
            </a>
        </div>
    </main>
</x-board.layout>
