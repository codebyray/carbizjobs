@php
    use App\Services\LaunchAnalytics;
    use App\Services\RecruitingAnalytics;
    $route = 'candidate.insights.index';
    $channels = array_filter(['inbox' => 'inbox', 'mail' => 'email'], fn ($channel) => $topic->enabled(auth()->user(), $channel), ARRAY_FILTER_USE_KEY);
@endphp
<x-employer.layout title="Job search insights">
    <div class="analytics platform-analytics revenue">
        <div class="em-heading">
            <div>
                <h1>Job search insights</h1>
                @can('use-interviews')
                    <a class="em-link text-sm me-3" href="{{ route('interviews.readiness', ['days' => $days]) }}">Interview readiness →</a>
                @endcan
                @can('profile.own.view')
                    <a class="em-link text-sm me-3" href="{{ route('candidate.applications.readiness', ['days' => $days]) }}">Application readiness →</a>
                    <a class="em-link text-sm" href="{{ route('candidate.portfolio.analytics', ['days' => $days]) }}">Portfolio insights →</a>
                @endcan
                <p>{{ $start->format('M j, Y') }} – {{ $end->format('M j, Y') }} Eastern · Only visible to you</p>
            </div>
            <nav class="analytics-period" aria-label="Reporting period">
                @foreach ([7, 30, 90] as $length)
                    <a href="{{ route($route, ['days' => $length]) }}" @if (!$week && $days === $length) aria-current="page" @endif>{{ $length }} days</a>
                @endforeach
                <a href="{{ route($route, ['week' => $lastWeek->toDateString()]) }}" @if ($week?->equalTo($lastWeek)) aria-current="page" @endif>Last week</a>
            </nav>
        </div>

        @if ($counts['sent'])
            <div class="em-heading">
                <div>
                    <h2>Quick Apply results</h2>
                    <p>{{ $counts['sent'] }} {{ Str::plural('application', $counts['sent']) }} sent · {{ $counts['eligible'] - $counts['responses'] }} awaiting a response · {{ $counts['hires'] }} {{ Str::plural('hire', $counts['hires']) }}</p>
                </div>
                <a class="em-btn primary" href="{{ route('candidate.actions.index') }}"><flux:icon.clipboard-document-list class="size-4"/> Open action center</a>
            </div>
            <dl class="analytics-metrics">
                @foreach ([
                    ['envelope', 'Response rate', RecruitingAnalytics::rate($counts['responses'], $counts['eligible']), $counts['responses'].' of '.$counts['eligible'].' eligible'],
                    ['clock', 'Median first response', $counts['median'] === 86400 ? '1 day' : LaunchAnalytics::duration($counts['median']), $counts['responses'] ? 'Time from submission' : 'No responses yet'],
                    ['calendar-days', 'Interview invite rate', RecruitingAnalytics::rate($counts['invites'], $counts['sent']), $counts['invites'].' of '.$counts['sent'].' sent'],
                    ['document-text', 'Offer rate', RecruitingAnalytics::rate($counts['offers'], $counts['sent']), $counts['offers'].' of '.$counts['sent'].' sent'],
                ] as [$icon, $label, $value, $detail])
                    <div class="revenue-total">
                        <dt><flux:icon :icon="$icon" class="size-5"/> {{ $label }}</dt>
                        <dd><strong>{{ $value }}</strong></dd>
                        <dd><small>{{ $detail }}</small></dd>
                    </div>
                @endforeach
            </dl>
            <p class="platform-context mb-5">These rates cover applications sent in this period and outcomes by its end. Messages, invitations, offers and decisions count as responses. Views don’t. @if ($counts['withdrawn']) We excluded {{ $counts['withdrawn'] }} {{ Str::plural('application', $counts['withdrawn']) }} withdrawn before a reply from the response rate. @endif</p>
        @else
            <section class="em-card em-empty mb-5">
                <flux:icon.paper-airplane class="size-8"/>
                <h2>No Quick Apply submissions in this period</h2>
                <p>Send a Quick Apply application to start measuring response, interview and offer rates.</p>
                <a class="em-btn primary" href="{{ route('jobs.index') }}">Find jobs <flux:icon.arrow-right class="size-4"/></a>
            </section>
        @endif

        @if ($hasActivity || array_sum(array_column($series, 'previous')))
            @include('admin.analytics-trends', ['heading' => 'Daily activity', 'icon' => 'chart-bar', 'section' => 'job-search'])
            <p class="platform-context mt-3">Select a metric to compare with the previous {{ $days }} days. Activity includes updates on older submissions. Other applications use the applied date in your private tracker and stay out of Quick Apply rates.</p>
        @endif

        <section class="portal-section mt-6">
            <header class="portal-section-title">
                <h2><flux:icon.calendar-days class="size-5"/> Weekly job search summary</h2>
            </header>
            <div class="em-heading p-5">
                <div>
                    <strong>{{ $channels ? 'On · '.implode(' and ', $channels) : 'Off' }}</strong>
                    <p>Get last week’s counts on Mondays at 9:15 a.m. Eastern. We skip quiet weeks and leave out names and notes.</p>
                </div>
                <a class="em-btn" href="{{ route('notifications.preferences') }}#topic-{{ $topic->value }}"><flux:icon.bell class="size-4"/> Summary preferences</a>
            </div>
        </section>
        <div class="em-row mt-5">
            <a class="em-btn" href="{{ route('candidate.applications.board') }}"><flux:icon.view-columns class="size-4"/> Job workspace</a>
            <a class="em-btn" href="{{ route('candidate.submissions.index') }}"><flux:icon.paper-airplane class="size-4"/> Submitted applications</a>
        </div>
    </div>
</x-employer.layout>
