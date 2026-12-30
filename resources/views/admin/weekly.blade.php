<x-employer.layout title="Weekly digest">
    <div class="analytics platform-analytics weekly">
        <div class="em-heading">
            <div>
                <h1>Weekly digest</h1>
                <p>{{ $dates }} UTC · Compared with the previous week</p>
            </div>
            <div class="em-row">
                <nav class="analytics-period" aria-label="Reporting week">
                    @if ($week->subWeek() >= $earliest)
                        <a href="{{ route('admin.analytics.weekly', ['week' => $week->subWeek()->toDateString()]) }}" aria-label="Previous week"><flux:icon.chevron-left class="size-4"/></a>
                    @endif
                    <a href="{{ route('admin.analytics.weekly') }}" @if ($week == $latest) aria-current="page" @endif>Latest week</a>
                    @if ($week < $latest)
                        <a href="{{ route('admin.analytics.weekly', ['week' => $week->addWeek()->toDateString()]) }}" aria-label="Next week"><flux:icon.chevron-right class="size-4"/></a>
                    @endif
                </nav>
                <a href="{{ route('notifications.preferences') }}" class="em-btn"><flux:icon.adjustments-horizontal class="size-4"/> Preferences</a>
            </div>
        </div>
        @include('admin.analytics-tabs')

        @php($icons = ['Growth' => 'arrow-trending-up', 'Acquisition and referrals' => 'megaphone', 'Launch performance' => 'chart-bar', 'Listing activity' => 'briefcase', 'Search demand' => 'magnifying-glass', 'Upgrade revenue' => 'banknotes'])
        <div class="weekly-grid">
            @foreach ($sections as $heading => $metrics)
                <section class="portal-section">
                    <header class="portal-section-title">
                        <h2><flux:icon :icon="$icons[$heading]" class="size-5"/> {{ $heading }}</h2>
                    </header>
                    <table aria-label="{{ $heading }}">
                        <thead>
                            <tr><th scope="col">Metric</th><th scope="col">Week</th><th scope="col">Prior</th><th scope="col">Change</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($metrics as $metric)
                                <tr>
                                    <th scope="row">{{ $metric['label'] }}</th>
                                    <td><strong>{{ $metric['value'] }}</strong></td>
                                    <td>{{ $metric['prior'] }}</td>
                                    <td @class(['up' => $metric['direction'] > 0, 'down' => $metric['direction'] < 0])>{{ $metric['change'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if ($heading === 'Search demand' && $opportunity)
                        <p class="weekly-note"><strong>Search gap</strong> · {{ $opportunity }}</p>
                    @elseif ($heading === 'Acquisition and referrals')
                        <p class="weekly-note">Conversions follow the visit date through the end of the reporting week. Referral events count separately.
                            @isset($metrics['signupCost']) Costs cover only campaign dates with recorded spend. @endisset
                            <a href="{{ route('admin.analytics.growth', ['days' => 7]) }}">Open growth analytics →</a>
                        </p>
                    @elseif ($heading === 'Launch performance')
                        <p class="weekly-note">Invitation and setup progress is current. Rate changes are in percentage points.
                            <a href="{{ route('admin.analytics.launch', ['days' => 7]) }}">Open launch analytics →</a>
                        </p>
                    @elseif ($heading === 'Upgrade revenue')
                        <p class="weekly-note">Net revenue is gross sales less refunds, before fees. Partner revenue is separate.</p>
                    @endif
                </section>
            @endforeach
        </div>

        @if ($reviews || $health)
            <div class="weekly-heading">
                <h2>Current priorities</h2>
                <span class="platform-context">Checked {{ $checked }}</span>
            </div>
            <div class="weekly-grid">
                @if ($reviews)
                    <section class="portal-section">
                        <header class="portal-section-title">
                            <h2><flux:icon.clipboard-document-check class="size-5"/> Review queues</h2>
                        </header>
                        @foreach ($reviews as [$label, $count, $url])
                            <div class="health-line">
                                <a href="{{ $url }}">{{ $label }} <flux:icon.arrow-right class="size-4"/></a>
                                <strong>{{ number_format($count) }}</strong>
                            </div>
                        @endforeach
                    </section>
                @endif
                @if ($health)
                    <section class="portal-section">
                        <header class="portal-section-title">
                            <h2><flux:icon.signal class="size-5"/> Platform health</h2>
                            <a href="{{ route('admin.analytics.health') }}">All checks <flux:icon.arrow-right class="size-4"/></a>
                        </header>
                        <div class="health-line">
                            <strong>{{ $health['count'] ? $health['count'].' '.Str::plural('check', $health['count']).' requiring attention' : 'No active warnings' }}</strong>
                        </div>
                        @foreach ($health['items'] as $issue)
                            <div class="health-line"><span>{{ $issue }}</span></div>
                        @endforeach
                    </section>
                @endif
            </div>
        @endif
    </div>
</x-employer.layout>
