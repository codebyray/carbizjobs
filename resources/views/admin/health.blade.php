<x-employer.layout title="Platform health">
    <div class="analytics platform-analytics health">
        <div class="em-heading">
            <div>
                <h1>Platform health</h1>
                <p>Checked {{ now('UTC')->format('M j, Y · H:i:s') }} UTC</p>
            </div>
            <div class="em-row">
                <a class="em-btn" href="{{ route('admin.launch') }}"><flux:icon.rocket-launch class="size-4"/> Launch readiness</a>
                @can('viewHorizon')
                    <a class="em-btn primary" href="{{ route('horizon.index') }}" target="_blank" rel="noopener">
                        <flux:icon.queue-list class="size-4"/> Horizon <flux:icon.arrow-up-right class="size-4"/>
                    </a>
                @endcan
                <a class="em-btn" href="{{ route('admin.analytics.health', ['days' => $days]) }}"><flux:icon.arrow-path class="size-4"/> Refresh checks</a>
            </div>
        </div>
        @include('admin.analytics-tabs')

        <section class="portal-section health-actions">
            <header class="portal-section-title">
                <h2>
                    @if ($issues)
                        <flux:icon.exclamation-triangle class="size-5"/>
                        {{ count($issues) }} {{ count($issues) === 1 ? 'check needs' : 'checks need' }} attention
                    @else
                        <flux:icon.check-circle class="size-5"/> No active warnings
                    @endif
                </h2>
                <a href="{{ route('notifications.preferences') }}">Alert preferences <flux:icon.arrow-right class="size-4"/></a>
            </header>
            @foreach ($issues as $issue)
                <div class="health-line">
                    <div>
                        <strong>{{ $issue['label'] }} · {{ $issue['state'] }}</strong>
                        <p>{{ $issue['action'] }}</p>
                    </div>
                    @if ($issue['url'] ?? null)
                        <a href="{{ $issue['url'] }}">Review <flux:icon.arrow-right class="size-4"/></a>
                    @endif
                </div>
            @endforeach
        </section>

        <div class="health-checks">
            @foreach ($checks as $key => $check)
                <section class="portal-section">
                    <div>
                        <h2>{{ $check['label'] }}</h2>
                        @include('admin.health-status', ['state' => $check['state']])
                    </div>
                    <p>{{ $check['detail'] }}</p>
                </section>
            @endforeach
        </div>

        <div class="health-columns">
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.clock class="size-5"/> Scheduled tasks</h2>
                    <span class="platform-context">Latest run</span>
                </header>
                @foreach ($tasks as $task)
                    <div class="health-line">
                        <div>
                            <strong>{{ $task['label'] }}</strong>
                            <p>{{ $task['detail'] }} · {{ $task['time'] }}</p>
                        </div>
                        @include('admin.health-status', ['state' => $task['state']])
                    </div>
                @endforeach
            </section>
            <div class="health-side">
                @can('jobs.moderate')
                    <section class="portal-section">
                        <header class="portal-section-title">
                            <h2><flux:icon.arrow-path class="size-5"/> Partner feeds</h2>
                            <a href="{{ route('admin.feeds.index') }}">Manage feeds <flux:icon.arrow-right class="size-4"/></a>
                        </header>
                        @forelse ($feeds as $feed)
                            <div class="health-line">
                                <div>
                                    @if ($feed['url'])
                                        <a href="{{ $feed['url'] }}">{{ $feed['label'] }}</a>
                                    @else
                                        <strong>{{ $feed['label'] }}</strong>
                                    @endif
                                    <p>{{ $feed['detail'] }}</p>
                                </div>
                                @include('admin.health-status', ['state' => $feed['state']])
                            </div>
                        @empty
                            <p class="health-line">No enabled partner feeds.</p>
                        @endforelse
                    </section>
                @endcan
                @if ($reviews)
                    <section class="portal-section">
                        <header class="portal-section-title"><h2><flux:icon.clipboard-document-check class="size-5"/> Review queues</h2></header>
                        @foreach ($reviews as $review)
                            <div class="health-line">
                                <div>
                                    <a href="{{ $review['url'] }}">{{ $review['label'] }}</a>
                                    <p>{{ $review['detail'] }}</p>
                                </div>
                                @include('admin.health-status', ['state' => $review['state']])
                            </div>
                        @endforeach
                    </section>
                @endif
                <section class="portal-section health-info">
                    <h2>Reading these checks</h2>
                    <p>Waiting means no check-in has been recorded yet. Scheduler and worker check-ins become overdue after five minutes. Scheduled tasks show their latest result after the first run.</p>
                    <p>These checks use local records and the default queue. They cannot confirm inbox delivery or external service availability.</p>
                </section>
            </div>
        </div>

        @isset($metrics)
            <section class="portal-section health-trends" x-data="platformChart(@js($metrics), @js($dates), false)">
                <header class="portal-section-title">
                    <h2><flux:icon.chart-bar class="size-5"/> Listing trends</h2>
                    <nav class="analytics-period" aria-label="Listing trend period">
                        @foreach ([7, 30, 90] as $length)
                            <a href="{{ route('admin.analytics.health', ['days' => $length]) }}#listing-trends" @if ($days === $length) aria-current="page" @endif>{{ $length }} days</a>
                        @endforeach
                    </nav>
                </header>
                <div class="health-chart" id="listing-trends">
                    <div>
                        <p>{{ $start->format('M j, Y') }} – {{ $end->format('M j, Y') }} UTC</p>
                        @foreach ($metrics as $key => $metric)
                            <button type="button" :aria-pressed="selected === '{{ $key }}'" @click="select('{{ $key }}')">
                                <span>{{ $metric['label'] }}</span><strong>{{ number_format($metric['total']) }}</strong>
                                <small>@include('admin.analytics-change', ['reverse' => true]) vs prior {{ $days }} days</small>
                            </button>
                        @endforeach
                        <a x-show="selected === 'expired'" href="{{ route('admin.listings.index', ['status' => 'expired']) }}">Browse expired jobs →</a>
                        <a x-cloak x-show="selected === 'reports'" href="{{ route('admin.reports.index') }}">Review reported jobs →</a>
                    </div>
                    <div>
                        <span class="platform-context" x-text="metric.label + ' · ' + caption"></span>
                        @include('admin.analytics-chart', ['split' => false])
                    </div>
                </div>
                <p class="health-foot">Counts direct listings that reached expiration and reports filed on direct or partner jobs, including resolved reports. Renewals before monitoring began may have erased past expiration dates.</p>
            </section>
        @endisset
    </div>
</x-employer.layout>
