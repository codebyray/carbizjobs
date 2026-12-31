@php
    use App\Services\LaunchAnalytics;
    use App\Services\VerificationEngagement;
@endphp
<x-employer.layout title="Verification analytics">
    @php
        $number = fn ($value) => $value === null ? '—' : number_format($value);
        $percent = fn ($count, $base) => $base ? number_format(LaunchAnalytics::rate($count, $base), 1).'%' : '—';
        $rate = fn ($period, $outcome) => $percent($period['outcomes'][$outcome], $period['final']);
    @endphp
    <div class="analytics platform-analytics revenue subscription-report">
        @include('admin.analytics-header', ['heading' => 'Verification analytics'])

        <dl class="analytics-metrics">
            @foreach ([
                ['users', 'Review participants', $number($current['candidates']), $number($previous['candidates'])],
                ['clock', 'Average turnaround', LaunchAnalytics::duration($current['seconds']), LaunchAnalytics::duration($previous['seconds'])],
                ['check-circle', 'Approval rate', $rate($current, 'approved'), $rate($previous, 'approved')],
                ['x-circle', 'Decline rate', $rate($current, 'declined'), $rate($previous, 'declined')],
            ] as [$icon, $label, $value, $prior])
                <div class="revenue-total">
                    <dt><flux:icon :icon="$icon" class="size-5"/> {{ $label }}</dt>
                    <dd><strong>{{ $value }}</strong></dd>
                    <dd><small>Prior {{ $prior }}</small></dd>
                </div>
            @endforeach
        </dl>

        @include('admin.analytics-trends', ['section' => 'verification', 'icon' => 'chart-bar', 'heading' => 'Review activity'])

        <div class="analytics-panels mt-[22px]">
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.academic-cap class="size-5"/> Review volume and turnaround</h2>
                    @can('certifications.review')
                        <a href="{{ route('admin.certification-reviews.index') }}">Review queue <flux:icon.arrow-right class="size-4"/></a>
                    @endcan
                </header>
                <table aria-label="Review activity by request type">
                    <thead>
                        <tr><th scope="col">Request type</th><th scope="col">Requests</th><th scope="col">Decisions</th><th scope="col">Average time</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($current['types'] as $type)
                            <tr>
                                <th scope="row">{{ $type['label'] }}</th>
                                <td data-label="Requests">{{ $number($type['requests']) }}</td>
                                <td data-label="Decisions">{{ $number($type['decisions']) }}</td>
                                <td data-label="Average time">{{ LaunchAnalytics::duration($type['seconds']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="subscription-note">Requests use the submission date. Decisions use the review date, including earlier requests completed in this period. Turnaround measures elapsed time from submission to staff response.</p>
                <p class="subscription-note"><strong>{{ $number($snapshot['pending']) }} pending now</strong>
                    @if ($snapshot['pending']) · Oldest request waiting {{ LaunchAnalytics::duration($snapshot['age']) }} @endif
                </p>
            </section>

            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.clipboard-document-check class="size-5"/> Staff decisions</h2>
                </header>
                <dl class="revenue-rates">
                    @foreach (['approved' => 'Approved', 'declined' => 'Declined', 'needs_info' => 'More information requested'] as $key => $label)
                        <div>
                            <dt>{{ $label }}</dt>
                            <dd>Prior {{ $number($previous['outcomes'][$key]) }}</dd>
                            <dd>{{ $number($current['outcomes'][$key]) }}</dd>
                        </div>
                    @endforeach
                </dl>
                <p class="subscription-note">Approval and decline rates use the {{ $number($current['final']) }} final {{ Str::plural('decision', $current['final']) }} in this period. Requests for more information count toward decision volume and turnaround.</p>
            </section>
        </div>

        <div class="grid gap-5 xl:grid-cols-2">
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.users class="size-5"/> Candidate participation</h2>
                    <span class="platform-now">Now</span>
                </header>
                <dl class="revenue-rates">
                    <div>
                        <dt>Eligible candidates</dt>
                        <dd>Current ASE credential with a document</dd>
                        <dd>{{ $number($snapshot['eligible']) }}</dd>
                    </div>
                    <div>
                        <dt>Requested review</dt>
                        <dd>{{ $snapshot['eligible'] ? $percent($snapshot['participating'], $snapshot['eligible']).' of eligible candidates' : 'No eligible candidates' }}</dd>
                        <dd>{{ $number($snapshot['participating']) }}</dd>
                    </div>
                    <div>
                        <dt>Sharing a reviewed badge</dt>
                        <dd>Visible to approved employers</dd>
                        <dd>{{ $number($snapshot['sharing']) }}</dd>
                    </div>
                </dl>
                <p class="subscription-note">Each active candidate counts once. Participation includes pending requests and staff decisions on current credentials. A badge means staff reviewed a document. It does not confirm issuer verification.</p>
            </section>

            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.building-office class="size-5"/> Employer engagement</h2>
                </header>
                <table aria-label="Unique approved employers by action">
                    <thead><tr><th scope="col">Action</th><th scope="col">Employers</th><th scope="col">Prior</th></tr></thead>
                    <tbody>
                        @foreach (VerificationEngagement::ACTIONS as $key => $label)
                            <tr>
                                <th scope="row">{{ $label }}</th>
                                <td data-label="Employers">{{ $number($current['employers'][$key] ?? null) }}</td>
                                <td data-label="Prior">{{ $number($previous['employers'][$key] ?? null) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="subscription-note">Each approved employer account counts once per action per period. A visible badge at the time of an action does not establish why the employer acted.</p>
                @if ($tracking > $start->subDays($days))
                    <p class="subscription-note" role="note">Employer tracking began {{ $tracking->format('M j, Y · H:i') }} UTC. Periods spanning this date have partial coverage. Earlier periods show a dash.</p>
                @endif
            </section>
        </div>
    </div>
</x-employer.layout>
