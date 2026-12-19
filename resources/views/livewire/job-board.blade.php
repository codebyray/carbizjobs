<div x-data="{ menu: false, departments: false }" @keydown.escape.window="menu = departments = false">
    <a href="#jobs" class="sr-only focus:not-sr-only">Skip to jobs</a>
    <header class="board-header">
        <div class="board-wrap board-nav">
            <a href="{{ route('home') }}" class="board-brand">
                <img src="{{ asset('images/logo.png') }}" width="300" height="43" alt="Car Business Jobs">
            </a>
            <nav aria-label="Main" :class="{ 'is-open': menu }">
                <a href="#jobs" class="current" @click="menu = false">Find jobs</a>
                <div class="relative" @click.outside="departments = false" @focusout="if (!$el.contains($event.relatedTarget)) departments = false">
                    <button type="button" @click="departments = !departments" :aria-expanded="departments">
                        Departments <flux:icon.chevron-down class="size-4"/>
                    </button>
                    <div class="department-menu" x-cloak x-show="departments">
                        @foreach($departments as $dept)
                            <a href="{{ route('jobs.index', ['department' => $dept->slug]) }}#jobs">{{ $dept->name }}</a>
                        @endforeach
                    </div>
                </div>
                <button type="button" @click="menu = false; $refs.hiring.showModal()">For employers</button>
                @guest
                    <a class="mobile-only" href="{{ route('register') }}">Create account</a>
                @endguest
            </nav>
            <div class="board-actions">
                @auth
                    <a href="{{ route(auth()->user()->dashboardRoute()) }}">Dashboard</a>
                @else
                    <a href="{{ route('login') }}">Sign in</a>
                @endauth
                <button type="button" class="board-button" @click="$refs.hiring.showModal()"><flux:icon.plus class="size-4"/> Post a job</button>
                <button type="button" class="mobile-only" aria-label="Toggle navigation" :aria-expanded="menu" @click="menu = !menu">
                    <flux:icon.bars-3 class="size-6"/>
                </button>
            </div>
        </div>
    </header>

    <main>
        <section class="board-hero" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
            <div class="board-wrap">
                <h1>Find your next <span>automotive job.</span></h1>
                <p>Explore openings at dealerships and auto shops across the U.S.</p>
                <form role="search" wire:submit="search" class="board-search" @submit="$nextTick(() => $refs.results.scrollIntoView({ behavior: 'smooth' }))">
                    <label>
                        <flux:icon.magnifying-glass/>
                        <input aria-label="Job title, keyword or company" type="search" wire:model="keywords" maxlength="100" placeholder="Job title, keyword, or company">
                    </label>
                    <label>
                        <flux:icon.map-pin/>
                        <input aria-label="City, state or ZIP code" type="search" wire:model="location" maxlength="100" placeholder="City, state, or ZIP code">
                    </label>
                    <label class="search-radius">
                        <select wire:model.live="radius" aria-label="Search radius" title="Distance from a city or ZIP code">
                            @foreach ($distances as $miles)
                                <option value="{{ $miles }}" @selected((string) $miles === $radius)>{{ $miles ? $miles.' miles' : 'Exact' }}</option>
                            @endforeach
                        </select>
                        <flux:icon.chevron-down />
                    </label>
                    <button class="board-button" type="submit">Search jobs</button>
                </form>
            </div>
        </section>

        <div id="jobs" x-ref="results" class="board-filters">
            <div class="board-wrap">
                <div class="filter-options">
                    <x-board.select field="department" label="Department" icon="squares-2x2" :options="$departments->pluck('name','slug')" />
                    <x-board.select field="type" label="Job type" icon="briefcase" :options="$types->pluck('name','slug')" />
                    <x-board.select field="workplace" label="Workplace" icon="building-office-2" :options="['onsite' => 'On-site', 'hybrid' => 'Hybrid', 'remote' => 'Remote']" />
                    <x-board.select field="posted" label="Date posted" icon="calendar-days" :options="[1 => 'Last 24 hours', 7 => 'Last 7 days', 30 => 'Last 30 days']" />
                </div>
                @if($filtered)
                    <button class="board-clear" wire:click="clearFilters">Clear all</button>
                @endif
                <label class="board-sort">
                    Sort by
                    <select wire:model.live="sort" aria-label="Sort by">
                        <option value="newest">Newest</option>
                        <option value="oldest">Oldest</option>
                    </select>
                    <flux:icon.chevron-down class="size-4"/>
                </label>
            </div>
        </div>

        <div class="board-wrap board-results">
            @php($total = $featured->count() + $direct->total() + $partners->total())
            <div aria-live="polite" class="sr-only">{{ $total }} jobs found</div>
            @if ($filtered)
                <div class="search-summary">{{ $total }} {{ Str::plural('job', $total) }} found
                    @if ($keywords !== '') for “{{ $keywords }}” @endif
                    {{ $area->summary }}
                    @if ($area->hint) <span class="block text-sm">{{ $area->hint }}</span> @endif
                </div>
            @endif

            @if ($featured->isNotEmpty())
                <section class="feature-block" aria-label="Featured jobs" x-data="featureRail" wire:key="featured-{{ implode('-', $featured->modelKeys()) }}">
                    <div class="section-head">
                        <h2><flux:icon.star variant="solid" class="size-6 text-amber-400"/> Featured jobs</h2>
                        <div class="rail-buttons" x-cloak x-show="overflow">
                            <button type="button" aria-label="Previous featured jobs" @click="slide(-1)" :disabled="first"><flux:icon.chevron-left/></button>
                            <button type="button" aria-label="Next featured jobs" @click="slide(1)" :disabled="last"><flux:icon.chevron-right/></button>
                        </div>
                    </div>
                    <div class="featured-rail" x-ref="rail" @resize.window.debounce="measure" @scroll.passive="measure">
                        @foreach ($featured as $job)
                            <x-board.job :job="$job" featured wire:key="featured-card-{{ $job->id }}" />
                        @endforeach
                    </div>
                </section>
            @endif

            @foreach (['direct' => $direct, 'partner' => $partners] as $kind => $listings)
                @if ($listings->total())
                    <section class="job-section" id="{{ $kind }}" wire:key="{{ $kind }}">
                        <div class="section-head">
                            <h2>{{ $kind === 'direct' ? 'Posted on Car Business Jobs' : 'From other job boards' }}
                                <span class="job-count">{{ number_format($listings->total()) }}</span>
                            </h2>
                        </div>
                        <div class="job-list">
                            @foreach ($listings as $job)
                                <x-board.job :job="$job" wire:key="{{ $kind }}-{{ $job->id }}" />
                            @endforeach
                        </div>
                        {{ $listings->links(data: ['scrollTo' => '#'.$kind]) }}
                    </section>
                @endif
            @endforeach
            @if ($total === 0)
                <section class="empty-board">
                    <flux:icon.magnifying-glass class="size-9"/>
                    <h2>{{ $filtered ? 'No jobs match your search' : 'No openings just yet' }}</h2>
                    @if ($filtered)
                        <p>Try a different job title or a wider location.</p>
                        <button class="board-clear" wire:click="clearFilters">Clear search and filters</button>
                    @else
                        <p>Hiring for your team? Post your first opening for free.</p>
                        <button class="board-button" @click="$refs.hiring.showModal()">For employers</button>
                    @endif
                </section>
            @endif
        </div>
    </main>

    <footer class="board-footer">
        <div class="board-wrap">
            <a href="{{ route('home') }}"><img src="{{ asset('images/logo_white.png') }}" width="210" height="30" alt="Car Business Jobs"></a>
            <a href="#jobs">Find jobs</a>
            <button @click="$refs.hiring.showModal()">For employers</button>
            @guest <a href="{{ route('register') }}">Create account</a> @endguest
            <span>© {{ now()->year }} Car Business Jobs</span>
        </div>
    </footer>
    <dialog class="board-dialog" x-ref="hiring" aria-labelledby="hiring-title" @click.self="$el.close()">
        <div>
            <button type="button" class="dismiss" aria-label="Close" @click="$refs.hiring.close()"><flux:icon.x-mark/></button>
            <h2 id="hiring-title">Hire automotive talent</h2>
            <p>Create an employer account ahead of launch. You’ll be able to list jobs free for 30 days and link directly to your application or job details page.</p>
            @guest
                <a class="board-button" href="{{ route('register', ['role' => 'employer']) }}">Create an employer account <flux:icon.arrow-right class="size-4"/></a>
                <a class="board-clear" href="{{ route('login') }}">Sign in</a>
            @else
                <p>Listing submission opens soon.</p>
                <a class="board-button" href="{{ route(auth()->user()->dashboardRoute()) }}">Go to dashboard</a>
            @endguest
        </div>
    </dialog>
</div>
