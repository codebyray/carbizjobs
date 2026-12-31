@php
    use App\Services\LaunchAnalytics;
    use App\Services\RecruitingAnalytics;
    $heading = 'Employer responsiveness';
    $waiting = $series['waiting']['total'];
    $scope = $listing?->title ?? $company?->name ?? 'Companies you own';
@endphp
<x-employer.layout :title="$heading">
    <div class="analytics platform-analytics recruiting-report subscription-report revenue">
        @if ($admin)
            @include('admin.analytics-header', ['periodFilters' => $filters])
            @if ($company)
                <div class="em-heading">
                    <h2>{{ $company->name }}</h2>
                    <a class="em-link" href="{{ route($route, ['days' => $days]) }}">← All companies</a>
                </div>
            @endif
        @else
            <div class="em-heading">
                <div>
                    <h1>{{ $heading }}</h1>
                    <p>{{ $scope }} · {{ $start->format('M j, Y') }} – {{ $end->format('M j, Y') }} UTC</p>
                </div>
                <nav class="analytics-period" aria-label="Reporting period">
                    @foreach ([7, 30, 90] as $length)
                        <a href="{{ route($route, ['days' => $length] + $filters) }}" @if ($length === $days) aria-current="page" @endif>{{ $length }} days</a>
                    @endforeach
                </nav>
            </div>
            @include('employer.analytics-tabs')
            @include('employer.recruiting-filters', ['reportRoute' => $route])
        @endif

        <div class="em-heading">
            <div>
                <h2>Quick Apply responses</h2>
                <p>{{ number_format($current['received']) }} received · {{ number_format($current['withdrawn']) }} withdrawn before a response @unless ($admin) · Compared with the previous {{ $days }} days @endunless</p>
            </div>
            @if (! $admin && \App\Services\EmployerActions::allowed(auth()->user()))
                <a class="em-btn primary" href="{{ route('employer.actions.index') }}"><flux:icon.inbox class="size-4"/> Open action center</a>
            @endif
        </div>
        <dl class="analytics-metrics recruiting-summary">
            @foreach ([
                ['eye', 'Average time to review', LaunchAnalytics::duration($current['average']), LaunchAnalytics::duration($previous['average']), number_format($current['reviewed']).' reviewed'],
                ['clock', 'Median first response', LaunchAnalytics::duration($current['median']), LaunchAnalytics::duration($previous['median']), number_format($current['responded']).' answered'],
                ['paper-airplane', 'Response rate', RecruitingAnalytics::rate($current['responded'], $current['eligible']), RecruitingAnalytics::rate($previous['responded'], $previous['eligible']), number_format($current['responded']).' of '.number_format($current['eligible']).' eligible'],
                ['inbox', 'Waiting now', number_format($waiting), number_format($series['waiting']['previous']), 'All submission dates'],
            ] as [$icon, $label, $value, $prior, $detail])
                <div class="revenue-total">
                    <dt><flux:icon :icon="$icon" class="size-5"/> {{ $label }}</dt>
                    <dd><strong>{{ $value }}</strong></dd>
                    <dd><small>{{ $detail }} · Prior {{ $prior }}</small></dd>
                </div>
            @endforeach
        </dl>
        @if (! $hasActivity)
            <section class="em-card em-empty">
                <flux:icon.inbox class="size-8"/>
                <h2>No Quick Apply activity in this view</h2>
                <p>Try a longer period or another selection. External applications are excluded.</p>
            </section>
        @else
            @include('admin.analytics-trends', ['section' => 'responsiveness', 'icon' => 'chart-bar', 'heading' => 'Daily activity'])
            <p class="recruiting-caption">Waiting counts show each day’s closing balance, including earlier applications. Today’s count is live as of {{ $end->format('H:i') }} UTC. First responses are plotted on the day sent.</p>
        @endif

        <div class="analytics-panels">
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.clock class="size-5"/> Time waiting for a first response</h2>
                    <span class="platform-context">{{ number_format($waiting) }} waiting</span>
                </header>
                <dl class="grid gap-4 p-5">
                    @foreach ($ages as $label => $count)
                        <div>
                            <div class="flex justify-between gap-3 text-sm"><dt>{{ $label }}</dt><dd class="font-semibold">{{ number_format($count) }}</dd></div>
                            <div class="plan-share" aria-hidden="true"><span style="width: {{ $waiting ? 100 * $count / $waiting : 0 }}%; background: var({{ $loop->last ? '--warning' : '--action' }})"></span></div>
                        </div>
                    @endforeach
                </dl>
            </section>
            <section class="portal-section">
                <header class="portal-section-title"><h2><flux:icon.information-circle class="size-5"/> How we count</h2></header>
                <p class="subscription-note">Review time, response time and response rate use applications received in each period, measured at its end. We exclude withdrawals before a reply.</p>
                <p class="subscription-note">The first employer update, interview invitation, offer or hiring decision counts once. Reviews, private notes, stage changes and reminders don’t count as replies.</p>
            </section>
        </div>

        @if ($comparison->isNotEmpty())
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.chart-bar class="size-5"/> {{ $company ? 'Positions' : 'Companies' }} by wait time</h2>
                </header>
                <p class="subscription-note">Sorted by the number waiting at least a week across all dates. Select a row to view its report.</p>
                @foreach ($comparison as $id => $row)
                    <a class="billing-row" href="{{ route($route, $filters + [$company ? 'listing' : 'company' => $id]) }}">
                        <div class="min-w-0 flex-1">
                            <strong class="em-link">{{ $names[$id] ?? 'Unavailable' }}{{ $company ? ' · #'.$id : '' }}</strong>
                            <small>{{ RecruitingAnalytics::rate($row['responded'], $row['eligible']) }} response rate · {{ number_format($row['responded']) }} of {{ number_format($row['eligible']) }} this period</small>
                        </div>
                        <span>{{ number_format($row['waiting']) }} waiting</span>
                        <strong @class(['text-[var(--warning)]' => $row['week']])>{{ number_format($row['week']) }} waiting 7+ days</strong>
                        <flux:icon.chevron-right class="size-4"/>
                    </a>
                @endforeach
            </section>
            {{ $comparison->links() }}
        @endif
    </div>
</x-employer.layout>
