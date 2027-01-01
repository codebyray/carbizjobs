@php
    use App\Services\RecruitingAnalytics as Analytics;
    $filters = ['company' => $company?->id, 'listing' => $listing?->id];
    $listingFilter = ['listing' => $listing?->id];
@endphp
<x-employer.layout title="Screening analytics">
    <div class="analytics recruiting-report">
        <div class="em-heading">
            <div>
                <h1>Screening analytics</h1>
                @if ($company)
                    <p>{{ $company->name }} · {{ $start->format($start->year === $end->year ? 'M j' : 'M j, Y') }} – {{ $end->format('M j, Y') }} UTC</p>
                @endif
            </div>
            <nav class="analytics-period" aria-label="Reporting period">
                @foreach ([7,30,90] as $length)
                    <a href="{{ route('employer.analytics.screening', ['days' => $length] + $filters) }}" @if ($days === $length) aria-current="page" @endif>{{ $length.' days' }}</a>
                @endforeach
            </nav>
        </div>
        @include('employer.analytics-tabs')
        @if ($company)
            @include('employer.recruiting-filters', ['reportRoute' => 'employer.analytics.screening', 'singleCompany' => true])
        @endif
        @if (!$company)
            <section class="em-card em-empty">
                <flux:icon.building-office class="size-7"/>
                <h2>Company approval required</h2>
                <p>Only owners of approved companies can review screening and hiring results.</p>
            </section>
        @elseif (!$report)
            <section class="em-card em-empty">
                <flux:icon.chart-bar class="size-7"/>
                <h2>Advanced analytics</h2>
                <p>Choose a company with advanced analytics to see screening and hiring results.</p>
                @if (auth()->user()->can(['subscription.own.view', 'company.own.view']))
                    <a class="em-btn primary" href="{{ route('employer.plan', ['company' => $company->id]) }}">Compare plans <flux:icon.arrow-right class="size-4"/></a>
                @endif
            </section>
        @elseif (!$report['positions'] && !array_sum(array_column($report['stages'], 'reached')))
            <section class="em-card em-empty">
                <flux:icon.chart-bar class="size-7"/>
                <h2>No screening or hiring activity</h2>
                <p>Try a different position or a longer period. This report tracks Quick Apply forms, pipeline entries and finalists.</p>
            </section>
        @else
            @php
                $totals = $report['totals'];
                $unknown = $totals['applications'] - $totals['screened'] - $totals['plain'];
            @endphp
            <div class="analytics-metrics recruiting-summary">
                @foreach ([
                    ['document-check', 'blue', 'Screening completion', 'completed', 'starts', 'forms submitted'],
                    ['clock', 'amber', 'Est. abandonment', 'abandoned', 'starts', 'unfinished after 24 hours'],
                    ['calendar-days', 'purple', 'Application to interview', 'interviewed', 'applications', 'applicants interviewed'],
                    ['check-circle', 'green', 'Finalist to hire', 'hired', 'finalists', 'finalists hired'],
                ] as [$icon, $tone, $label, $part, $base, $detail])
                    <div class="portal-metric">
                        <span class="metric-symbol {{ $tone }}"><flux:icon :icon="$icon" class="size-5"/></span>
                        <span>{{ $label }}<strong>{{ Analytics::rate($totals[$part], $totals[$base]) }}</strong>
                            <small>{{ number_format($totals[$part]) }} of {{ number_format($totals[$base]) }} {{ $detail }}</small>
                        </span>
                    </div>
                @endforeach
            </div>
            <div class="analytics-panels">
                <section class="portal-section">
                    <header class="portal-section-title">
                        <h2><flux:icon.inbox class="size-5"/> Quick Apply results</h2>
                        <a class="em-link" href="{{ route('employer.applicants.index', $listingFilter) }}">Applicants →</a>
                    </header>
                    <div class="overflow-x-auto">
                        <table class="recruiting-stages" aria-label="Interview conversion by application form">
                            <thead><tr><th scope="col">Form</th><th scope="col">Applied</th><th scope="col">Interviewed</th><th scope="col">Rate</th></tr></thead>
                            <tbody>
                                @foreach ([
                                    ['With screening', $totals['screened'], $totals['screened_interviews']],
                                    ['Without screening', $totals['plain'], $totals['plain_interviews']],
                                    ['Unknown', $unknown, $totals['interviewed'] - $totals['screened_interviews'] - $totals['plain_interviews']],
                                ] as [$label, $applied, $met])
                                    @continue($label === 'Unknown' && !$unknown)
                                    <tr>
                                        <th scope="row">{{ $label }}</th>
                                        <td>{{ number_format($applied) }}</td>
                                        <td>{{ number_format($met) }}</td>
                                        <td><div class="recruiting-bar">
                                            <span aria-hidden="true"><i style="width: {{ 100 * $met / max(1, $applied) }}%"></i></span>
                                            <span>{{ Analytics::rate($met, $applied) }}</span>
                                        </div></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="recruiting-caption">We count each application submitted in this period once, excluding withdrawals. Interviewed means at least one completed interview. Screening includes questions or qualification prompts. Older forms may have an unknown type.</p>
                </section>
                <section class="portal-section">
                    <header class="portal-section-title"><h2><flux:icon.document-text class="size-5"/> Screening forms</h2></header>
                    <div class="recruiting-outcomes">
                        @foreach (['completed' => ['Submitted','accepted'], 'pending' => ['Open under 24 hours','pending'], 'abandoned' => ['Likely abandoned','withdrawn']] as $key => [$label,$tone])
                            <div class="recruiting-outcome"><i class="{{ $tone }}" aria-hidden="true"></i><span>{{ $label }}</span><strong>{{ number_format($totals[$key]) }}</strong></div>
                        @endforeach
                    </div>
                    <p class="recruiting-caption">We count each browser session once per position. After 24 hours without a submission, we estimate abandonment. Switching devices or sessions can inflate this estimate.</p>
                </section>
            </div>
            <div class="analytics-panels">
                <section class="portal-section">
                    <header class="portal-section-title">
                        <h2><flux:icon.clock class="size-5"/> Time in stage</h2>
                        <a class="em-link" href="{{ route('employer.pipeline.index', $listingFilter) }}">Pipeline →</a>
                    </header>
                    <div class="overflow-x-auto">
                        <table class="recruiting-stages" aria-label="Time in each active pipeline stage">
                            <thead><tr><th scope="col">Stage</th><th scope="col">Visits ended</th><th scope="col">Avg. stay</th><th scope="col">Active</th><th scope="col">Avg. age</th></tr></thead>
                            <tbody>
                                @foreach ($report['stages'] as $key => $stage)
                                    @continue(in_array($key, ['rejected', 'hired'], true))
                                    <tr>
                                        <th scope="row">{{ $stage['label'] }}</th>
                                        <td>{{ $stage['visits'] }}</td>
                                        <td>{{ Analytics::average($stage['seconds'], $stage['visits']) }}</td>
                                        <td>{{ $stage['current'] }}</td>
                                        <td>{{ Analytics::average($stage['waitingSeconds'], $stage['current']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="recruiting-caption">For cards added during this period, average stay includes each completed visit. Average age shows how long candidates have been in their current stage.</p>
                </section>
                <section class="portal-section">
                    <header class="portal-section-title">
                        <h2><flux:icon.user-group class="size-5"/> Hiring decisions</h2>
                        @can('applications.own.update')
                            <a class="em-link" href="{{ route('employer.finalists.index', $listingFilter) }}">Finalists →</a>
                        @endcan
                    </header>
                    <div class="recruiting-outcomes">
                        @foreach (\App\Models\Finalist::STATUSES as $status => $label)
                            <div class="recruiting-outcome">
                                <i class="{{ ['review'=>'pending','hold'=>'withdrawn','offer'=>'accepted','pass'=>'declined','removed'=>'expired'][$status] }}" aria-hidden="true"></i>
                                <span>{{ $label }}</span><strong>{{ number_format($totals[$status]) }}</strong>
                            </div>
                        @endforeach
                    </div>
                    <p class="recruiting-caption">{{ $totals['submitted'] }} of {{ $totals['requested'] }} team evaluations submitted across all rounds, excluding canceled requests. Each finalist first nominated in this period appears under their current decision. Only confirmed hires count toward conversion.</p>
                </section>
            </div>
            @if ($comparison->isNotEmpty() && !$listing)
                <section class="portal-section" id="positions">
                    <header class="portal-section-title"><h2><flux:icon.chart-bar class="size-5"/> Results by position</h2></header>
                    <div class="overflow-x-auto">
                        <table class="recruiting-stages" aria-label="Screening and hiring by position">
                            <thead><tr><th scope="col">Position</th><th scope="col">Submitted</th><th scope="col">Est. abandonment</th><th scope="col">Interviewed</th><th scope="col">Interviewed after screening</th><th scope="col">Hired</th></tr></thead>
                            <tbody>
                                @foreach ($comparison as $id => $row)
                                    <tr>
                                        <th scope="row" class="wrap-anywhere">
                                            <a class="em-link" href="{{ route('employer.analytics.screening', ['company'=>$company->id, 'listing'=>$id, 'days'=>$days]) }}">{{ $jobs[$id]->title }} · #{{ $id }}</a>
                                        </th>
                                        @foreach (['completed'=>'starts','abandoned'=>'starts','interviewed'=>'applications','screened_interviews'=>'screened','hired'=>'finalists'] as $part => $base)
                                            <td>{{ Analytics::rate($row[$part], $row[$base]) }}<span class="recruiting-count whitespace-nowrap">{{ $row[$part] }} of {{ $row[$base] }}</span></td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="recruiting-caption">Select a position for details. Submission and abandonment rates use screening starts. Compare the interview rate across all available applications with the rate for screened forms alone. Hire rates use finalists. A dash means there are no records to measure.</p>
                </section>
                @if ($comparison->hasPages())<div class="mt-4">{{ $comparison->links() }}</div>@endif
            @elseif ($listing)
                <a class="em-link" href="{{ route('employer.analytics.screening', ['company'=>$company->id,'days'=>$days]) }}">← All positions at {{ $company->name }}</a>
            @endif
        @endif
    </div>
</x-employer.layout>
