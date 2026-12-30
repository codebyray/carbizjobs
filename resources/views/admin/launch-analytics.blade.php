<x-employer.layout title="Launch analytics">
    @php
        $number = fn ($n) => $n === null ? '—' : number_format($n);
        $percent = fn ($n, $base) => $base ? number_format(\App\Services\LaunchAnalytics::rate($n, $base), 1).'%' : '—';
        $ratio = fn ($n, $base) => $base ? $number($n).' of '.$number($base) : '—';
        $duration = fn ($seconds) => \App\Services\LaunchAnalytics::duration($seconds);
        $roles = ['candidate' => 'Candidates', 'employer' => 'Employers'];
    @endphp
    <div class="analytics platform-analytics revenue subscription-report">
        @include('admin.analytics-header', ['heading' => 'Launch analytics'])

        @if ($tracking > $start->subDays($days))
            <p class="mb-5 text-sm" role="note">
                Registration visits and account activity tracking began {{ $tracking->format('M j, Y · H:i') }} UTC.
                Comparisons that span this date have partial coverage.
            </p>
        @endif

        <dl class="analytics-metrics">
            @foreach (['candidate' => 'users', 'employer' => 'building-office'] as $role => $icon)
                <div class="revenue-total">
                    <dt><flux:icon :icon="$icon" class="size-5"/> New {{ strtolower($roles[$role]) }}</dt>
                    <dd><strong>{{ $number($current[$role]['registrations']) }}</strong></dd>
                    <dd><small>Prior {{ $number($previous[$role]['registrations']) }}</small></dd>
                </div>
            @endforeach
            @foreach ($roles as $role => $label)
                <div class="revenue-total revenue-net">
                    <dt><flux:icon.chart-bar class="size-5"/> Active {{ strtolower($label) }}</dt>
                    <dd><strong>{{ $number($current[$role]['active']) }}</strong></dd>
                    <dd><small>Prior {{ $number($previous[$role]['active']) }}</small></dd>
                </div>
            @endforeach
        </dl>

        <div class="analytics-panels">
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.envelope class="size-5"/> Invitations and registration</h2>
                    <a href="{{ route('admin.referrals.index') }}">Referrals <flux:icon.arrow-right class="size-4"/></a>
                </header>
                <table aria-label="Invitation and registration rates">
                    <thead><tr><th scope="col">Step</th><th scope="col">Completed</th><th scope="col">Rate</th><th scope="col">Prior</th></tr></thead>
                    <tbody>
                        @foreach ([
                            ['Email invites accepted', 'accepted', 'issued'],
                            ['Group link uses', 'redeemed', 'seats'],
                            ['Registration forms completed', 'completions', 'opens'],
                        ] as [$label, $key, $base])
                            <tr>
                                <th scope="row">{{ $label }}
                                    <div class="plan-share" aria-hidden="true"><span style="width: {{ \App\Services\LaunchAnalytics::rate($current[$key], $current[$base]) ?? 0 }}%"></span></div>
                                </th>
                                <td data-label="Completed">{{ $ratio($current[$key], $current[$base]) }}</td>
                                <td data-label="Rate"><strong>{{ $percent($current[$key], $current[$base]) }}</strong></td>
                                <td data-label="Prior">{{ $percent($previous[$key], $previous[$base]) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="subscription-note">Invites are grouped by last issue date and show redemptions to date. Group links count available uses at issue. Registration counts one form visit per session and a successful signup on the same UTC day.</p>
            </section>
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.clock class="size-5"/> Time from signup</h2>
                </header>
                <dl class="revenue-rates">
                    @foreach (['employer' => 'First job published', 'candidate' => 'First Quick Apply'] as $role => $action)
                        <div>
                            <dt>{{ $action }}</dt>
                            <dd>{{ $number($current[$role]['reached']) }} {{ Str::plural($role, $current[$role]['reached']) }} · Prior {{ $duration($previous[$role]['seconds']) }}</dd>
                            <dd>{{ $duration($current[$role]['seconds']) }}</dd>
                        </div>
                    @endforeach
                </dl>
                <p class="subscription-note">Average for new accounts that reached each milestone. Applications count confirmed submissions on this site. External clicks are excluded.</p>
            </section>
        </div>

        <div class="grid gap-5 xl:grid-cols-2">
            @foreach ($roles as $role => $label)
                @php
                    $stats = $current[$role];
                    $prior = $previous[$role];
                @endphp
                <section class="portal-section">
                    <header class="portal-section-title">
                        <h2><flux:icon :icon="$role === 'candidate' ? 'users' : 'building-office'" class="size-5"/> {{ $label }}</h2>
                        <span class="platform-context">{{ $number($stats['days']) }} total active days</span>
                    </header>
                    <table aria-label="{{ $label }} onboarding and retention">
                        <thead><tr><th scope="col">Milestone</th><th scope="col">Accounts</th><th scope="col">Rate</th><th scope="col">Prior</th></tr></thead>
                        <tbody>
                            @foreach ([
                                ['Email verified', 'verified', 'registrations'],
                                [$role === 'candidate' ? 'Profile completed' : 'First job published', 'onboarded', 'registrations'],
                                ...($role === 'candidate' ? [['First Quick Apply', 'reached', 'registrations']] : []),
                                ['Active on 2+ days', 'repeat', 'active'],
                                ['Day 7 return', 'returned7', 'eligible7'],
                                ['Day 30 return', 'returned30', 'eligible30'],
                            ] as [$step, $key, $base])
                                <tr>
                                    <th scope="row">{{ $step }}</th>
                                    <td data-label="Accounts">{{ $ratio($stats[$key], $stats[$base]) }}</td>
                                    <td data-label="Rate"><strong>{{ $percent($stats[$key], $stats[$base]) }}</strong></td>
                                    <td data-label="Prior">{{ $percent($prior[$key], $prior[$base]) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="subscription-note">
                        {{ $role === 'candidate' ? 'All five profile steps count, even on a private profile.' : 'The first published job across an owner’s companies completes setup.' }}
                        Both signup groups show progress to date.
                    </p>
                </section>
            @endforeach
        </div>
        <p class="mt-5 text-sm">Each signed-in account counts once per active day, regardless of page views. Return rates count accounts active exactly 7 or 30 days after signup, among those whose return date fell on a fully tracked day in the period. A dash means no eligible data. Admin and demo accounts are excluded.</p>
    </div>
</x-employer.layout>
