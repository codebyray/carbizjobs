@php
    use App\Services\EmployerDiscoveryTraffic;
    use App\Services\RecruitingAnalytics;
    $heading = 'Employer discovery';
    $companyLevel = $admin || !$listing;
@endphp
<x-employer.layout :title="$heading">
    <div class="analytics recruiting-report">
        @if ($admin)
            @include('admin.analytics-header')
        @else
            @php
                $scope = ['company' => $company?->id, 'listing' => $listing?->id];
            @endphp
            <div class="em-heading">
                <div>
                    <h1>{{ $heading }}</h1>
                    <p>{{ $company ? $company->name.' · ' : '' }}{{ $start->format('M j, Y') }} – {{ $end->format('M j, Y') }} UTC</p>
                </div>
                <nav class="analytics-period" aria-label="Reporting period">
                    @foreach ([7, 30, 90] as $length)
                        <a href="{{ route('employer.analytics.discovery', ['days' => $length] + $scope) }}" @if ($length === $days) aria-current="page" @endif>{{ $length }} days</a>
                    @endforeach
                </nav>
            </div>
            @include('employer.analytics-tabs')
            @if ($company)
                @include('employer.recruiting-filters', ['reportRoute' => 'employer.analytics.discovery', 'singleCompany' => true])
            @endif
        @endif

        @if (!$report)
            <section class="em-card em-empty">
                @if (!$company)
                    <h2>Company approval required</h2>
                    <p>Owners of approved companies can review employer discovery.</p>
                @else
                    <h2>Advanced analytics</h2>
                    <p>Choose a company with advanced analytics to review how candidates discover your openings.</p>
                    @if (auth()->user()->can(['subscription.own.view', 'company.own.view']))
                        <a class="em-btn primary" href="{{ route('employer.plan', ['company' => $company->id]) }}">Compare plans <flux:icon.arrow-right class="size-4"/></a>
                    @endif
                @endif
            </section>
        @else
            @php
                $totals = $report['totals'];
                $metrics = $companyLevel ? [
                    'shown' => ['Appearances', 'eye', 'blue'],
                    'engaged' => ['Engaged appearances', 'cursor-arrow-rays', 'purple'],
                    'views' => ['Job views', 'briefcase', 'amber'],
                    'applications' => ['Quick Apply submissions', 'document-text', 'green'],
                ] : [
                    'views' => ['Job views', 'eye', 'blue'],
                    'clicks' => ['Outbound clicks', 'arrow-up-right', 'purple'],
                    'starts' => ['Application starts', 'pencil-square', 'amber'],
                    'applications' => ['Quick Apply submissions', 'document-text', 'green'],
                ];
                $initial = array_key_first($metrics);
                $features = EmployerDiscoveryTraffic::features();
            @endphp
            @if (!$companyLevel)
                <p class="mb-4 text-sm">{{ $listing->title }} · <a class="em-link" href="{{ route('employer.analytics.discovery', ['company' => $company->id, 'days' => $days]) }}">Show company comparisons and workplace interest →</a></p>
            @endif
            <div class="analytics-metrics recruiting-summary">
                @foreach ($metrics as $key => [$label, $icon, $tone])
                    <div class="portal-metric">
                        <span class="metric-symbol {{ $tone }}"><flux:icon :icon="$icon" class="size-5"/></span>
                        <span>{{ $label }}<strong>{{ number_format($totals[$key]) }}</strong>
                            <small>Prior {{ $days }} days · {{ number_format($report['previous'][$key]) }}</small>
                        </span>
                    </div>
                @endforeach
            </div>
            @if (!array_sum($totals))
                <section class="em-card em-empty">
                    <h2>No discovery activity in this period</h2>
                    <p>Try a longer period. New activity appears when visitors browse employers or open recommended jobs.</p>
                </section>
            @else
                <section class="portal-section mb-5" x-data="{ metric: '{{ $initial }}', point: {{ $days - 1 }} }">
                    <div class="recruiting-switch m-4 flex-wrap" role="group" aria-label="Daily discovery activity">
                        @foreach ($metrics as $key => [$label])
                            <button type="button" @click="metric = '{{ $key }}'" :aria-pressed="metric === '{{ $key }}'">{{ $label }}</button>
                        @endforeach
                    </div>
                    @include('employer.daily-activity', ['series' => $report['series']])
                </section>
            @endif

            @if ($companyLevel)
                <section class="portal-section mb-5">
                    <header class="portal-section-title"><h2><flux:icon.scale class="size-5"/> Comparisons and recommendation engagement</h2></header>
                    <div class="overflow-x-auto" role="region" tabindex="0" aria-label="Engagement by source">
                        <table class="recruiting-stages">
                            <thead><tr><th scope="col">Source</th><th scope="col">Appearances</th><th scope="col">Profile opens</th><th scope="col">Engaged</th><th scope="col">Engagement rate</th></tr></thead>
                            <tbody>
                                @foreach ($report['sources'] as $source => $row)
                                    <tr>
                                        <th scope="row" class="min-w-32">{{ EmployerDiscoveryTraffic::SOURCES[$source] }}</th>
                                        @foreach (['shown', 'profile', 'engaged'] as $key)<td>{{ number_format($row[$key]) }}</td>@endforeach
                                        <td>
                                            <div class="recruiting-bar">
                                                <span aria-hidden="true"><i style="width: {{ 100 * $row['engaged'] / max(1, $row['shown']) }}%"></i></span>
                                                <span>{{ RecruitingAnalytics::rate($row['engaged'], $row['shown']) }}</span>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="recruiting-caption">An appearance means the page included the company. We count once per company, source and browser session each UTC day. Opening a profile or listed job from that page counts as engagement. Comparisons require at least two companies. Recently hiring shows openings before matching signals are available.</p>
                </section>
            @endif

            <section class="portal-section mb-5">
                <header class="portal-section-title"><h2><flux:icon.briefcase class="size-5"/> Opening activity and applications</h2></header>
                <div class="overflow-x-auto" role="region" tabindex="0" aria-label="Applications by discovery source">
                    <table class="recruiting-stages">
                        <thead><tr><th scope="col">Source</th><th scope="col">Job impressions</th><th scope="col">Job views</th><th scope="col">Outbound clicks</th><th scope="col">Quick Apply starts</th><th scope="col">Submissions</th></tr></thead>
                        <tbody>
                            @foreach ($report['sources'] as $source => $row)
                                <tr>
                                    <th scope="row" class="min-w-32">{{ EmployerDiscoveryTraffic::SOURCES[$source] }}</th>
                                    @foreach (['impressions', 'views', 'clicks', 'starts', 'applications'] as $key)<td>{{ number_format($row[$key]) }}</td>@endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="recruiting-caption">Impressions require a visible job link for one second. Impressions and job views each count once per job and browser session per day across sources. Quick Apply uses the recorded source at submission and excludes withdrawn or ineligible applications. A submission can follow an earlier visit. External applications can only be tracked to the outbound click.
                    @unless ($admin)
                        <a class="em-link" href="{{ route('employer.analytics.distribution', ['days' => $days] + $scope) }}">See career page and other sources →</a>
                    @endunless
                </p>
            </section>

            @if ($companyLevel)
                <section class="portal-section mb-5">
                    <header class="portal-section-title"><h2><flux:icon.wrench-screwdriver class="size-5"/> Workplace interest</h2></header>
                    <p class="recruiting-caption">{{ number_format($totals['filtered']) }} directory appearances with workplace filters · {{ number_format($totals['workplace']) }} workplace links opened</p>
                    @if ($report['features'])
                        <div class="grid gap-3 px-5 pb-4 text-sm">
                            @foreach ($report['features'] as $key => $value)
                                <div class="grid grid-cols-[minmax(8rem,1fr)_minmax(0,2fr)_auto] items-center gap-3">
                                    <span>{{ $features[$key] }}</span>
                                    <div class="h-2 overflow-hidden rounded-full bg-[var(--subtle)]" aria-hidden="true">
                                        <div class="h-full rounded-full bg-[var(--action)]" style="width: {{ 100 * $value / max(1, $totals['filtered']) }}%"></div>
                                    </div>
                                    <strong>{{ number_format($value) }}</strong>
                                </div>
                            @endforeach
                        </div>
                        <p class="recruiting-caption">Each bar shows the share of filtered company appearances that matched that feature. One appearance can match multiple features. Only public directory filters contribute.</p>
                    @else
                        <p class="recruiting-caption">No workplace filters matched in this period.</p>
                    @endif
                    @if (!$admin && auth()->user()->can(['company.own.view', 'company.own.update']))
                        <div class="px-5 pb-5"><a class="em-link" href="{{ route('employer.companies.careers', $company) }}">Review workplace details →</a></div>
                    @endif
                </section>
            @endif
        @endif
    </div>
</x-employer.layout>
