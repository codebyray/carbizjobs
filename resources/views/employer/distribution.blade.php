@php
    use App\Models\JobCampaign;
    use App\Services\DistributionTraffic;
    use App\Services\ListingEvents;
    use App\Services\RecruitingAnalytics as Analytics;
    $filters = ['company' => $company?->id, 'listing' => $listing?->id];
@endphp
<x-employer.layout title="Distribution analytics">
    <div class="analytics recruiting-report">
        <div class="em-heading">
            <div>
                <h1>Distribution analytics</h1>
                @if ($company)
                    <p>{{ $company->name }} · {{ $start->format($start->year === $end->year ? 'M j' : 'M j, Y') }} – {{ $end->format('M j, Y') }} UTC</p>
                @endif
            </div>
            <nav class="analytics-period" aria-label="Reporting period">
                @foreach ([7,30,90] as $length)
                    <a href="{{ route('employer.analytics.distribution', ['days' => $length] + $filters) }}" @if ($days === $length) aria-current="page" @endif>{{ $length.' days' }}</a>
                @endforeach
            </nav>
        </div>
        @include('employer.analytics-tabs')
        @if ($company)
            @include('employer.recruiting-filters', ['reportRoute' => 'employer.analytics.distribution', 'singleCompany' => true])
        @endif
        @if (!$company)
            <section class="em-card em-empty">
                <flux:icon.building-office class="size-7"/>
                <h2>Company approval required</h2>
                <p>Only owners of approved companies can review distribution results.</p>
            </section>
        @elseif (!$report)
            <section class="em-card em-empty">
                <flux:icon.chart-bar class="size-7"/>
                <h2>Advanced analytics</h2>
                <p>Choose a company with advanced analytics to see which sources lead to applications and hires.</p>
                @if (auth()->user()->can(['subscription.own.view', 'company.own.view']))
                    <a class="em-btn primary" href="{{ route('employer.plan', ['company' => $company->id]) }}">Compare plans <flux:icon.arrow-right class="size-4"/></a>
                @endif
            </section>
        @else
            @php
                $totals = $report['totals'];
                $audience = $report['audience'];
            @endphp
            <div class="analytics-metrics recruiting-summary">
                @foreach ([
                    ['eye', 'blue', 'Job views', $totals['views'], number_format($totals['saves']).' saves'],
                    ['document-text', 'purple', 'Quick Apply submissions', $totals['applications'], number_format($totals['starts']).' application starts'],
                    ['calendar-days', 'amber', 'Interviewed', $totals['interviews'], $totals['applications'] ? Analytics::rate($totals['interviews'], $totals['applications']).' of submissions' : 'Completed rounds only'],
                    ['check-circle', 'green', 'Confirmed hires', $totals['hires'], $totals['applications'] ? Analytics::rate($totals['hires'], $totals['applications']).' of submissions' : 'Linked to Quick Apply'],
                ] as [$icon, $tone, $label, $number, $detail])
                    <div class="portal-metric">
                        <span class="metric-symbol {{ $tone }}"><flux:icon :icon="$icon" class="size-5"/></span>
                        <span>{{ $label }}<strong>{{ number_format($number) }}</strong><small>{{ $detail }}</small></span>
                    </div>
                @endforeach
            </div>
            @if ($audience)
                @php
                    $initial = array_sum($audience['entries']) || ! array_sum($audience['layouts']) ? 'visits' : 'loads';
                @endphp
                <div class="analytics-panels" x-data="{ metric: '{{ $initial }}', point: {{ $days - 1 }} }">
                    <section class="portal-section" aria-label="Daily activity">
                        <div class="recruiting-switch m-4 w-fit" role="group" aria-label="Choose activity">
                            <button type="button" @click="metric = 'visits'" :aria-pressed="metric === 'visits'">Career page visits · {{ number_format(array_sum($audience['entries'])) }}</button>
                            <button type="button" @click="metric = 'loads'" :aria-pressed="metric === 'loads'">Widget loads · {{ number_format(array_sum($audience['layouts'])) }}</button>
                        </div>
                        @include('employer.daily-activity', ['series' => $audience['series'], 'metrics' => ['visits' => ['Visits'], 'loads' => ['Loads']]])
                    </section>
                    @foreach ([
                        ['visits', 'Career page sources', 'building-office', $audience['entries'], DistributionTraffic::ENTRIES],
                        ['loads', 'Widget layouts', 'code-bracket', $audience['layouts'], ['list' => 'List', 'cards' => 'Cards']],
                    ] as [$metric, $title, $icon, $values, $labels])
                        <section class="portal-section" x-show="metric === '{{ $metric }}'" @if ($metric !== $initial) x-cloak @endif>
                            <header class="portal-section-title">
                                <h2><flux:icon :icon="$icon" class="size-5"/> {{ $title }}</h2>
                                <strong>{{ number_format(array_sum($values)) }}</strong>
                            </header>
                            <div class="grid gap-3 px-5 pt-5 text-sm">
                                @foreach ($labels as $key => $label)
                                    <div class="grid grid-cols-[minmax(7rem,1fr)_minmax(0,2fr)_auto] items-center gap-3">
                                        <span>{{ $label }}</span>
                                        <div class="h-2 overflow-hidden rounded-full bg-[var(--subtle)]" aria-hidden="true">
                                            <div class="h-full rounded-full bg-[var(--action)]" style="width: {{ 100 * $values[$key] / max(1, array_sum($values)) }}%"></div>
                                        </div>
                                        <strong>{{ number_format($values[$key]) }}</strong>
                                    </div>
                                @endforeach
                            </div>
                            <div class="recruiting-caption">
                                @if ($metric === 'visits')
                                    <p>First visit per browser session each UTC day. {{ number_format($report['sources']['company']['views'] ?? 0) }} job views from the career page.</p>
                                    @can('company.own.view')<a class="em-link" href="{{ route('employer.companies.careers', $company) }}">Edit career page →</a>@endcan
                                @else
                                    <p>Includes reloads and pagination. {{ number_format($report['sources']['widget']['views'] ?? 0) }} job views from embedded openings.</p>
                                    @can('company.own.view')<a class="em-link" href="{{ route('employer.companies.widget', $company) }}">Manage widget →</a>@endcan
                                @endif
                            </div>
                        </section>
                    @endforeach
                </div>
                <section class="portal-section mb-5" aria-labelledby="company-interest">
                    <header class="portal-section-title">
                        <h2 id="company-interest"><flux:icon.users class="size-5"/> Company interest</h2>
                    </header>
                    <dl class="distribution-interest">
                        @foreach ([
                            'follows' => ['New followers', 'People who started following this period and still follow you.'],
                            'applications' => ['General applications', 'Excludes withdrawals and Quick Apply submissions.'],
                            'members' => ['Joined the talent community', 'General applicants who are still opted in.'],
                        ] as $key => [$label, $detail])
                            <div>
                                <dt>{{ $label }}</dt>
                                <dd>{{ number_format($audience[$key]) }}</dd>
                                <dd class="text-sm">{{ $detail }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
            @else
                <p class="mb-5 text-sm">Showing {{ $listing->title }} only. <a class="em-link" href="{{ route('employer.analytics.distribution', ['days' => $days, 'company' => $company->id]) }}">Show company visits and widget loads →</a></p>
            @endif
            @if (! $report['sources'])
                <section class="em-card em-empty">
                    <flux:icon.megaphone class="size-7"/>
                    <h2>No job activity in this period</h2>
                    <p>Try a longer period or share a live opening to start comparing sources.</p>
                    <a class="em-btn primary" href="{{ route('employer.campaigns.index') }}">Job marketing</a>
                </section>
            @else
                @foreach ([
                    ['sources', 'Jobs by source', ['company' => 'Career page', 'widget' => 'Embedded jobs', 'unknown' => 'Unattributed'] + ListingEvents::SOURCES],
                    ['channels', 'Campaign channels', JobCampaign::CHANNELS],
                    ['campaigns', 'Sharing kits', $report['names']],
                ] as [$group, $heading, $names])
                    @continue(!$report[$group])
                    <section class="portal-section mb-5" x-data="{ outcomes: false }">
                        <header class="portal-section-title flex-wrap gap-3">
                            <h2>{{ $heading }}</h2>
                            <div class="recruiting-switch" role="group" aria-label="{{ $heading }}">
                                <button type="button" :aria-pressed="!outcomes" @click="outcomes = false">Engagement</button>
                                <button type="button" :aria-pressed="outcomes" @click="outcomes = true">Hiring outcomes</button>
                            </div>
                        </header>
                        @if ($group === 'sources')
                            <p class="recruiting-caption">Interview and hire rates follow eligible Quick Apply submissions received in this period. Each submission counts once per outcome. External applications can only be tracked to the outbound click.</p>
                        @endif
                        @foreach (['Engagement' => ['views' => 'Job views', ...($group === 'sources' ? ['impressions' => 'Impressions'] : []), 'saves' => 'Saves', 'clicks' => 'Outbound clicks', 'starts' => 'Apply starts'], 'Hiring outcomes' => ['applications' => 'Quick Apply', 'interviews' => 'Interviewed', 'hires' => 'Hired']] as $mode => $columns)
                            <div x-show="{{ $mode === 'Engagement' ? '!outcomes' : 'outcomes' }}" @if ($mode !== 'Engagement') x-cloak @endif class="overflow-x-auto">
                                <table class="recruiting-stages" aria-label="{{ $heading }} · {{ $mode }}">
                                    <thead><tr>
                                        <th scope="col">{{ $group === 'campaigns' ? 'Campaign' : 'Source' }}</th>
                                        @foreach ($columns as $label)<th scope="col">{{ $label }}</th>@endforeach
                                    </tr></thead>
                                    <tbody>
                                        @foreach (collect($report[$group])->sortByDesc(array_key_first($columns)) as $key => $row)
                                            <tr>
                                                <th scope="row" class="min-w-32 wrap-anywhere">
                                                    @if ($group === 'campaigns')
                                                        <a class="em-link" href="{{ route('employer.campaigns.show', $key) }}">{{ $names[$key] }} · #{{ $key }}</a>
                                                    @else
                                                        {{ $names[$key] ?? 'Unattributed' }}
                                                    @endif
                                                </th>
                                                @foreach ($columns as $metric => $label)
                                                    <td>{{ number_format($row[$metric]) }}
                                                        @if (in_array($metric, ['interviews', 'hires'], true))
                                                            <span class="recruiting-count">{{ Analytics::rate($row[$metric], $row['applications']) }}</span>
                                                        @endif
                                                    </td>
                                                @endforeach
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endforeach
                        <p class="recruiting-caption">
                            @if ($group === 'sources')
                                Impressions count tracked listing cards. Views count the first open per session per job each UTC day. Quick Apply uses the latest tagged job visit within seven days, with verified email alerts taking priority. Earlier submissions without a recorded source appear as unattributed.
                            @else
                                These results are included in recruitment campaigns above. <a class="em-link" href="{{ route('employer.campaigns.index') }}">Job marketing →</a>
                            @endif
                        </p>
                    </section>
                @endforeach
            @endif
        @endif
    </div>
</x-employer.layout>
