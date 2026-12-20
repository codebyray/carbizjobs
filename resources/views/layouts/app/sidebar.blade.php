<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        @php
            $dashboard = auth()->user()->dashboardRoute();
            $accountRole = match (true) {
                $dashboard === 'admin.dashboard' => 'Admin',
                auth()->user()->hasRole('employer') => 'Employer',
                auth()->user()->hasRole('candidate') => 'Candidate',
                default => 'Account',
            };
        @endphp
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route($dashboard) }}" />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                <flux:sidebar.group :heading="__('Platform')" class="grid">
                    <flux:sidebar.item icon="home" :href="route($dashboard)" :current="request()->routeIs($dashboard)">
                        {{ __('Dashboard') }}
                    </flux:sidebar.item>
                    @if (auth()->user()->can(['admin.access', 'employers.view']))
                        @if (auth()->user()->can(['jobs.moderate', 'jobs.view']))
                            <flux:sidebar.item icon="clipboard-document-check" :href="route('admin.listings.index')" :current="request()->routeIs('admin.listings.*')">
                                Review jobs
                            </flux:sidebar.item>
                        @endif
                        <flux:sidebar.item icon="building-office" :href="route('admin.companies.index')" :current="request()->routeIs('admin.companies.*')">
                            Companies
                        </flux:sidebar.item>
                    @endif
                    @if (auth()->user()->can(['admin.access','reports.view','jobs.moderate']))
                        <flux:sidebar.item icon="flag" :href="route('admin.reports.index')" :current="request()->routeIs('admin.reports.*')">Reported jobs</flux:sidebar.item>
                    @endif
                    @if (auth()->user()->can(['admin.access', 'settings.manage', 'jobs.moderate']))
                        <flux:sidebar.item icon="arrow-path" :href="route('admin.feeds.index')" :current="request()->routeIs('admin.feeds.*')">
                            Partner feeds
                        </flux:sidebar.item>
                    @endif
                    @if (auth()->user()->can(['admin.access', 'subscriptions.manage']))
                        <flux:sidebar.item icon="credit-card" :href="route('admin.orders.index')" :current="request()->routeIs('admin.orders.*')">
                            Upgrade orders
                        </flux:sidebar.item>
                    @endif
                    @can('candidate-portal')
                        @can('jobs.saved.view')
                            <flux:sidebar.item icon="bookmark" :href="route('candidate.saved')" :current="request()->routeIs('candidate.saved')">Saved jobs</flux:sidebar.item>
                        @endcan
                        @can('job-alerts.own.view')
                            <flux:sidebar.item icon="bell" :href="route('candidate.alerts.index')" :current="request()->routeIs('candidate.alerts.*')">Job alerts</flux:sidebar.item>
                        @endcan
                    @endcan
                    @can('employer-portal')
                        <flux:sidebar.item icon="plus-circle" :href="route('employer.listings.create')" :current="request()->routeIs('employer.listings.create')">
                            Post a job
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="building-office" :href="route('employer.companies.index')" :current="request()->routeIs('employer.companies.*')">
                            Companies
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="credit-card" :href="route('employer.orders.index')" :current="request()->routeIs('employer.orders.*')">
                            Upgrade orders
                        </flux:sidebar.item>
                    @endcan
                    <flux:sidebar.item icon="briefcase" :href="route('home')" :current="false">
                        {{ __('Find jobs') }}
                    </flux:sidebar.item>
                </flux:sidebar.group>
            </flux:sidebar.nav>
        </flux:sidebar>

        <flux:header class="sticky top-0 z-30! gap-2 border-b border-zinc-200 bg-zinc-50 px-3! shadow-sm sm:px-4! dark:border-zinc-700 dark:bg-zinc-950" data-test="portal-topbar">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" aria-label="Open navigation" />
            <span class="hidden truncate text-sm font-semibold text-zinc-700 sm:block dark:text-zinc-200">
                Car Business Jobs{{ $accountRole === 'Admin' ? ' Administration' : '' }}
            </span>
            <flux:badge size="sm" color="sky">{{ $accountRole === 'Admin' ? 'Internal' : $accountRole }}</flux:badge>
            <div class="ms-auto flex items-center gap-1.5">
                @if (auth()->user()->hasVerifiedEmail())
                    <x-notification-bell />
                @endif
                <x-appearance-selector />
                <x-desktop-user-menu :role="$accountRole" />
            </div>
        </flux:header>

        {{ $slot }}

        @fluxScripts
    </body>
</html>
