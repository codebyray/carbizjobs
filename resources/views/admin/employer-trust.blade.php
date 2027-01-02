@php
    use App\Services\LaunchAnalytics;
    $percent = fn ($rate) => $rate === null ? '—' : number_format($rate, 1).'%';
@endphp
<x-employer.layout title="Employer trust analytics">
    <div class="analytics platform-analytics revenue subscription-report growth-report">
        @include('admin.analytics-header', ['heading' => 'Employer trust analytics'])
        <dl class="analytics-metrics">
            @foreach ([
                ['shield-check', 'Verification adoption', $percent($coverage['adoption']), number_format($coverage['verified']).' of '.number_format($coverage['eligible']).' eligible now'],
                ['check-circle', 'Review completion', $percent($current['completion']), 'Prior '.$percent($previous['completion'])],
                ['clock', 'Average review time', LaunchAnalytics::duration($current['seconds']), 'Prior '.LaunchAnalytics::duration($previous['seconds'])],
                ['flag', 'Companies with repeat violations', number_format($current['violations']['repeats']), 'Prior '.number_format($previous['violations']['repeats'])],
            ] as [$icon, $label, $value, $detail])
                <div class="revenue-total">
                    <dt><flux:icon :icon="$icon" class="size-5"/> {{ $label }}</dt>
                    <dd><strong>{{ $value }}</strong></dd>
                    <dd><small>{{ $detail }}</small></dd>
                </div>
            @endforeach
        </dl>

        <div class="analytics-panels">
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.shield-check class="size-5"/> Verification decisions</h2>
                    @can('employers.verify')
                        <a href="{{ route('admin.verifications.index') }}">Review queue <flux:icon.arrow-right class="size-4"/></a>
                    @endcan
                </header>
                <table aria-label="Verification decisions by method">
                    <thead><tr><th scope="col">Method</th><th scope="col">Approved</th><th scope="col">Declined</th><th scope="col">Approval rate</th><th scope="col">Avg. review</th></tr></thead>
                    <tbody>
                        @foreach (['domain' => 'Business domain', 'manual' => 'Manual review'] as $method => $label)
                            @php($row = $current['methods'][$method])
                            <tr>
                                <th scope="row">{{ $label }}</th>
                                <td data-label="Approved">{{ number_format($row['approved']) }}</td>
                                <td data-label="Declined">{{ number_format($row['decisions'] - $row['approved']) }}</td>
                                <td data-label="Approval rate">{{ $percent(LaunchAnalytics::rate($row['approved'], $row['decisions'])) }}</td>
                                <td data-label="Avg. review">{{ LaunchAnalytics::duration($row['seconds']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="subscription-note">Review time runs from submission to decision for reviews finished in this period, including earlier requests. Adoption measures active companies with eligible owners and a current badge.</p>
            </section>
            <section class="portal-section">
                <header class="portal-section-title"><h2><flux:icon.inbox class="size-5"/> Verification requests</h2></header>
                <dl class="revenue-rates">
                    @foreach (['submitted' => 'Submitted', 'renewals' => 'Of those, renewals', 'completed' => 'Reviewed so far'] as $key => $label)
                        <div><dt>{{ $label }}</dt><dd>Prior {{ number_format($previous[$key]) }}</dd><dd>{{ number_format($current[$key]) }}</dd></div>
                    @endforeach
                    <div><dt>Awaiting review</dt><dd>All dates</dd><dd>{{ number_format($coverage['pending']) }}</dd></div>
                </dl>
                <p class="subscription-note">Completion is the share of requests submitted in each period that have received a decision so far.</p>
            </section>
        </div>

        @include('admin.analytics-trends', ['heading' => 'Suspected recruitment fraud', 'section' => 'employer-trust', 'icon' => 'chart-bar', 'reverse' => true])
        <p class="subscription-note">Job and message reports cover suspected scams, impersonation, suspicious links, payment and sensitive information requests. Support cases count upon email confirmation. Linked reports can appear in multiple channels.</p>
        <div class="analytics-panels mt-[22px]">
            <section class="portal-section">
                <header class="portal-section-title"><h2><flux:icon.users class="size-5"/> Candidate engagement</h2></header>
                <table aria-label="Candidate actions by business verification at the time">
                    <thead><tr><th scope="col">Action</th><th scope="col">Verified</th><th scope="col">Unverified</th><th scope="col">Verified share</th><th scope="col">Prior share</th></tr></thead>
                    <tbody>
                        @foreach (['view' => 'Job views', 'save' => 'Saves', 'apply_start' => 'Quick Apply starts', 'apply_submit' => 'Applications sent', 'click' => 'Outbound clicks'] as $event => $label)
                            @php($row = $current['engagement'][$event])
                            <tr>
                                <th scope="row">{{ $label }}</th>
                                <td data-label="Verified">{{ number_format($row['verified']) }}</td>
                                <td data-label="Unverified">{{ number_format($row['other']) }}</td>
                                <td data-label="Verified share">{{ $percent($row['share']) }}</td>
                                <td data-label="Prior share">{{ $percent($previous['engagement'][$event]['share']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="subscription-note">Each share shows how often a signed-in candidate’s action involved a verified business. Only named, direct listings with a recorded badge status at the time count. Samples and earlier activity without a status are excluded. A dash means no eligible data.</p>
            </section>
            <section class="portal-section">
                <header class="portal-section-title"><h2><flux:icon.flag class="size-5"/> Confirmed employer violations</h2></header>
                <dl class="revenue-rates">
                    @foreach (['total' => 'Findings', 'companies' => 'Companies', 'repeats' => 'Companies with 2 or more'] as $key => $label)
                        <div><dt>{{ $label }}</dt><dd>Prior {{ number_format($previous['violations'][$key]) }}</dd><dd>{{ number_format($current['violations'][$key]) }}</dd></div>
                    @endforeach
                </dl>
                <p class="subscription-note">Each distinct listing or employer message with a confirmed violation counts once per period. A report alone never counts against the company.</p>
                <div class="em-row px-5 pb-4">
                    @can('jobs.moderate')<a class="em-link" href="{{ route('admin.reports.index') }}">Reported jobs →</a>@endcan
                    @can('messages.moderate')<a class="em-link" href="{{ route('admin.message-reports.index') }}">Message reports →</a>@endcan
                    @can('support.manage')<a class="em-link" href="{{ route('admin.support.index') }}">Support queue →</a>@endcan
                </div>
            </section>
        </div>
    </div>
</x-employer.layout>
