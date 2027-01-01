<div x-data="{ showFilters: false }">
    <a href="#results" class="sr-only focus:not-sr-only">Skip to jobs</a>

    @php
        $total = $featured->count() + $direct->total() + $partners->total();
        $labels = ['department' => 'Department', 'type' => 'Employment type', 'workplace' => 'Workplace',
            'states' => 'States', 'category' => 'Category', 'pay' => 'Pay', 'posted' => 'Date posted'];
        if ($allJobs) {
            $labels = ['states' => 'States'] + $labels;
        }
    @endphp

    <x-board.header :departments="$facets->options['department']" :board-query="$boardQuery"
        :counts="$filtered ? null : ['departments' => $facets->counts['department'], 'total' => $total]"/>

    <main>
        @unless ($allJobs)
            <section class="board-hero" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
                <div class="board-wrap">
                    <h1>Find your next <span>automotive job.</span></h1>
                    <p>Explore openings at dealerships and auto shops across the U.S.</p>
                    <x-board.search :distances="$distances" :radius="$radius"/>
                    @guest
                        @php $modes = \App\Models\PlatformSetting::registrationModes(); @endphp
                        <div class="board-join">
                            <a href="{{ route('for-candidates') }}">
                                <flux:icon.user-circle class="size-5"/> {{ $modes['candidate'] === 'open' ? 'Free candidate account' : 'Candidate benefits' }} <flux:icon.arrow-right class="size-4"/>
                            </a>
                            <a href="{{ route('employers') }}">
                                <flux:icon.briefcase class="size-5"/> {{ $modes['employer'] === 'open' && \App\Models\PlatformSetting::option('posting') ? 'Post jobs for free' : 'Employer tools' }} <flux:icon.arrow-right class="size-4"/>
                            </a>
                        </div>
                    @endguest
                </div>
            </section>
        @else
            @if ($breadcrumbs)
                <nav class="board-wrap board-breadcrumbs" aria-label="Breadcrumb">
                    @foreach ($breadcrumbs as $crumb)
                        @if ($loop->last)
                            <span aria-current="page">{{ $crumb['name'] }}</span>
                        @else
                            <a href="{{ $crumb['item'] }}">{{ $crumb['name'] }}</a>
                            <flux:icon.chevron-right class="size-3"/>
                        @endif
                    @endforeach
                </nav>
            @endif
            <div class="board-wrap all-heading">
                <h1>{{ $landingFilter ? Arr::first($facets->selected[$landingFilter]) : 'All' }} jobs <span class="job-count">{{ number_format($total) }}</span></h1>
                <button type="button" class="mobile-filters" @click="showFilters = !showFilters" :aria-expanded="showFilters">
                    <flux:icon.adjustments-horizontal class="size-4"/> Filters
                </button>
                <x-board.sort :area="$area"/>
            </div>
        @endunless

        <div @class(['board-wrap all-layout' => $allJobs])>
            <aside id="jobs" aria-label="Job filters" class="{{ $allJobs ? 'filter-panel' : 'board-filters' }}" :class="{ 'expanded': showFilters }">
                <div class="{{ $allJobs ? 'panel-controls' : 'board-wrap' }}">
                    @if ($allJobs)
                        <div class="panel-title">
                            <h2>Filters</h2>
                            @if ($filtered)<button class="board-clear" wire:click="clearFilters">Clear all</button>@endif
                        </div>
                        <x-board.search :distances="$distances" :radius="$radius" sidebar/>
                    @else
                        <span class="filter-prefix">Filter by</span>
                    @endif
                    <div class="filter-options">
                        @foreach ($labels as $field => $label)
                            <x-board.select :field="$field" :label="$label" :facets="$facets" :sidebar="$allJobs"/>
                        @endforeach
                    </div>
                    <x-board.advanced-filters :facets="$facets"/>
                    @if (!$allJobs)
                        <x-board.sort :area="$area"/>
                    @else
                        <button type="button" class="board-button mobile-filters" @click="showFilters = false; $nextTick(() => $refs.results.scrollIntoView())">
                            Show {{ $total }} {{ Str::plural('job', $total) }}
                        </button>
                    @endif
                </div>
            </aside>

            <div id="results" @class(['board-results', 'board-wrap' => !$allJobs]) x-ref="results">
                <div aria-live="polite" class="sr-only">{{ $total }} {{ Str::plural('job', $total) }} found</div>
                @if ($filtered)
                    <div class="search-summary">
                        <strong>{{ $total }} {{ Str::plural('job', $total) }} found</strong>
                        @if ($keywords !== '')
                            <button wire:click="removeFilter('keywords')" aria-label="Remove keyword {{ $keywords }}">“{{ $keywords }}” <flux:icon.x-mark/></button>
                        @endif
                        @if ($location !== '')
                            <button wire:click="removeFilter('location')" aria-label="Remove location {{ $location }}">{{ $area->summary }} <flux:icon.x-mark/></button>
                        @endif
                        @foreach ($facets->selected as $field => $selections)
                            @foreach ($selections as $value => $label)
                                <button wire:key="remove-{{ $field }}-{{ $value }}" wire:click="removeFilter('{{ $field }}', '{{ $value }}')" aria-label="Remove {{ $label }}">
                                    {{ $label }} <flux:icon.x-mark/>
                                </button>
                            @endforeach
                        @endforeach
                        <button class="board-clear" wire:click="clearFilters">Clear all</button>
                        @if ($area->hint) <span class="w-full text-sm">{{ $area->hint }}</span> @endif
                    </div>
                @endif
                @if (auth()->guest() || auth()->user()->can('candidate-portal'))
                    <div class="board-candidate">
                        @if (auth()->guest() || auth()->user()->can(['job-alerts.own.view','job-alerts.own.create']))
                            <a href="{{ route('candidate.alerts.create', Arr::except($boardQuery,'sort')) }}">
                                <flux:icon.bell class="size-5"/> Get alerts for this search
                            </a>
                        @endif
                        @php
                            $salaryRole = array_key_first($facets->selected['category']);
                            $salaryState = count($facets->selected['states']) === 1 ? Str::slug(Arr::first($facets->selected['states'])) : null;
                        @endphp
                        <a class="salary-link" href="{{ $salaryRole ? route('salaries.show', array_filter([$salaryRole, $salaryState])) : route('salaries.index') }}">
                            <flux:icon.chart-bar class="size-5"/> Salary guide
                        </a>
                        <a href="{{ App\Support\CareerPaths::forBoard($salaryRole, $landingFilter === 'department' ? $department : null, $facets->options['category']) }}">
                            <flux:icon.map class="size-5"/> Career paths
                        </a>
                        <a href="{{ route('training.index', ['specialty' => $salaryRole] + Arr::only($boardQuery, ['location', 'radius'])) }}">
                            <flux:icon.academic-cap class="size-5"/> Training
                        </a>
                        <a href="{{ route('apprenticeships.index', Arr::only($boardQuery, ['location', 'radius'])) }}">
                            <flux:icon.wrench-screwdriver class="size-5"/> Apprenticeships
                        </a>
                        @can('jobs.saved.view')
                            <a href="{{ route('candidate.saved') }}"><flux:icon.bookmark class="size-5"/> Saved jobs</a>
                        @endcan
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
                            @if ($kind === 'partner')
                                <p class="mb-4 text-sm text-slate-600">These openings come from external sources. Follow the link in each listing to check details and apply.</p>
                            @endif
                            <div class="job-list">
                                @foreach ($listings as $job)
                                    <x-board.job :job="$job" wire:key="{{ $kind }}-{{ $job->id }}" />
                                @endforeach
                            </div>
                            {{ $listings->onEachSide(1)->links(data: ['scrollTo' => '#'.$kind]) }}
                        </section>
                    @endif
                @endforeach
                @foreach ($liveProviders as $provider)
                    <section class="job-section" wire:key="live-{{ $provider->id }}-{{ md5(json_encode($boardQuery)) }}"
                        x-data="{ busy:false, result:null }">
                        <h2 class="text-xl font-bold">More openings from {{ $provider->name }}</h2>
                        <p class="my-3 text-sm">Search this partner using your keywords, location and radius. Other board filters do not apply.</p>
                        @if ($provider->isAffiliate())<p class="mb-3 text-sm">Sponsored results. We may earn a referral fee for clicks or applications.</p>@endif
                        <button type="button" class="board-button" :disabled="busy"
                            @click="busy=true; result=null; try { result=await $wire.searchPartner(@js($provider->slug)) } catch { result={error:'Search unavailable.'} } finally { busy=false }
                                if (result?.error) $dispatch('board-toast', { message: result.error, error: true })"
                            x-text="busy ? 'Searching…' : 'Search partner jobs'">Search partner jobs</button>
                        <div aria-live="polite" class="mt-3">
                            <p x-text="result?.jobs?.length === 0 ? 'No additional results.' : ''"></p>
                            <template x-for="item in result?.jobs || []" :key="item.ticket">
                                <form method="POST" target="_blank" rel="noopener noreferrer" action="{{ route('jobs.live.out',$provider->slug) }}" class="my-3 rounded-xl border border-slate-200 bg-white p-5">
                                    @csrf
                                    <input type="hidden" name="ticket" :value="item.ticket">
                                    <button type="submit" class="job-title" x-text="item.title"></button>
                                    <p><span x-text="item.employer"></span> · <span x-text="item.location"></span> · via {{ $provider->name }}</p>
                                </form>
                            </template>
                        </div>
                    </section>
                @endforeach
                @if ($total === 0)
                    <section class="empty-board">
                        <flux:icon.magnifying-glass class="size-9"/>
                        <h2>{{ $filtered ? 'No jobs match your search' : 'No openings just yet' }}</h2>
                        @if ($filtered)
                            <p>{{ array_filter($facets->advanced()) ? 'Try removing a filter. Jobs with missing details won’t match that requirement.' : 'Try a different job title or a wider location.' }}</p>
                            <button class="board-clear" wire:click="clearFilters">Clear search and filters</button>
                        @else
                            <p>Hiring for your team? Post your first opening for free.</p>
                            <a class="board-button" href="{{ route('employers') }}">For Employers</a>
                        @endif
                    </section>
                @endif
            </div>
        </div>
    </main>

    <x-board.footer :board-query="$boardQuery"/>
</div>
