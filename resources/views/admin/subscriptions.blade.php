<x-employer.layout title="Subscription analytics">
    @php
        $money = fn ($cents) => '$'.number_format($cents / 100, 2);
        $percent = fn ($value, $total) => $total ? number_format($value * 100 / $total, 1).'%' : '—';
        $paid = $queues['renewing'] + $queues['ending'];
        $labels = ['attention' => 'Needs review', 'ending' => 'Canceling', 'renewing' => 'Renewing', 'checkout' => 'In checkout'];
    @endphp
    <div class="analytics platform-analytics revenue subscription-report">
        @include('admin.analytics-header', ['heading' => 'Subscription analytics', 'periodFilters' => ['queue' => $queue], 'periodAnchor' => '#subscription-activity'])
        <div class="em-heading">
            <h2>Current subscriptions</h2>
            <span class="plan-pill">{{ $live ? 'Live billing' : 'Test billing' }} · {{ $end->format('M j, Y · H:i') }} UTC</span>
        </div>
        <dl class="analytics-metrics">
            @foreach ([
                ['Monthly recurring', $money($arr / 12), 'MRR · USD', 'banknotes'],
                ['Annual recurring', $money($arr), 'ARR · USD', 'calendar-days'],
                ['Paid subscriptions', number_format($paid), number_format($queues['renewing']).' renewing', 'credit-card'],
                ['Scheduled to end', number_format($queues['ending']), $money($endingArr / 12).' in monthly revenue', 'clock'],
            ] as [$label, $value, $detail, $icon])
                <div @class(['revenue-total', 'revenue-net' => $loop->first])>
                    <dt><flux:icon :icon="$icon" class="size-5"/> {{ $label }}</dt>
                    <dd><strong>{{ $value }}</strong></dd>
                    <dd><small>{{ $detail }}</small></dd>
                </div>
            @endforeach
        </dl>
        <div class="analytics-panels">
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.chart-bar class="size-5"/> Revenue by plan</h2>
                    <a href="{{ route('admin.plans.index') }}">Manage plans <flux:icon.arrow-right class="size-4"/></a>
                </header>
                <table aria-label="Recurring revenue and subscriptions by plan">
                    <thead><tr><th scope="col">Plan</th><th scope="col">Monthly</th><th scope="col">Annual</th><th scope="col">Complimentary</th><th scope="col">MRR</th></tr></thead>
                    <tbody>
                        @foreach ($plans as $plan)
                            @continue(! $plan['monthly'] && ! $plan['annual'] && ! $plan['grants'])
                            <tr>
                                <th scope="row">{{ $plan['name'] }}
                                    <div class="plan-share" aria-hidden="true"><span style="width: {{ $arr ? 100 * $plan['arr'] / $arr : 0 }}%"></span></div>
                                </th>
                                <td data-label="Monthly">{{ number_format($plan['monthly']) }}</td>
                                <td data-label="Annual">{{ number_format($plan['annual']) }}</td>
                                <td data-label="Comp.">{{ number_format($plan['grants']) }}</td>
                                <td data-label="MRR">{{ $money($plan['arr'] / 12) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if (! $paid && ! array_sum(array_column($plans, 'grants')))
                    <p class="subscription-note">No paid subscriptions or complimentary grants yet.</p>
                @endif
                <p class="subscription-note">Recurring estimates use each active agreement’s price, including scheduled cancellations until access ends. Annual prices contribute one twelfth to MRR. Complimentary access and one-time upgrades contribute $0.</p>
            </section>
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.building-office class="size-5"/> Plan adoption</h2>
                    <span class="platform-context">{{ number_format($adoption['total']) }} approved</span>
                </header>
                <dl class="revenue-rates">
                    @foreach (['paid' => 'Paid', 'complimentary' => 'Complimentary', 'free' => 'Free'] as $key => $label)
                        <div>
                            <dt>{{ $label }}</dt>
                            <dd>{{ number_format($adoption[$key]) }} {{ Str::plural('company', $adoption[$key]) }}</dd>
                            <dd><strong>{{ $percent($adoption[$key], $adoption['total']) }}</strong></dd>
                        </div>
                    @endforeach
                </dl>
                <p class="subscription-note">Adoption counts approved companies only. Billing totals include all active agreements.</p>
            </section>
        </div>

        <section class="portal-section mb-6" id="billing-queue">
            <header class="portal-section-title">
                <h2><flux:icon.credit-card class="size-5"/> Billing status
                    @if ($overdue)
                        <span class="plan-pill">{{ number_format($overdue) }} overdue</span>
                    @endif
                </h2>
                @if ($companies)
                    <a href="{{ route('admin.plans.companies') }}">Company access <flux:icon.arrow-right class="size-4"/></a>
                @endif
            </header>
            @if ($companies)
                <nav aria-label="Filter by billing status" class="billing-filters">
                    @foreach ($labels as $key => $label)
                        <a href="{{ route('admin.analytics.subscriptions', ['days' => $days, 'queue' => $key]) }}#billing-queue"
                            @if ($queue === $key) aria-current="page" @endif>{{ $label }} <strong>{{ number_format($queues[$key]) }}</strong></a>
                    @endforeach
                </nav>
                @forelse ($companies as $company)
                    @php
                        $status = match ($queue) {
                            'ending' => 'Ends', 'renewing' => 'Paid through', 'checkout' => 'Checkout expires',
                            default => match ($company->status) {
                                'past_due', 'unpaid' => 'Payment overdue', 'incomplete' => 'Payment incomplete',
                                'checkout' => 'Checkout expired', 'active' => 'Check paid term', default => 'Review billing',
                            },
                        };
                        $date = match ($queue) {
                            'ending' => $company->cancel_at, 'renewing' => $company->paid_until,
                            'checkout' => $company->checkout_expires_at, default => $company->synced_at,
                        };
                    @endphp
                    <a class="billing-row" href="{{ route('admin.plans.company', $company->employer_id) }}">
                        <div class="grow min-w-0"><strong>{{ $company->name }}</strong>
                            <small>{{ $plans[$company->subscription_plan_id]['name'] }} · {{ $money($company->amount_cents) }} / {{ $company->cadence }}</small>
                        </div>
                        <div>
                            <strong>{{ $status }}</strong>
                            <small>{{ $queue === 'attention' ? 'Last sync · ' : '' }}{{ $date ? \Carbon\CarbonImmutable::parse($date, 'UTC')->format('M j, Y · H:i').' UTC' : 'Pending' }}</small>
                        </div>
                        <flux:icon.chevron-right class="size-4"/>
                    </a>
                @empty
                    <p class="subscription-note">{{ $queue === 'attention' ? 'No billing issues to review.' : 'No matching companies.' }}</p>
                @endforelse
                @if ($companies->hasPages())
                    <div class="p-4">{{ $companies->links('pagination::tailwind') }}</div>
                @endif
            @else
                <dl class="billing-filters">
                    @foreach ($labels as $key => $label)
                        <div class="plan-pill"><dt>{{ $label }}</dt><dd>{{ number_format($queues[$key]) }}</dd></div>
                    @endforeach
                </dl>
            @endif
        </section>
        <div class="em-heading" id="subscription-activity">
            <h2>Last {{ $days }} days</h2>
            <span class="platform-context">{{ $start->format('M j, Y') }} – {{ $end->format('M j, Y') }} UTC · Compared with the preceding {{ $days }} days</span>
        </div>
        <div class="analytics-panels">
            <section class="portal-section">
                <header class="portal-section-title"><h2><flux:icon.arrow-trending-up class="size-5"/> Checkout performance</h2></header>
                <table aria-label="Checkout activity">
                    <thead><tr><th>Activity</th><th>Current</th><th>Prior</th><th>Change</th></tr></thead>
                    <tbody>
                        @foreach ($activity as $label => [$current, $prior])
                            <tr>
                                <th scope="row">{{ $label }}</th>
                                <td data-label="Current">{{ number_format($current) }}</td>
                                <td data-label="Prior">{{ number_format($prior) }}</td>
                                <td data-label="Change">{{ $current > $prior ? '+' : '' }}{{ number_format($current - $prior) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="subscription-note">
                    @if ($activity['Checkouts started'][0])
                        <strong>{{ $percent($activity['Converted to paid'][0], $activity['Checkouts started'][0]) }}</strong> of checkouts started this period have a confirmed payment.
                        @if ($activity['Checkouts started'][1])
                            The previous period converted at {{ $percent($activity['Converted to paid'][1], $activity['Checkouts started'][1]) }}.
                        @endif
                    @else
                        No checkouts started this period.
                    @endif
                    Ended subscriptions count confirmed cancellations by closure date.
                </p>
            </section>
            <section class="portal-section">
                <header class="portal-section-title"><h2><flux:icon.ticket class="size-5"/> Promotion credits used</h2></header>
                <table aria-label="Promotion credit redemptions">
                    <thead><tr><th>Credit</th><th>Used</th><th>Prior</th><th>Companies</th></tr></thead>
                    <tbody>
                        @foreach ($credits as $label => [$current, $prior, $users])
                            <tr>
                                <th scope="row">{{ $label }}</th>
                                <td data-label="Used">{{ number_format($current) }}</td>
                                <td data-label="Prior">{{ number_format($prior) }}</td>
                                <td data-label="Companies">{{ number_format($users) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="subscription-note">Each company counts once per credit type in the current period.</p>
            </section>
        </div>
    </div>
</x-employer.layout>
