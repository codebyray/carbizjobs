@php
    use App\Services\WorkforceAnalytics;
    $heading = 'Workforce development';
@endphp
<x-employer.layout :title="$heading">
    <div class="analytics recruiting-report">
        @if ($admin)
            @include('admin.analytics-header')
        @else
            @php($scope = ['company' => $company?->id, 'listing' => $listing?->id])
            <div class="em-heading">
                <div>
                    <h1>{{ $heading }}</h1>
                    <p>{{ $company ? $company->name.' · ' : '' }}{{ $start->format('M j, Y') }} – {{ $end->format('M j, Y') }} UTC</p>
                </div>
                <nav class="analytics-period" aria-label="Reporting period">
                    @foreach ([7, 30, 90] as $length)
                        <a href="{{ route('employer.analytics.workforce', ['days' => $length] + $scope) }}" @if ($length === $days) aria-current="page" @endif>{{ $length }} days</a>
                    @endforeach
                </nav>
            </div>
            @include('employer.analytics-tabs')
            @if ($company)
                @include('employer.recruiting-filters', ['reportRoute' => 'employer.analytics.workforce', 'singleCompany' => true])
            @endif
        @endif
        @if (!$report)
            <section class="em-card em-empty">
                @if (!$company)
                    <h2>Company approval required</h2>
                    <p>Owners of approved companies can review training and early career hiring.</p>
                @else
                    <h2>Advanced analytics</h2>
                    <p>Choose a company with advanced analytics to see workforce development results.</p>
                    @if (auth()->user()->can(['subscription.own.view', 'company.own.view']))
                        <a class="em-btn primary" href="{{ route('employer.plan', ['company' => $company->id]) }}">Compare plans <flux:icon.arrow-right class="size-4"/></a>
                    @endif
                @endif
            </section>
        @else
            <div class="em-heading">
                <div>
                    <h2>Training and early career jobs</h2>
                    <p>Each activity counts once here, even if a job fits several categories.</p>
                </div>
            </div>
            <div class="analytics-metrics recruiting-summary">
                @foreach ([
                    'views' => ['eye', 'blue', 'Job views'],
                    'applications' => ['document-text', 'purple', 'Quick Apply submissions'],
                    'hires' => ['briefcase', 'amber', 'Recorded hires'],
                    'starts' => ['check-circle', 'green', 'Confirmed starts'],
                ] as $key => [$icon, $tone, $label])
                    <div class="portal-metric">
                        <span class="metric-symbol {{ $tone }}"><flux:icon :icon="$icon" class="size-5"/></span>
                        <span>{{ $label }}<strong>{{ number_format($report['totals'][$key]) }}</strong>
                            <small>Prior {{ $days }} days · {{ number_format($report['previous'][$key]) }}</small>
                        </span>
                    </div>
                @endforeach
            </div>

            <section class="portal-section mb-5">
                <header class="portal-section-title"><h2><flux:icon.academic-cap class="size-5"/> Opportunity types</h2></header>
                @if (array_sum($report['totals']))
                    @include('analytics.workforce-table', ['labels' => WorkforceAnalytics::PATHS, 'rows' => $report['paths'], 'paths' => true])
                    <p class="recruiting-caption">Categories use current listing details. Entry-level counts require an explicit zero years of experience. The bars show each category’s share of eligible Quick Apply submissions. A listing can qualify for multiple rows.</p>
                @else
                    <p class="recruiting-caption">No training or early career activity for this period. Try a longer period or review the training options on published listings.</p>
                @endif
                <p class="recruiting-caption border-t border-[var(--stroke)]">Views count once per session, job and day. External applications can only be tracked to the outbound click. Quick Apply totals exclude withdrawals and ineligible submissions. Hires count accepted offers marked hired in the period, including direct recruiting. Starts use the scheduled start date and require confirmation from both sides. A hire or start may follow an earlier application.</p>
            </section>

            <section class="portal-section mb-5">
                <header class="portal-section-title"><h2><flux:icon.arrow-trending-up class="size-5"/> School and training referrals</h2></header>
                @include('analytics.workforce-table', ['labels' => ['school' => 'Trade school pages', 'training' => 'Training and apprenticeship pages'], 'rows' => $report['sources'], 'paths' => false])
                @if ($report['schools'])
                    <h3 class="px-5 py-4 font-bold">Top verified schools by applications</h3>
                    @include('analytics.workforce-table', ['labels' => $report['names'], 'rows' => $report['schools'], 'paths' => false])
                @endif
                <p class="recruiting-caption">These links can lead to any featured job. A referral shows where someone found a listing. It does not establish enrollment. Applications use the last eligible tagged visit within seven days, with verified alert clicks taking priority. Hires and starts inherit the application source. Earlier untagged traffic is excluded.</p>
            </section>

            @if ($admin)
                @php($progress = $report['progress'])
                <div class="grid gap-5 lg:grid-cols-2">
                    @foreach ([
                        'Learning activity' => ['learners' => 'Candidates reporting training', 'courses' => 'Training completions', 'hours' => 'Reported training hours'],
                        'Career and certification progress' => ['created' => 'Goals created', 'completed' => 'Goals completed', 'credentials' => 'Credentials by issue date', 'approved' => 'Document reviews approved'],
                    ] as $title => $fields)
                        <section class="portal-section min-w-0">
                            <header class="portal-section-title"><h2>{{ $title }}</h2></header>
                            <table class="recruiting-stages" aria-label="{{ $title }}">
                                <thead><tr><th scope="col">Activity</th><th scope="col">Current</th><th scope="col">Prior</th></tr></thead>
                                <tbody>
                                    @foreach ($fields as $key => $label)
                                        <tr>
                                            <th scope="row">{{ $label }}</th>
                                            @foreach (['current', 'previous'] as $period)
                                                <td>{{ number_format($progress[$period][$key], $key === 'hours' ? 2 : 0) }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </section>
                    @endforeach
                </div>
                <p class="recruiting-caption">These totals cover all candidates. Candidates report training, completion dates and credentials themselves. Approved reviews count document decisions by review date. Employers cannot see these totals.</p>
            @endif
        @endif
    </div>
</x-employer.layout>
