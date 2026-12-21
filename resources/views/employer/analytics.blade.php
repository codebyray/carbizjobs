<x-employer.layout title="Analytics">
    @php
        $period = $week ? ['week' => $week] : ['days' => $days];
        $params = ['company' => $company?->id, 'listing' => $listing?->id];
        $initial = match (true) {
            $totals->viewers > 0 => 'viewers',
            $totals->impressions > 0 => 'impressions',
            $totals->clicks > 0 => 'clicks',
            $totals->saves > 0 => 'saves',
            default => 'viewers',
        };
    @endphp
    <div class="analytics" x-data="{ metric: '{{ $initial }}', point: {{ $days - 1 }} }">
        @if ($listing)
            <a href="{{ route('employer.analytics', $period + ['company' => $company->id]) }}" class="em-link">← Compare listings</a>
        @endif
        <div class="em-heading">
            <div>
                <h1>{{ $listing?->title ?? 'Listing performance' }}</h1>
                <p>{{ $week ? 'Weekly digest · ' : '' }}{{ $company?->name ?? 'All companies' }} · {{ $start->format($start->year === $end->year ? 'M j' : 'M j, Y') }} – {{ $end->format('M j, Y') }} UTC</p>
            </div>
            <div class="em-row">
                <a class="em-link" href="{{ route('employer.orders.index', ['reports' => 1, 'company' => $company?->id, 'listing' => $listing?->id]) }}">
                    Upgrade reports →
                </a>
                @if (!$listing && $companies->count() > 1)
                    <form method="GET" action="{{ route('employer.analytics') }}">
                        <input type="hidden" name="{{ $week ? 'week' : 'days' }}" value="{{ $week ?? $days }}">
                        <select name="company" aria-label="Company" onchange="this.form.submit()">
                            <option value="">All companies</option>
                            @foreach ($companies as $option)
                                <option value="{{ $option->id }}" @selected($option->is($company))>{{ $option->name }}</option>
                            @endforeach
                        </select>
                        <noscript><button>Filter</button></noscript>
                    </form>
                @endif
                <nav class="analytics-period" aria-label="Reporting period">
                    @foreach ([7, 30, 90] as $length)
                        <a href="{{ route('employer.analytics', ['days' => $length] + $params) }}" @if (!$week && $length === $days) aria-current="page" @endif>{{ $length }} days</a>
                    @endforeach
                </nav>
            </div>
        </div>
        @include('employer.analytics-tabs')
        <div class="analytics-metrics" role="group" aria-label="Choose a chart">
            @foreach ($metrics as $key => [$label, $icon])
                @php
                    $delta = (int) $totals->$key - (int) $previous->$key;
                @endphp
                <button type="button" aria-controls="activity-chart" aria-pressed="{{ $initial === $key ? 'true' : 'false' }}"
                        x-bind:aria-pressed="metric === '{{ $key }}' ? 'true' : 'false'" @click="metric = '{{ $key }}'">
                    <span><flux:icon :icon="$icon" class="size-5"/> {{ $label }}</span>
                    <strong>{{ number_format($totals->$key) }}</strong>
                    <small><b @class(['up' => $delta > 0, 'down' => $delta < 0])>{{ $delta > 0 ? '+' : '' }}{{ number_format($delta) }}</b> vs prior {{ $days }} days</small>
                </button>
            @endforeach
        </div>
        <div class="analytics-panels">
            <section class="portal-section" id="activity-chart" aria-label="Daily activity">
                @foreach ($metrics as $key => [$label])
                    @php
                        $max = max(array_column($series, $key));
                        $ceiling = max(4, ceil($max / 4) * 4);
                    @endphp
                    <div x-show="metric === '{{ $key }}'" @if ($initial !== $key) x-cloak @endif>
                        <header class="portal-section-title">
                            <h2><flux:icon.chart-bar class="size-5"/> {{ $label }} by day</h2>
                            <output class="activity-readout" aria-live="polite">
                                <span x-text="days[point].label + ' · ' + days[point].value.toLocaleString()"
                                    x-data="{ days: @js(collect($series)->map(fn ($item) => ['label' => $item['label'], 'value' => $item[$key]])) }">{{ $series[$days - 1]['label'] }} · {{ $series[$days - 1][$key] }}</span>
                            </output>
                        </header>
                        <div class="activity-plot">
                            @foreach ([4, 3, 2, 1, 0] as $tick)
                                <div class="activity-gridline" style="bottom: {{ $tick * 25 }}%"><span>{{ number_format($tick * $ceiling / 4) }}</span></div>
                            @endforeach
                            <div class="activity-bars">
                                @foreach ($series as $i => $item)
                                    <span @mouseenter="point = {{ $i }}" @click="point = {{ $i }}" :class="{ current: point === {{ $i }} }"
                                        title="{{ $item['label'] }} · {{ number_format($item[$key]) }}">
                                        <i style="height: {{ $item[$key] / $ceiling * 100 }}%"></i>
                                    </span>
                                @endforeach
                            </div>
                            @if (!$max)<p class="activity-empty">No {{ strtolower($label) }} in this period</p>@endif
                            <input type="range" class="sr-only" min="0" max="{{ $days - 1 }}" x-model.number="point" aria-label="Inspect {{ strtolower($label) }} by day">
                            <div class="activity-dates">
                                @foreach ([0, (int) ($days / 3), (int) (2 * $days / 3), $days - 1] as $index)
                                    <span>{{ $series[$index]['label'] }}</span>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endforeach
            </section>
            <section class="portal-section analytics-sources">
                <header class="portal-section-title">
                    <h2><flux:icon.arrow-trending-up class="size-5"/> Traffic sources</h2>
                    <small>Listing views</small>
                </header>
                <div class="source-list">
                    @forelse ($sources as $source => $amount)
                        <div>
                            <div><span>{{ $sourceLabels[$source] }}</span><strong>{{ number_format($amount) }}</strong></div>
                            <div class="source-track"><span style="width: {{ 100 * $amount / $sources->sum() }}%"></span></div>
                        </div>
                    @empty
                        <p>Sources will appear as people view your listings.</p>
                    @endforelse
                </div>
                <div class="analytics-rates">
                    <div><span>Click-through rate</span><strong>{{ App\Services\EmployerAnalytics::rate($totals) }}</strong></div>
                    <div><span>{{ $week ? 'New' : 'Current' }} {{ $company ? 'company ' : '' }}followers</span><strong>{{ number_format($followers) }}</strong></div>
                </div>
            </section>
        </div>
        @if ($applications && (! $listing || $listing->acceptsOnSite() || $applications->received || $applications->starts || $applications->viewers))
            <section class="portal-section application-performance">
                <header class="portal-section-title">
                    <h2><flux:icon.paper-airplane class="size-5"/> Quick Apply</h2>
                    <a class="em-link" href="{{ route('employer.applicants.index', ['listing' => $listing?->id]) }}">Applicants →</a>
                </header>
                <div class="analytics-rates">
                    <div>
                        <span>Applications received</span>
                        <strong>{{ number_format($applications->received) }}</strong>
                        <small>Includes later withdrawals</small>
                    </div>
                    <div>
                        <span>Form starts</span>
                        <strong>{{ number_format($applications->starts) }}</strong>
                        <small>{{ number_format($applications->starts - $applications->completed) }} incomplete</small>
                    </div>
                    <div>
                        <span>Completion rate</span>
                        <strong>{{ $applications->completion }}</strong>
                        <small>{{ number_format($applications->completed) }} of {{ number_format($applications->starts) }} starts</small>
                    </div>
                    <div>
                        <span>Application conversion</span>
                        <strong>{{ $applications->conversion }}</strong>
                        <small>{{ number_format($applications->converted) }} of {{ number_format($applications->viewers) }} viewing sessions</small>
                    </div>
                </div>
                <p>Rates count each job once per browser session. The view or form start and the submission must occur in this period. Switching devices can leave a start incomplete.</p>
            </section>
        @endif
        @if ($listing)
            @if ($insight)
                <x-employer.insight :insight="$insight"/>
            @endif
            <div class="em-row">
                <x-employer.completeness label="Listing" :quality="App\Support\EmployerQuality::listing($listing)"/>
                <a class="em-link" href="{{ route('employer.listings.show', $listing) }}#quality">Review recommendations →</a>
                <a class="em-link" href="{{ route('employer.listings.show', $listing) }}">Manage listing →</a>
            </div>
        @else
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.briefcase class="size-5"/> Compare listings</h2>
                    <small>Most viewers first</small>
                </header>
                @if ($comparison->isNotEmpty())
                    <div class="analytics-row analytics-labels" aria-hidden="true">
                        <span>Position</span><span>Impressions</span><span>Viewers</span><span>Saves</span><span>Clicks</span><span>Click-through</span>
                    </div>
                    @foreach ($comparison as $job)
                        <a class="analytics-row" href="{{ route('employer.analytics', $period + ['listing' => $job->id]) }}">
                            <div class="em-main">
                                <strong class="em-link">{{ $job->title }}</strong>
                                <p>{{ $job->company }} · {{ $job->city ? $job->city.', '.$job->state_code : 'Remote' }}</p>
                            </div>
                            @foreach ($metrics as $key => [$label])
                                <span><small>{{ $label }}</small>{{ number_format($job->$key ?? 0) }}</span>
                            @endforeach
                            <span><small>Click-through</small>{{ App\Services\EmployerAnalytics::rate($job) }}</span>
                        </a>
                    @endforeach
                @else
                    <div class="em-empty">
                        <flux:icon.briefcase class="size-7"/>
                        <h2>No published listings yet</h2>
                        <p>Once a job goes live, you can compare its performance here.</p>
                        <a class="em-link" href="{{ route('dashboard') }}">Manage listings →</a>
                    </div>
                @endif
            </section>
            {{ $comparison->links() }}
        @endif
        <details class="analytics-notes">
            <summary>How these numbers are counted</summary>
            <p>Impressions count a job card visible for one second or more. Listing views count opened jobs. Each counts once per job and browser session each UTC day. Traffic sources reflect the first view of that job each day.</p>
            <p>Unique viewers count each session once across the selected jobs and dates. Daily counts can include returning viewers. Saves count new bookmarks, even if removed later. {{ $week ? 'New followers count company follows created during this week that still exist, including paused updates.' : 'Followers are current company totals.' }}</p>
            <p>Link clicks include repeat visits to application or job details links. Click-through is the share of viewers who clicked the same job after viewing it during this period. Applications completed on external sites aren’t tracked.</p>
            <p>{{ $week ? 'This digest covers a completed Monday through Sunday in UTC. Demo jobs and inactive companies are excluded.' : 'Today is included and still in progress.' }} Before event tracking began, only first views, link clicks and remaining bookmarks were available. Historical impressions and traffic sources are unavailable.</p>
        </details>
    </div>
</x-employer.layout>
