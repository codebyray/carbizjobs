@php
    $during = $windows['during']['counts'];
    $destination = match ($linkType) {
        \App\Enums\LinkType::Apply => 'Application link',
        \App\Enums\LinkType::Details => 'Job details link',
        default => 'Outbound link',
    };
@endphp
<section class="portal-section upgrade-report" id="performance" aria-labelledby="report-heading">
    <header class="portal-section-title">
        <h2 id="report-heading"><flux:icon.chart-bar class="size-5"/> Upgrade performance</h2>
        <a class="em-link" href="{{ route('employer.orders.index', ['reports' => 1, 'listing' => $order->job_listing_id]) }}">Listing history →</a>
    </header>
    <div class="upgrade-report-body">
        <div class="em-kicker">{{ $bump ? 'First 24 hours after bump' : $order->type->label().' placement' }}{{ $running ? ' · In progress' : '' }}</div>
        <dl class="upgrade-summary">
            <div><dt>Net spend</dt><dd>{{ '$'.number_format($net / 100, 2) }}</dd></div>
            <div><dt>{{ $destination }} clicks</dt><dd>{{ $during ? number_format($during->clicks) : '—' }}</dd></div>
            <div><dt>Cost per click</dt><dd>{{ $costPerClick === null ? '—' : '$'.number_format($costPerClick / 100, 2) }}</dd></div>
        </dl>
        @if ($linkType === \App\Enums\LinkType::OnSite)
            <p>Candidates applied here. On-site submissions do not count as outbound clicks.</p>
        @else
            <p>Cost per click uses net spend and all outbound clicks in this period. We can’t track completed applications on external sites.</p>
        @endif
        @if ($bump)
            <p>A bump moves the job up once. We measure the next 24 hours or until the listing or upgrade ends, whichever comes first.</p>
        @endif
        @if ($windows['during']['expired'])
            <p class="report-note">This promotion falls outside the 180-day reporting history. The receipt remains available.</p>
        @else
            @if ($change)
                <div class="report-note">
                    <strong>Change from the preceding period</strong>
                    <span>
                        @foreach (['impressions' => 'impressions', 'clicks' => 'link clicks'] as $key => $label)
                            <b @class(['gain' => $change[$key] > 0, 'loss' => $change[$key] < 0])>{{ $change[$key] > 0 ? '+' : '' }}{{ number_format($change[$key]) }}</b> {{ $label }}{{ $loop->last ? '' : ' · ' }}
                        @endforeach
                    </span>
                </div>
            @elseif ($during)
                <p class="report-note">There isn’t enough recorded history for an equal-length comparison.</p>
            @else
                <p class="report-note">No time recorded in this promotion window yet.</p>
            @endif
            <table class="upgrade-comparison">
                <caption class="sr-only">Listing activity before, during and after the upgrade</caption>
                <thead>
                    <tr>
                        <th scope="col">Activity</th>
                        <th scope="col">Before</th>
                        <th scope="col" class="measured">{{ $bump ? 'Bump' : 'During' }}</th>
                        <th scope="col">After</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach (\App\Services\EmployerAnalytics::METRICS as $key => [$label])
                        @php($peak = max(1, collect($windows)->max(fn ($window) => $window['counts']?->$key)))
                        <tr>
                            <th scope="row">{{ $label }}</th>
                            @foreach ($windows as $period => $window)
                                @php($count = $window['counts']?->$key)
                                <td @class(['measured' => $period === 'during'])>
                                    @if ($count !== null)
                                        {{ number_format($count) }}
                                        <span aria-hidden="true"><i style="width: {{ 100 * $count / $peak }}%"></i></span>
                                    @else
                                        <span class="sr-only">Unavailable</span>—
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <dl class="upgrade-dates">
                @foreach ($windows as $period => $window)
                    <div>
                        <dt>{{ $period === 'during' && $bump ? 'Bump' : ucfirst($period) }}</dt>
                        <dd>
                            @if ($window['expired'])
                                Outside reporting history
                            @elseif ($window['counts'])
                                @php($format = $window['from']->isSameMinute($window['to']) ? 'M j, Y H:i:s' : 'M j, Y H:i')
                                {{ $window['from']->format($format) }} – {{ $window['to']->format($format) }} UTC
                            @elseif ($period === 'after' && $running)
                                Starts when the measurement ends
                            @else
                                No available time in this listing period
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
            @if ($overlap)
                <p class="report-note">Another upgrade overlapped these dates. The same activity can appear in both reports.</p>
            @endif
            @if (collect($windows)->contains(fn ($window) => $window['counts']?->legacy > 0))
                <p>Earlier tracking did not record impressions or all repeat views. Some counts may be incomplete.</p>
            @endif
            <p>Before and after use up to the same amount of time as the measured period. A new or closed listing can shorten these windows. A dash means unavailable. Changes in traffic can have other causes.</p>
        @endif
    </div>
</section>
