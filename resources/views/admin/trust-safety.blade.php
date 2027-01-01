@php
    use App\Services\LaunchAnalytics;
    $percent = fn ($value) => $value === null ? '—' : number_format($value, 1).'%';
    $moderator = auth()->user()->can(['users.view', 'users.moderate']);
@endphp
<x-employer.layout :title="'Trust & safety analytics'">
    <div class="analytics platform-analytics revenue subscription-report growth-report">
        @include('admin.analytics-header', ['heading' => 'Trust & safety analytics'])
        <dl class="analytics-metrics">
            @foreach ([
                ['flag', 'Reports received', number_format($current['reports']['received']), number_format($previous['reports']['received'])],
                ['clock', 'Average resolution time', LaunchAnalytics::duration($current['reports']['seconds']), LaunchAnalytics::duration($previous['reports']['seconds'])],
                ['users', 'Accounts with repeat violations', number_format($current['violations']['repeats']), number_format($previous['violations']['repeats'])],
                ['scale', 'Appeal acceptance rate', $percent($current['appealRate']), $percent($previous['appealRate'])],
            ] as [$icon, $label, $value, $prior])
                <div class="revenue-total">
                    <dt><flux:icon :icon="$icon" class="size-5"/> {{ $label }}</dt>
                    <dd><strong>{{ $value }}</strong></dd>
                    <dd><small>Prior {{ $prior }}</small></dd>
                </div>
            @endforeach
        </dl>

        @include('admin.analytics-trends', ['heading' => 'Reports and case activity', 'section' => 'safety', 'icon' => 'chart-bar'])

        <div class="analytics-panels mt-[22px]">
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.flag class="size-5"/> Report volume and resolution</h2>
                    @if ($moderator)
                        <a href="{{ route('admin.profile-reports.index') }}">Content moderation <flux:icon.arrow-right class="size-4"/></a>
                    @endif
                </header>
                <table aria-label="Reports by source">
                    <thead>
                        <tr><th scope="col">Source</th><th scope="col">Received</th><th scope="col">Resolved</th><th scope="col">Avg. time</th><th scope="col">Open now</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($channels as $key => $label)
                            @php($row = $current['byChannel'][$key])
                            <tr>
                                <th scope="row">{{ $label }}</th>
                                <td data-label="Received">{{ number_format($row['received']) }}</td>
                                <td data-label="Resolved">{{ number_format($row['resolved']) }}</td>
                                <td data-label="Avg. time">{{ LaunchAnalytics::duration($row['seconds']) }}</td>
                                <td data-label="Open now">{{ number_format($openReports['byChannel'][$key] ?? 0) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="subscription-note">Resolved counts include earlier reports closed this period. Average time runs from submission to closure. Open counts cover all dates.</p>
                <div class="em-row px-5 pb-4">
                    @can('messages.moderate')<a class="em-link" href="{{ route('admin.message-reports.index') }}">Message reports →</a>@endcan
                    @can('jobs.moderate')<a class="em-link" href="{{ route('admin.reports.index') }}">Reported jobs →</a>@endcan
                </div>
            </section>
            <section class="portal-section">
                <header class="portal-section-title"><h2><flux:icon.inbox class="size-5"/> Outstanding work</h2><span class="platform-now">Now</span></header>
                <dl class="revenue-rates">
                    @foreach (['Open reports' => $openReports, 'Open disputes and appeals' => $openCases] as $label => $queue)
                        <div>
                            <dt>{{ $label }}</dt>
                            <dd>{{ $queue['count'] ? 'Oldest open for '.LaunchAnalytics::duration($queue['age']) : 'Queue clear' }}</dd>
                            <dd>{{ number_format($queue['count']) }}</dd>
                        </div>
                    @endforeach
                    <div><dt>Active content holds</dt><dd>Profiles and projects</dd><dd>{{ number_format($holds) }}</dd></div>
                </dl>
                <p class="subscription-note">An ownership claim also opens a project report. A moderation appeal links to an existing report. These queues can overlap.</p>
            </section>
        </div>

        <div class="analytics-panels">
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.scale class="size-5"/> Dispute and appeal outcomes</h2>
                    @if ($moderator)
                        <a href="{{ route('admin.disputes.index') }}">Review cases <flux:icon.arrow-right class="size-4"/></a>
                    @endif
                </header>
                <table aria-label="Outcomes by case type">
                    <thead>
                        <tr><th scope="col">Case type</th><th scope="col">Filed</th><th scope="col">Accepted</th><th scope="col">Declined</th><th scope="col">No action</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($kinds as $key => $label)
                            @php($row = $current['byKind'][$key])
                            <tr>
                                <th scope="row">
                                    {{ $label }}
                                    <small class="block font-normal">Avg. time {{ LaunchAnalytics::duration($row['seconds']) }} · {{ number_format($openCases['byChannel'][$key] ?? 0) }} open now</small>
                                </th>
                                <td data-label="Filed">{{ number_format($row['received']) }}</td>
                                <td data-label="Accepted">{{ number_format($row['accepted']) }}</td>
                                <td data-label="Declined">{{ number_format($row['declined']) }}</td>
                                <td data-label="No action">{{ number_format($row['closed']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="subscription-note">Outcomes use the date of the final decision. The appeal acceptance rate includes only accepted and declined moderation appeals. A dash means there were no eligible decisions.</p>
            </section>
            <section class="portal-section">
                <header class="portal-section-title"><h2><flux:icon.shield-check class="size-5"/> Confirmed violations</h2></header>
                <dl class="revenue-rates">
                    @foreach (['total' => 'Confirmed findings', 'members' => 'Accounts involved', 'repeats' => 'Accounts with 2 or more'] as $key => $label)
                        <div>
                            <dt>{{ $label }}</dt>
                            <dd>Prior {{ number_format($previous['violations'][$key]) }}</dd>
                            <dd>{{ number_format($current['violations'][$key]) }}</dd>
                        </div>
                    @endforeach
                </dl>
                <p class="subscription-note">Repeat counts use distinct message or content reports confirmed for the same account within the period. Earlier content reviews without an explicit finding are excluded.</p>
            </section>
        </div>

        <section class="portal-section">
            <header class="portal-section-title"><h2><flux:icon.chart-bar class="size-5"/> Top profile and portfolio report reasons</h2></header>
            <ol>
                @forelse ($topReasons as $label => $count)
                    <li>
                        <span>{{ $loop->iteration }}</span>
                        <div>{{ $label }}
                            <div class="plan-share" aria-hidden="true"><span style="width: {{ 100 * $count / $topReasons->first() }}%"></span></div>
                        </div>
                        <strong>{{ number_format($count) }}</strong>
                    </li>
                @empty
                    <li>No profile or portfolio reports received in this period.</li>
                @endforelse
            </ol>
        </section>
    </div>
</x-employer.layout>
