@use('App\Models\SupportTicket')

<x-employer.layout title="Admin dashboard">
    <div class="em-heading">
        <div>
            <h1>{{ isset($companies) ? 'Admin dashboard' : 'Staff dashboard' }}</h1>
            <p>{{ now('UTC')->format('l, F j, Y') }} · UTC</p>
        </div>
        <div class="em-row">
            @can('users.view')
                <a class="em-btn" href="{{ route('admin.users.index') }}"><flux:icon.users class="size-4"/> Find a user</a>
            @endcan
            @if(auth()->user()->can(['reports.view', 'settings.manage']))
                <a class="em-btn" href="{{ route('admin.analytics.health') }}"><flux:icon.signal class="size-4"/> Platform health</a>
            @endif
            @can('reports.view')
                <a class="em-btn" href="{{ route('admin.analytics') }}"><flux:icon.chart-bar class="size-4"/> Analytics</a>
            @endcan
            @isset($jobs)
                <a class="em-btn primary" href="{{ route('admin.listings.index') }}">All jobs <flux:icon.arrow-right class="size-4"/></a>
            @endisset
        </div>
    </div>
    @if ($paymentsToReview ?? 0)
        <div class="message">
            <a class="em-link" href="{{ route('admin.orders.index', ['review' => 1]) }}">
                Review {{ $paymentsToReview }} {{ Str::plural('payment', $paymentsToReview) }} without placement →
            </a>
        </div>
    @endif
    @if (isset($supportCounts) || isset($companies))
        <div class="portal-metrics dashboard-metrics">
            @isset($supportCounts)
                <x-portal.metric icon="inbox" label="Tickets to answer" :value="$supportCounts['active']"
                    :href="route('admin.support.index', ['queue' => 'active'])" />
                <x-portal.metric icon="clock" tone="amber" label="Overdue tickets" :value="$supportCounts['overdue']"
                    :href="route('admin.support.index', ['queue' => 'overdue'])" />
            @endisset
            @isset($jobs)
                <x-portal.metric icon="briefcase" tone="green" label="Live jobs" :value="$liveCount"
                    :href="route('admin.listings.index', ['status' => 'live'])" />
            @endisset
            @isset($companies)
                <x-portal.metric icon="building-office-2" tone="purple" label="Active companies" :value="$activeCount"
                    :href="route('admin.companies.index', ['status' => 'active'])" />
            @endisset
        </div>
    @endif

    <div class="portal-columns">
        @if (isset($tickets) || isset($growth) || ($companyCount ?? 0) || ($jobCount ?? 0))
            <div>
                @isset($tickets)
                    <section class="portal-section dashboard-support">
                        <x-portal.section-title icon="chat-bubble-left-right" title="Recent support requests"
                            :href="route('admin.support.index')" action="All tickets" />
                        <div class="dashboard-filters">
                            @foreach (['unassigned' => 'Unassigned', 'mine' => 'Assigned to me'] as $key => $label)
                                <a href="{{ route('admin.support.index', ['queue' => $key]) }}">
                                    {{ $label }} <strong>{{ number_format($supportCounts[$key]) }}</strong>
                                </a>
                            @endforeach
                        </div>
                        @forelse ($tickets as $ticket)
                            @php($late = $ticket->waitingForStaff() && $ticket->response_due_at?->isPast())
                            <a class="dashboard-ticket" href="{{ route('admin.support.show', $ticket) }}">
                                <div class="min-w-0">
                                    <strong class="block truncate" title="{{ $ticket->subject }}">{{ $ticket->subject }}</strong>
                                    <span>{{ $ticket->number() }} · {{ SupportTicket::FEEDBACK[$ticket->feedback_type] ?? SupportTicket::CATEGORIES[$ticket->category] }}
                                        · <time datetime="{{ $ticket->verified_at->toAtomString() }}">{{ $ticket->verified_at->diffForHumans() }}</time></span>
                                    <span class="block">{{ $ticket->assignee?->name ?? 'Unassigned' }}</span>
                                </div>
                                <div class="dashboard-ticket-state">
                                    <span @class(['em-badge', 'pending' => $ticket->waitingForStaff(), 'active' => in_array($ticket->status, ['resolved', 'closed'])])>{{ SupportTicket::STATUSES[$ticket->status] }}</span>
                                    <span @class(['dashboard-late' => $late || $ticket->priority === 'urgent', 'dashboard-high' => ! $late && $ticket->priority === 'high'])>
                                        {{ $late ? 'Overdue · ' : '' }}{{ SupportTicket::PRIORITIES[$ticket->priority] }} priority
                                    </span>
                                </div>
                            </a>
                        @empty
                            <div class="em-empty">
                                <flux:icon.inbox/>
                                <strong>No support requests yet</strong>
                                <p>New requests appear here once verified.</p>
                            </div>
                        @endforelse
                    </section>
                @endisset

                @if ($companyCount ?? 0)
                    <section class="portal-section">
                        <x-portal.section-title icon="building-office" title="Company approvals"
                            :href="route('admin.companies.index', ['status' => 'pending'])" action="All pending companies" />
                        <x-admin.companies :companies="$companies"/>
                    </section>
                @endif
                @if ($jobCount ?? 0)
                    <section class="portal-section">
                        <x-portal.section-title icon="clipboard-document-check" title="Job submissions"
                            :href="route('admin.listings.index', ['status' => 'pending'])" action="All pending jobs" />
                        <x-admin.listings :jobs="$jobs"/>
                    </section>
                @endif

                @isset($growth)
                    <section class="portal-section">
                        <x-portal.section-title icon="chart-bar" title="Last 7 days"
                            :href="route('admin.analytics', ['days' => 7])" action="View analytics" />
                        <dl class="dashboard-growth">
                            @foreach ($growth as $metric)
                                @php($change = $metric['total'] - $metric['previous'])
                                <div>
                                    <dt><flux:icon :icon="$metric['icon']" class="size-4"/> {{ $metric['label'] }}</dt>
                                    <dd>
                                        <strong>{{ number_format($metric['total']) }}</strong>
                                        <span @class(['dashboard-up' => $change > 0, 'dashboard-down' => $change < 0])>{{ $change === 0 ? 'No change' : ($change > 0 ? '+' : '').number_format($change) }}</span>
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                        <p class="dashboard-caption">Compared with the previous 7 days. Excludes sample data.</p>
                    </section>
                @endisset
            </div>
        @endif

        @if ($queues->isNotEmpty() || ! isset($companies))
            <div>
                @if ($queues->isNotEmpty())
                    <section class="portal-section">
                        <header class="portal-section-title">
                            <h2><flux:icon.clipboard-document-check class="size-5"/> Review queues</h2>
                            @can('reports.view')
                                <a class="em-link" href="{{ route('admin.analytics.trust-safety') }}">Trust &amp; safety <flux:icon.arrow-right class="size-4"/></a>
                            @endcan
                        </header>
                        @foreach ($queues as [$icon, $label, $count, $url])
                            <a class="dashboard-queue" href="{{ $url }}">
                                <flux:icon :icon="$icon" class="size-5 shrink-0"/>
                                {{ $label }}
                                <strong @class(['has-work' => $count])>{{ number_format($count) }}</strong>
                                <flux:icon.chevron-right class="size-4 shrink-0"/>
                            </a>
                        @endforeach
                    </section>
                @endif

                @isset($recentJobs)
                    <section class="portal-section">
                        <x-portal.section-title icon="briefcase" title="Recently published"
                            :href="route('admin.listings.index', ['status' => 'live'])" action="All live jobs" />
                        <div class="em-card em-list">
                            @forelse ($recentJobs as $job)
                                <a class="listing-line" href="{{ route('admin.listings.show', $job) }}">
                                    <x-employer.logo :company="$job->employer"/>
                                    <div class="em-main">
                                        <strong>{{ $job->title }}</strong>
                                        <p>{{ $job->employer->name }} · <time datetime="{{ $job->published_at->toAtomString() }}">{{ $job->published_at->diffForHumans() }}</time></p>
                                    </div>
                                    <flux:icon.chevron-right class="size-4"/>
                                </a>
                            @empty
                                <p class="p-6">Published jobs will appear here while they’re live.</p>
                            @endforelse
                        </div>
                    </section>
                @endisset

                @unless (isset($companies))
                    <section class="portal-section">
                        <header class="portal-section-title"><h2><flux:icon.squares-2x2 class="size-5"/> Staff tools</h2></header>
                        <div class="access-card">
                            <div class="em-row">
                                @can('audit.view')
                                    <a class="em-btn" href="{{ route('admin.audit.index') }}"><flux:icon.clock class="size-5"/> Audit log</a>
                                @endcan
                                @can('roles.manage')
                                    <a class="em-btn" href="{{ route('admin.roles.index') }}"><flux:icon.shield-check class="size-5"/> Roles &amp; permissions</a>
                                @endcan
                                @can('reports.view')
                                    <a class="em-btn" href="{{ route('admin.analytics.weekly') }}"><flux:icon.chart-bar class="size-5"/> Weekly reports</a>
                                @endcan
                                @can('subscriptions.manage')
                                    <a class="em-btn" href="{{ route('admin.orders.index') }}"><flux:icon.credit-card class="size-5"/> Upgrade orders</a>
                                @endcan
                                <a class="em-btn" href="{{ route('notifications.index') }}"><flux:icon.bell class="size-5"/> Notifications</a>
                            </div>
                        </div>
                    </section>
                @endunless
            </div>
        @endif
    </div>
</x-employer.layout>
