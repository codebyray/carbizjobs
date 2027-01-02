@php($savedCompanies = \App\Models\SavedEmployer::savedIds(auth()->user(), $companies->pluck('id')->all()))
<x-board.layout>
    <x-slot:head>
        <x-board.meta :title="'Automotive companies hiring now'.($companies->currentPage() > 1 ? ' · Page '.$companies->currentPage() : '')"
            description="Find automotive employers hiring across the US. Search by company, job title, location or business type and explore current openings."
            :canonical="$canonical" :indexable="$indexable"/>
    </x-slot:head>

    <main class="company-directory">
        <section class="board-hero" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
            <div class="board-wrap">
                <h1>Companies hiring now</h1>
                <p>Explore open positions and compare up to four employers side by side.</p>
                <form id="company-search" action="{{ route('companies.index') }}" method="GET" role="search" class="company-search">
                    <label>
                        <flux:icon.magnifying-glass class="size-5"/>
                        <input type="search" name="q" maxlength="100" aria-label="Company or job title" placeholder="Company or job title" value="{{ $search }}">
                    </label>
                    <label>
                        <flux:icon.map-pin class="size-5"/>
                        <input type="search" name="location" maxlength="100" aria-label="Job city, state or ZIP code" placeholder="City, state or ZIP" value="{{ $location }}">
                    </label>
                    <label>
                        <select name="radius" aria-label="Search radius">
                            @foreach (\App\Support\JobLocation::DISTANCES as $miles)
                                <option value="{{ $miles }}" @selected((string) $miles === $radius)>{{ $miles ? $miles.' miles' : 'Exact' }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        <select name="type" aria-label="Business type">
                            <option value="">All business types</option>
                            @foreach (\App\Enums\BusinessType::cases() as $option)
                                <option value="{{ $option->value }}" @selected($type === $option)>{{ $option->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="board-button">Search</button>
                </form>
            </div>
        </section>

        <section id="results" class="board-wrap company-results" aria-labelledby="company-results-heading">
            @include('company-discovery')
            <div class="company-results-bar">
                <h2 id="company-results-heading">{{ number_format($companies->total()) }} {{ Str::plural('company', $companies->total()) }}</h2>
                @if ($filters)
                    <a class="board-clear" href="{{ route('companies.index') }}">Clear all</a>
                @endif
                <label>Sort by
                    <select name="sort" form="company-search" onchange="this.form.requestSubmit()">
                        <option value="name" @selected($sort === 'name')>Company name</option>
                        <option value="openings" @selected($sort === 'openings')>Most openings</option>
                        <option value="newest" @selected($sort === 'newest')>Newest jobs</option>
                        <option value="rating" @selected($sort === 'rating')>Highest hiring rating</option>
                    </select>
                </label>
                <noscript><button type="submit" form="company-search" class="board-clear">Apply sort</button></noscript>
            </div>
            @if ($location !== '')
                <p class="company-area">Openings {{ $area->summary }}. {{ $area->hint }}</p>
            @endif
            @if ($companies->isEmpty())
                <div class="company-empty">
                    <flux:icon.building-office class="size-9"/>
                    @if ($filters)
                        <h3>No matching companies</h3>
                        <p>Remove a filter, try another job title or widen your search radius.</p>
                        <a class="board-button" href="{{ route('companies.index') }}">Browse all companies</a>
                    @else
                        <h3>No companies hiring here yet</h3>
                        <p>Companies appear here when they post an opening under their own name.</p>
                        <a class="board-button" href="{{ route('jobs.index') }}">Browse all jobs</a>
                    @endif
                </div>
            @else
                <div class="company-grid">
                    @foreach ($companies as $company)
                        <article class="company-card" id="company-{{ $company->id }}">
                            <div class="follow-heading">
                                <a class="company-identity" href="{{ $company->publicUrl() }}?via=directory">
                                    <x-employer.logo :company="$company"/>
                                    <div>
                                        <h3>{{ $company->name }}</h3>
                                        @if ($company->is_business_verified)<x-business-badge/>@endif
                                        @if ($company->is_founding)<x-founding-badge/>@endif
                                        @if ($company->business_type)<p>{{ $company->business_type->label() }}</p>@endif
                                    </div>
                                </a>
                                <x-board.follow :company="$company" from="directory" :filters="$filters + ['page' => $companies->currentPage()]"/>
                            </div>
                            @isset($reputations[$company->id])
                                @php($score = $reputations[$company->id]['categories']['overall'])
                                <a class="hiring-rating-link" href="{{ $company->publicUrl() }}?via=directory#hiring-ratings">
                                    <flux:icon.star variant="solid" class="size-4 text-amber-500"/>
                                    <strong>{{ number_format($score['average'], 1) }}/5</strong> · {{ number_format($score['count']) }} hiring ratings
                                </a>
                                @if (isset($filters['interview'], $reputations[$company->id]['categories']['interview']))
                                    <p class="company-interview">Interview experience · {{ number_format($reputations[$company->id]['categories']['interview']['average'], 1) }}/5</p>
                                @endif
                            @endisset
                            @if ($discovery->filtersWorkplace())
                                <a class="company-site-match" href="{{ $company->publicUrl() }}?via=directory&amp;workplace=1#facilities{{ $company->matching_branch ? '-'.$company->matching_branch['position'] : '' }}">
                                    <flux:icon.wrench-screwdriver class="size-4"/>
                                    <span>Workplace match · {{ $company->matching_branch['name'] ?? 'Main workplace' }}</span>
                                </a>
                            @endif
                            <ul>
                                @foreach ($company->publicOpenings as $job)
                                    <li>
                                        <a data-impression="directory:{{ $job->id }}" href="{{ $job->publicUrl('directory') }}">
                                            <div>
                                                <strong>{{ $job->title }}</strong>
                                                <span><flux:icon.map-pin class="size-4"/>{{ $job->workplace === \App\Enums\Workplace::Remote ? 'Remote · '.implode(', ', $job->eligible_states ?: ['US']) : $job->city.', '.$job->state_code }}</span>
                                            </div>
                                            <flux:icon.chevron-right class="size-4"/>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                            <footer>
                                <span>{{ $company->openings }} {{ $search !== '' || $location !== '' || $discovery->filtersJobs() ? 'matching' : 'open' }} {{ Str::plural('job', $company->openings) }}</span>
                                <x-board.save-employer :company="$company" from="directory" :filters="$filters + ['page' => $companies->currentPage()]" :saved="in_array($company->id, $savedCompanies)"/>
                                <x-board.company-compare-button :company="$company"/>
                                <a href="{{ $company->publicUrl() }}?via=directory" aria-label="View profile for {{ $company->name }}">View profile <flux:icon.arrow-right class="size-4"/></a>
                            </footer>
                        </article>
                    @endforeach
                </div>
                {{ $companies->links('pagination::tailwind') }}
            @endif
        </section>
    </main>
</x-board.layout>
