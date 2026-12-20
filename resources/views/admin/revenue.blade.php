<x-employer.layout title="Revenue">
    @php
        $money = fn ($cents) => '$'.number_format($cents / 100, 2);
        $rate = fn ($part, $total) => $total ? number_format(100 * $part / $total, 1).'%' : '—';
        $peak = max(400, ceil(max(array_column($months, 'gross')) / 400) * 400);
        $hasPartners = collect($months)->contains(fn ($month) => $month['partner'] !== null);
    @endphp
    <div class="analytics platform-analytics revenue">
        @include('admin.analytics-header', ['heading' => 'Upgrade revenue'])
        <dl class="analytics-metrics">
            @foreach (['gross' => ['Gross revenue', 'banknotes'], 'refunds' => ['Refunds', 'arrow-uturn-left'], 'net' => ['Net revenue', 'wallet'], 'orders' => ['Paid orders', 'shopping-bag']] as $key => [$title, $icon])
                @php
                    $delta = $current[$key] - $previous[$key];
                    $change = $key === 'refunds' ? -$delta : $delta;
                    $format = $key === 'orders' ? 'number_format' : $money;
                @endphp
                <div @class(['revenue-total', 'revenue-net' => $key === 'net'])>
                    <dt><flux:icon :icon="$icon" class="size-5"/> {{ $title }}</dt>
                    <dd><strong>{{ $format($current[$key]) }}</strong></dd>
                    <dd><small><b @class(['up' => $change > 0, 'down' => $change < 0])>{{ $delta > 0 ? '+' : ($delta < 0 ? '−' : '') }}{{ $format(abs($delta)) }}</b> <span>vs prior {{ $days }} days</span></small></dd>
                </div>
            @endforeach
        </dl>
        <div class="analytics-panels">
            <section class="portal-section" x-data="{ month: 11 }">
                <header class="portal-section-title">
                    <h2><flux:icon.chart-bar class="size-5"/> Monthly revenue</h2>
                    <span class="platform-context">Last 12 months · USD</span>
                </header>
                <div class="platform-chart">
                    <div aria-live="polite">
                        @foreach ($months as $index => $row)
                            <div class="chart-legend" x-show="month === {{ $index }}" @if (!$loop->last) x-cloak @endif>
                                <strong>{{ $row['label'] }}{{ $loop->last ? ' to date' : '' }}</strong>
                                <span><i class="chart-key imported"></i>Net <strong>{{ $money($row['net']) }}</strong></span>
                                <span><i class="chart-key direct"></i>Refunds <strong>{{ $money($row['refunds']) }}</strong></span>
                                <span>Gross <strong>{{ $money($row['gross']) }}</strong></span>
                                @if ($hasPartners)
                                    <span class="partner-amount">Partner statements <strong>{{ $row['partner'] === null ? 'Unreported' : $money($row['partner']) }}</strong></span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    <div class="activity-plot">
                        @foreach ([4, 3, 2, 1, 0] as $tick)
                            @php($dollars = $peak * $tick / 400)
                            <div class="activity-gridline" style="bottom: {{ $tick * 25 }}%">
                                <span>${{ $dollars >= 10000 ? Number::abbreviate($dollars, 1) : number_format($dollars) }}</span>
                            </div>
                        @endforeach
                        <div class="revenue-bars">
                            @foreach ($months as $index => $row)
                                <button type="button" @mouseenter="month = {{ $index }}" @focus="month = {{ $index }}" @click="month = {{ $index }}"
                                        :aria-pressed="month === {{ $index }}"
                                        aria-label="{{ $row['label'] }} · Net {{ $money($row['net']) }} · Refunds {{ $money($row['refunds']) }} · Gross {{ $money($row['gross']) }}">
                                    <i style="height: {{ 100 * $row['net'] / $peak }}%"></i>
                                    <i style="height: {{ 100 * $row['refunds'] / $peak }}%"></i>
                                    <span>{{ substr($row['label'], 0, 3) }}</span>
                                </button>
                            @endforeach
                        </div>
                        @if (!array_sum(array_column($months, 'orders')))
                            <p class="activity-empty">No paid upgrades in the last 12 months</p>
                        @endif
                    </div>
                </div>
            </section>
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.arrow-trending-up class="size-5"/> Free-to-paid conversion</h2>
                </header>
                <dl class="revenue-rates">
                    @foreach ([
                        ['Listings upgraded', $conversion->upgraded, $conversion->listings, 'listing'],
                        ['Paying employers', $conversion->paying, $conversion->companies, 'employer'],
                        ['Repeat purchases', $buyers['repeats'], $buyers['purchases'], 'purchase'],
                    ] as [$label, $value, $total, $unit])
                        <div>
                            <dt>{{ $label }}</dt>
                            <dd>{{ number_format($value) }} of {{ number_format($total) }} {{ Str::plural($unit, $total) }}</dd>
                            <dd><strong>{{ $rate($value, $total) }}</strong></dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        </div>
        <div class="analytics-panels revenue-breakdown">
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.chart-pie class="size-5"/> Revenue by upgrade</h2>
                    <a href="{{ route('admin.orders.index') }}">All orders <flux:icon.arrow-right class="size-4"/></a>
                </header>
                <table aria-label="Upgrade revenue in USD">
                    <thead><tr><th>Upgrade</th><th>Orders</th><th>Gross</th><th>Refunds</th><th>Net</th></tr></thead>
                    <tbody>
                        @foreach ($types as $type)
                            <tr>
                                <th scope="row">{{ $type['label'] }}
                                    <div class="source-track"><span style="width: {{ $current['net'] ? 100 * $type['net'] / $current['net'] : 0 }}%"></span></div>
                                </th>
                                <td data-label="Orders">{{ number_format($type['orders']) }}</td>
                                <td data-label="Gross">{{ $money($type['gross']) }}</td>
                                <td data-label="Refunds">{{ $money($type['refunds']) }}</td>
                                <td data-label="Net"><strong>{{ $money($type['net']) }}</strong></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.building-office class="size-5"/> Top-paying employers</h2>
                    <span class="platform-context">{{ number_format($buyers['companies']) }} {{ Str::plural('buyer', $buyers['companies']) }}</span>
                </header>
                <ol>
                    @forelse ($buyers['top'] as $company)
                        <li><span>{{ $loop->iteration }}</span>
                            <div>{{ $company->name }}<small>{{ number_format($company->purchases) }} {{ Str::plural('purchase', $company->purchases) }}</small></div>
                            <strong>{{ $money($company->net) }}</strong>
                        </li>
                    @empty
                        <li>No qualifying purchases in this period.</li>
                    @endforelse
                </ol>
            </section>
        </div>
        <details class="analytics-notes">
            <summary>How revenue is counted</summary>
            <p>Paid USD orders count on their payment date, including payments under review. Net revenue subtracts all recorded refunds from the original sale, before processing fees. Later refunds can change past totals. Demo listings and unpaid checkouts are excluded.</p>
            <p>The monthly chart always covers 12 calendar months, including the current month to date. Select a month for details. Partner statements are separate from upgrade revenue.</p>
            <p>Conversion counts distinct direct listings published or renewed in the selected period and the companies behind them. An upgrade must be purchased for those listings during that period.</p>
            <p>Conversion, repeat purchases and employer rankings exclude fully refunded orders and payments awaiting review. Every purchase after a company’s first counts as a repeat, even if the first came before this period. Employers rank by net spend.</p>
        </details>
    </div>
</x-employer.layout>
