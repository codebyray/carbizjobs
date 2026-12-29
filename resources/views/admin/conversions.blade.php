<x-employer.layout title="Employer conversions">
    @php
        $number = fn ($n) => number_format($n);
        $percent = fn ($n, $total) => $total ? number_format(100 * $n / $total, 1).'%' : '—';
        $ratio = fn ($n, $total) => $number($n).' of '.$number($total);
        $stages = [
            'signups' => 'Employer accounts created',
            'verified' => 'Email verified',
            'setup' => 'Company added',
            'drafted' => 'First listing created',
            'submitted' => 'Submitted for review',
            'published' => 'First job published',
        ];
    @endphp
    <div class="analytics platform-analytics revenue subscription-report">
        @include('admin.analytics-header', ['heading' => 'Employer conversions'])
        <div class="em-heading">
            <h2>From pricing to renewal</h2>
            <span class="plan-pill">{{ $live ? 'Live billing' : 'Test billing' }}</span>
        </div>
        <dl class="analytics-metrics">
            @foreach ([
                ['Pricing action rate', 'clicks', 'views', 'visits', 'cursor-arrow-rays'],
                ['First job published', 'published', 'signups', 'employers', 'briefcase'],
                ['Free to paid', 'converted', 'companies', 'companies', 'credit-card'],
                ['Renewal retention', 'renewed', 'due', 'terms due', 'arrow-path'],
            ] as [$label, $key, $base, $unit, $icon])
                <div @class(['revenue-total', 'revenue-net' => $key === 'published'])>
                    <dt><flux:icon :icon="$icon" class="size-5"/> {{ $label }}</dt>
                    <dd><strong>{{ $percent($current[$key], $current[$base]) }}</strong></dd>
                    <dd><small>{{ $ratio($current[$key], $current[$base]) }} {{ $unit }}</small></dd>
                    <dd><small>Prior {{ $percent($previous[$key], $previous[$base]) }}</small></dd>
                </div>
            @endforeach
        </dl>

        <div class="analytics-panels">
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.users class="size-5"/> Employer onboarding</h2>
                    <span class="platform-context">{{ $number($current['signups']) }} new accounts</span>
                </header>
                <table aria-label="Progress by employer registration period">
                    <thead>
                        <tr><th scope="col">Milestone</th><th scope="col">Employers</th><th scope="col">Share</th><th scope="col">Prior</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($stages as $key => $label)
                            <tr>
                                <th scope="row">{{ $label }}
                                    <div class="plan-share" aria-hidden="true"><span style="width: {{ 100 * $current[$key] / max(1, $current['signups']) }}%"></span></div>
                                </th>
                                <td data-label="Employers">{{ $number($current[$key]) }}</td>
                                <td data-label="Share">{{ $percent($current[$key], $current['signups']) }}</td>
                                <td data-label="Prior">{{ $percent($previous[$key], $previous['signups']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="subscription-note">Each employer counts once per milestone. Publication completes onboarding. Both groups show progress to date, so earlier signups have had more time to finish.</p>
            </section>
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.cursor-arrow-rays class="size-5"/> Pricing engagement</h2>
                    <span class="platform-context">{{ $number($current['views']) }} visits</span>
                </header>
                <div class="source-list">
                    @foreach (['annual' => 'Selected annual billing', 'comparisons' => 'Opened or viewed comparison', 'free_clicks' => 'Clicked a free plan button', 'paid_clicks' => 'Clicked a paid plan button'] as $key => $label)
                        <div>
                            <div class="gap-2"><strong>{{ $label }}</strong><b class="shrink-0">{{ $number($current[$key]) }} · {{ $percent($current[$key], $current['views']) }}</b></div>
                            <div class="source-track" aria-hidden="true"><span style="width: {{ 100 * $current[$key] / max(1, $current['views']) }}%"></span></div>
                        </div>
                    @endforeach
                </div>
                <p class="subscription-note">One visit per session per UTC day. A free or paid plan click counts once toward the action rate. Interactions require JavaScript.</p>
            </section>
        </div>

        <div class="analytics-panels">
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.chart-bar class="size-5"/> Registration and billing</h2>
                    <a href="{{ route('admin.analytics.subscriptions', ['days' => $days]) }}">Subscriptions <flux:icon.arrow-right class="size-4"/></a>
                </header>
                <table aria-label="Registration and billing conversion rates">
                    <thead>
                        <tr><th scope="col">Outcome</th><th scope="col">Completed</th><th scope="col">Rate</th><th scope="col">Prior</th></tr>
                    </thead>
                    <tbody>
                        @foreach ([
                            ['Guest pricing visit to employer signup', 'pricing_signups', 'guests'],
                            ['Employer registration page to signup', 'completions', 'opens'],
                            ['Submitting employers who published', 'published', 'submitted'],
                            ['Free company to paid plan', 'converted', 'companies'],
                            ['Paid terms renewed', 'renewed', 'due'],
                        ] as [$label, $key, $base])
                            <tr>
                                <th scope="row">{{ $label }}</th>
                                <td data-label="Completed">{{ $ratio($current[$key], $current[$base]) }}</td>
                                <td data-label="Rate">{{ $percent($current[$key], $current[$base]) }}</td>
                                <td data-label="Prior">{{ $percent($previous[$key], $previous[$base]) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="subscription-note">Signups must follow the visit in the same session and UTC day. Registration visits count pages opened with Employer selected.</p>
                <p class="subscription-note">Free to paid counts new companies with a verified subscription payment to date. Companies with complimentary access are excluded. Retention counts paid terms due during the period that have renewed, including late payments.</p>
            </section>
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.chat-bubble-left-right class="size-5"/> Cancellation reasons</h2>
                    <span class="platform-context">{{ $number($current['cancellations']) }} requests</span>
                </header>
                @if ($current['cancellations'])
                    <ol>
                        @foreach ($current['reasons'] as $reason => $count)
                            <li>
                                <div>{{ $reason }}<small>{{ $number($count) }} {{ Str::plural('request', $count) }}</small></div>
                                <strong>{{ $percent($count, $current['cancellations']) }}</strong>
                            </li>
                        @endforeach
                    </ol>
                @else
                    <p class="subscription-note">No cancellation requests in this period.</p>
                @endif
                <p class="subscription-note">{{ $number($current['resumed']) }} resumed renewal. Prior period had {{ $number($previous['cancellations']) }} requests and {{ $number($previous['resumed']) }} resumptions. Requests include scheduled cancellations while access is still active.</p>
            </section>
        </div>
        <p class="text-sm">A dash means there were no eligible records. Visit, renewal and cancellation tracking begins when this report is installed.</p>
    </div>
</x-employer.layout>
