<x-employer.layout title="Search intelligence">
    <div class="analytics platform-analytics search-intelligence">
        @include('admin.analytics-header', ['heading' => 'Search intelligence'])
        <div x-data="platformChart(@js($metrics), @js($dates), false)">
            <div class="analytics-metrics" role="group" aria-label="Search outcomes">
                @foreach ($metrics as $key => $metric)
                    <button type="button" aria-controls="search-trends" :aria-pressed="selected === '{{ $key }}'" @click="select('{{ $key }}')">
                        <span><flux:icon :icon="$metric['icon']" class="size-5"/> {{ $metric['label'] }}</span>
                        <div class="demand-value">
                            <strong>{{ number_format($metric['total']) }}</strong>
                            @if ($key !== 'searches' && $metrics['searches']['total'])
                                <small>{{ number_format(100 * $metric['total'] / $metrics['searches']['total'], 1) }}%<span class="sr-only"> of searches</span></small>
                            @endif
                        </div>
                        <small>@include('admin.analytics-change', ['reverse' => in_array($key, ['no_results', 'limited'])]) vs prior {{ $days }} days</small>
                    </button>
                @endforeach
            </div>
            <div class="analytics-panels">
                <section class="portal-section" id="search-trends">
                    <header class="portal-section-title">
                        <h2><flux:icon.chart-bar class="size-5"/> <span x-text="metric.label + ' by day'">Searches by day</span></h2>
                        <span class="platform-context" x-text="caption">Period totals</span>
                    </header>
                    @include('admin.analytics-chart', ['split' => false, 'emptyMessage' => 'No searches in this group for either period'])
                </section>
                <section class="portal-section search-markets">
                    <header class="portal-section-title">
                        <h2><flux:icon.map-pin class="size-5"/> Underserved markets</h2>
                    </header>
                    <p>At least {{ $marketMinimum }} searches, with half or more finding two jobs or fewer.</p>
                    @forelse ($markets as $market)
                        <div class="market-line">
                            <div>
                                <strong>{{ $market->city ? $market->city.', '.$market->state_code : $market->state_code.' statewide' }}</strong>
                                <small>{{ number_format($market->empty_count + $market->few) }} of {{ number_format($market->volume) }} searches with 0–2 jobs</small>
                            </div>
                            <b>{{ round(100 * ($market->empty_count + $market->few) / $market->volume) }}%</b>
                        </div>
                    @empty
                        <div class="demand-empty">No markets meet this threshold yet.</div>
                    @endforelse
                </section>
            </div>
        </div>
        <section class="portal-section mb-5">
            <header class="portal-section-title">
                <h2><flux:icon.building-office class="size-5"/> Regional employer opportunities</h2>
            </header>
            <p class="p-5 text-sm">Areas with fewer than three direct openings today. Each group had at least {{ $marketMinimum }} searches, with half or more finding two jobs or fewer.</p>
            @forelse ($opportunities as $row)
                <div class="flex flex-wrap items-center justify-between gap-4 border-t border-[var(--line)] p-5 text-sm">
                    <div>
                        <strong class="text-base">{{ $row->area }} · {{ $row->department ?: 'All departments' }}</strong>
                        <p>{{ number_format($row->empty_count + $row->few) }} of {{ number_format($row->volume) }} searches found 0–2 jobs</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-4">
                        @if ($row->landing)
                            <a class="em-link" href="{{ $row->landing }}">{{ $row->live }} direct {{ Str::plural('opening', $row->live) }} →</a>
                        @else
                            <span>No direct openings</span>
                        @endif
                        @can('prospects.manage')
                            <a class="em-btn primary compact" href="{{ route('admin.prospects.index', array_filter(['state' => $row->state_code, 'city' => $row->city])) }}">Find prospects</a>
                        @endcan
                    </div>
                </div>
            @empty
                <p class="demand-empty">No regional opportunities meet these criteria yet.</p>
            @endforelse
        </section>
        <div class="analytics-panels demand-pair">
            @include('admin.search-ranking', ['title' => 'Popular roles', 'icon' => 'briefcase', 'options' => ['Categories', 'Departments']])
            @include('admin.search-ranking', ['title' => 'Geographic demand', 'icon' => 'map', 'options' => ['States', 'Cities']])
        </div>
        <section class="portal-section">
            <header class="portal-section-title">
                <h2><flux:icon.magnifying-glass-minus class="size-5"/> Searches without results</h2>
                <span class="platform-context">At least {{ $minimum }} searches with no matches per group</span>
            </header>
            @forelse ($gaps as $row)
                @if ($loop->first)
                    <div class="demand-row gap-row demand-head" aria-hidden="true">
                        <span>Role or department</span><span>Search area</span><span>Searches</span><span>No matches</span><span>Zero-result rate</span>
                    </div>
                @endif
                <div class="demand-row gap-row">
                    <strong>{{ $row->category ?: ($row->department ?: 'Other searches') }}</strong>
                    <span>{{ $row->city ? $row->city.', '.$row->state_code : ($row->state_code ? $row->state_code.' statewide' : 'No single area') }}</span>
                    <span><small>Searches</small>{{ number_format($row->volume) }}</span>
                    <span><small>No matches</small>{{ number_format($row->empty_count) }}</span>
                    <strong><small>Zero-result rate</small>{{ number_format(100 * $row->empty_count / $row->volume, 1) }}%</strong>
                </div>
            @empty
                <div class="demand-empty">No role or area has reached {{ $minimum }} searches without results.</div>
            @endforelse
        </section>
        <details class="analytics-notes">
            <summary>How search demand is measured</summary>
            <p>Counts include submitted searches, applied filters and filtered job board visits. Repeating the same search in one session within five minutes counts once. Sorting, pagination, staff visits and recognized bots are excluded.</p>
            <p>Results include all matching direct, featured and stored partner jobs at search time. Separate live partner searches are excluded. A low match count can reflect narrow filters or a short radius. It does not measure current inventory.</p>
            <p>Rankings use recognized categories, departments and US locations. Categories come from selected filters or matching role names and common synonyms. ZIP codes resolve to cities. State totals include city searches. Statewide markets include state-only searches. Rankings require {{ $minimum }} searches per group.</p>
            <p>Search analytics keep daily totals for 180 days. They contain no raw keywords, entered locations, ZIP codes or personal identifiers. Private recommendation history is separate.</p>
        </details>
    </div>
</x-employer.layout>
