<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        @php($dashboard = auth()->user()->dashboardRoute())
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
                    <flux:sidebar.item icon="briefcase" :href="route('home')">
                        {{ __('Find jobs') }}
                    </flux:sidebar.item>
                </flux:sidebar.group>
            </flux:sidebar.nav>

            <flux:spacer />

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog">
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @fluxScripts
    </body>
</html>
