<x-employer.layout title="Growth analytics">
    @php
        $campaigns = route('admin.analytics.campaigns', ['days' => $days]);
        $usd = fn ($cents) => $cents === null ? '—' : '$'.number_format($cents / 100, 2);
        $pct = fn ($rate) => $rate === null ? '—' : number_format($rate, 1).'%';
    @endphp
    <div class="analytics platform-analytics revenue subscription-report growth-report">
        @include('admin.analytics-header', ['heading' => 'Growth analytics'])
        <dl class="analytics-metrics">
            @foreach (['visits' => ['Tracked visits', 'cursor-arrow-rays'], 'signups' => ['Attributed signups', 'users'], 'rate' => ['Signup rate', 'chart-bar'], 'posts' => ['Employers posting', 'building-office']] as $key => [$label, $icon])
                <div @class(['revenue-total', 'revenue-net' => $key === 'posts'])>
                    <dt><flux:icon :icon="$icon" class="size-5"/> {{ $label }}</dt>
                    <dd><strong>{{ $key === 'rate' ? $pct($current[$key]) : number_format($current[$key]) }}</strong></dd>
                    <dd><small>Prior {{ $key === 'rate' ? $pct($previous[$key]) : number_format($previous[$key]) }}</small></dd>
                </div>
            @endforeach
        </dl>

        <section class="portal-section mb-5">
            <header class="portal-section-title">
                <h2><flux:icon.globe-alt class="size-5"/> Acquisition channels</h2>
                <a href="{{ $campaigns }}">Campaigns <flux:icon.arrow-right class="size-4"/></a>
            </header>
            @if ($sources->isNotEmpty())
                <table aria-label="Acquisition channels">
                    <thead><tr><th>Source / medium</th><th>Visits</th><th>Signups</th><th>Signup rate</th><th>Employers</th><th>First posts</th><th>Candidates</th><th>Quick Apply</th></tr></thead>
                    <tbody>
                        @foreach ($sources as $name => $row)
                            <tr>
                                <th scope="row">{{ $name }}</th>
                                @foreach (['visits' => 'Visits', 'signups' => 'Signups', 'rate' => 'Signup rate', 'employers' => 'Employers', 'posts' => 'First posts', 'candidates' => 'Candidates', 'applications' => 'Quick Apply'] as $key => $label)
                                    <td data-label="{{ $label }}">
                                        {{ $key === 'rate' ? $pct($row[$key]) : number_format($row[$key]) }}
                                        @if ($key === 'rate')<small class="block text-[var(--secondary)]">Prior {{ $pct($previousSources[$name]['rate'] ?? null) }}</small>@endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="subscription-note">Signups and first actions follow the visit date. Each account counts once. Recent visitors have had less time to register, publish a first job or use Quick Apply.</p>
            @else
                <p class="subscription-note">No tracked visits in this period. Create a campaign link to measure traffic from an outreach channel.</p>
            @endif
        </section>

        <div class="analytics-panels">
            <section class="portal-section" x-data="platformChart(@js(['listings' => $listings]), @js($dates), true)">
                <header class="portal-section-title">
                    <h2><flux:icon.briefcase class="size-5"/> New listings</h2>
                    <span class="platform-context" x-text="caption">Period totals</span>
                </header>
                @include('admin.analytics-chart', ['split' => true])
                <p class="subscription-note"><strong>Direct share {{ $pct($listings['share']) }}</strong> · Prior {{ $pct($listings['previousShare']) }} ({{ number_format($listings['previousDirect']) }} direct, {{ number_format($listings['previousImported']) }} imported)</p>
                <p class="subscription-note">First publication and import dates exclude renewals and sample jobs.</p>
            </section>
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.users class="size-5"/> Member referrals</h2>
                    <a href="{{ route('admin.referrals.index') }}">Details <flux:icon.arrow-right class="size-4"/></a>
                </header>
                <dl class="revenue-rates">
                    @foreach (['referredCandidates' => 'Candidate signups', 'referredEmployers' => 'Employer signups', 'earned' => 'Credits earned', 'redeemed' => 'Credits used'] as $key => $label)
                        <div><dt>{{ $label }}</dt><dd>Prior {{ number_format($previous[$key]) }}</dd><dd>{{ number_format($current[$key]) }}</dd></div>
                    @endforeach
                </dl>
                <p class="subscription-note">Each event counts on its own date. Blocked referrals are excluded. Referred accounts may also appear in acquisition channels.</p>
            </section>
        </div>

        @isset($campaignCosts)
            <section class="portal-section mb-5">
                <header class="portal-section-title">
                    <h2><flux:icon.banknotes class="size-5"/> Employer acquisition costs</h2>
                    <a href="{{ $campaigns }}">Campaigns <flux:icon.arrow-right class="size-4"/></a>
                </header>
                @if ($campaignCosts->isNotEmpty())
                    <table aria-label="Employer acquisition costs">
                        <thead><tr><th>Campaign</th><th>Spend</th><th>Employer signups</th><th>Cost per signup</th><th>First posts</th><th>Cost per posting employer</th></tr></thead>
                        <tbody>
                            @foreach ($campaignCosts->all() + ['total' => $current] as $id => $row)
                                <tr>
                                    <th scope="row">
                                        @if ($id === 'total')
                                            Total
                                        @else
                                            <a class="em-link" href="{{ route('admin.analytics.campaigns', ['campaign' => $id, 'days' => $days]) }}#spend">{{ $row['name'] }} →</a>
                                            <small class="block font-normal">{{ $row['days'] }} {{ Str::plural('day', $row['days']) }} recorded</small>
                                        @endif
                                    </th>
                                    <td data-label="Spend">{{ $usd($row['spend']) }}</td>
                                    <td data-label="Employer signups">{{ number_format($row['coveredEmployers']) }}</td>
                                    <td data-label="Cost per signup">{{ $usd($row['signupCost']) }}</td>
                                    <td data-label="First posts">{{ number_format($row['coveredPosts']) }}</td>
                                    <td data-label="Cost per posting employer">{{ $usd($row['postCost']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <p class="subscription-note">No spend recorded in this period. Open a campaign to review daily spend.</p>
                @endif
                <p class="subscription-note">Only visits on dates with spend entered for that campaign count toward costs. Prior period · {{ $usd($previous['spend']) }} spent · {{ $usd($previous['signupCost']) }} per employer signup · {{ $usd($previous['postCost']) }} per posting employer.</p>
            </section>
        @endisset

        <section class="portal-section">
            <header class="portal-section-title">
                <h2><flux:icon.map-pin class="size-5"/> Regional supply and demand</h2>
                <a href="{{ route('admin.analytics.search', ['days' => $days]) }}">Search intelligence <flux:icon.arrow-right class="size-4"/></a>
            </header>
            @if ($regions->isNotEmpty())
                <table aria-label="Regional supply and demand">
                    <thead><tr><th>State</th><th>Searches</th><th>With 0–2 jobs</th><th>Direct now</th><th>Imported now</th></tr></thead>
                    <tbody>
                        @foreach ($regions as $region)
                            <tr>
                                <th scope="row">@if ($region->url)<a class="em-link" href="{{ $region->url }}">{{ $region->name }} →</a>@else {{ $region->name }} @endif</th>
                                <td data-label="Searches">{{ number_format($region->volume) }}</td>
                                <td data-label="With 0–2 jobs">{{ number_format($region->limited_count) }} ({{ $pct(100 * $region->limited_count / $region->volume) }})</td>
                                <td data-label="Direct now">{{ number_format($region->direct) }}</td>
                                <td data-label="Imported now">{{ number_format($region->imported) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <p class="subscription-note">No states meet the search threshold yet.</p>
            @endif
            <p class="subscription-note">Up to ten states with at least {{ App\Services\SearchIntelligence::MIN_MARKET }} searches, ranked by searches finding two jobs or fewer. Current openings exclude remote and sample jobs.</p>
        </section>
    </div>
</x-employer.layout>
