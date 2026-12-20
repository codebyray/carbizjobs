<x-employer.layout title="Admin dashboard">
    <div class="em-heading">
        <div>
            @isset($companies)
                <h1>Review queue</h1>
                <p>{{ auth()->user()->can('employers.update') ? 'Approve companies first, then review each job for publication.' : 'Check company status before reviewing submissions.' }}</p>
            @else
                <h1>Staff dashboard</h1>
                <p>Welcome, {{ auth()->user()->name }}.</p>
            @endisset
        </div>
        <div class="em-row">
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
    @if ($reportCount ?? 0)
        <div class="message">
            <a class="em-link" href="{{ route('admin.reports.index') }}">Review {{ $reportCount }} {{ Str::plural('job report',$reportCount) }} →</a>
        </div>
    @endif
    @if ($paymentsToReview ?? 0)
        <div class="message">
            <a class="em-link" href="{{ route('admin.orders.index', ['review' => 1]) }}">
                Review {{ $paymentsToReview }} {{ Str::plural('payment', $paymentsToReview) }} without placement →
            </a>
        </div>
    @endif
    @isset($companies)
        <div class="portal-metrics">
            <x-portal.metric icon="building-office" label="Companies to review" :value="$companyCount"
                :href="route('admin.companies.index', ['status' => 'pending'])" />
            @isset($jobs)
                <x-portal.metric icon="clipboard-document-check" tone="amber" label="Jobs to review" :value="$jobCount"
                    :href="route('admin.listings.index', ['status' => 'pending'])" />
                <x-portal.metric icon="briefcase" tone="green" label="Live jobs" :value="$liveCount"
                    :href="route('admin.listings.index', ['status' => 'live'])" />
            @endisset
            <x-portal.metric icon="building-office-2" tone="purple" label="Active companies" :value="$activeCount"
                :href="route('admin.companies.index', ['status' => 'active'])" />
        </div>
        <div class="portal-columns">
            <div>
                <section class="portal-section">
                    <x-portal.section-title icon="building-office" title="Company approvals"
                        :href="route('admin.companies.index', $companyCount ? ['status' => 'pending'] : [])"
                        :action="$companyCount ? 'All pending' : 'All companies'" />
                    <x-admin.companies :companies="$companies" empty="No companies awaiting review."/>
                </section>
                @isset($jobs)
                    <section class="portal-section">
                        <x-portal.section-title icon="clipboard-document-check" title="Job submissions"
                            :href="route('admin.listings.index', ['status' => 'pending'])" action="All pending jobs" />
                        <x-admin.listings :jobs="$jobs" empty="No jobs awaiting review."/>
                    </section>
                @endisset
            </div>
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
        </div>
    @else
        <section class="portal-section">
            <header class="portal-section-title"><h2><flux:icon.squares-2x2 class="size-5"/> Staff tools</h2></header>
            <div class="access-card">
                <div class="em-row">
                    @can('users.view')
                        <a class="em-btn" href="{{ route('admin.users.index') }}"><flux:icon.users class="size-5"/> Find a user</a>
                    @endcan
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
    @endisset
</x-employer.layout>
