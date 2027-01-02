<nav class="em-tabs" aria-label="Analytics reports">
    @foreach (['admin.analytics' => 'Overview', 'admin.analytics.launch' => 'Launch', 'admin.analytics.growth' => 'Growth', 'admin.analytics.campaigns' => 'Campaigns', 'admin.analytics.revenue' => 'Revenue', 'admin.analytics.subscriptions' => 'Subscriptions', 'admin.analytics.conversions' => 'Conversions', 'admin.analytics.social' => 'Social sign-in', 'admin.analytics.verification' => 'Verification', 'admin.analytics.portfolios' => 'Portfolios', 'admin.analytics.trust-safety' => 'Trust & safety', 'admin.analytics.employer-trust' => 'Employer trust', 'admin.analytics.reputation' => 'Reputation', 'admin.analytics.workforce' => 'Workforce', 'admin.analytics.responsiveness' => 'Responsiveness', 'admin.analytics.search' => 'Search intelligence', 'admin.analytics.health' => 'Platform health', 'admin.analytics.weekly' => 'Weekly digest'] as $route => $label)
        @continue(in_array($route, ['admin.analytics.revenue', 'admin.analytics.subscriptions', 'admin.analytics.conversions'], true) && ! auth()->user()->can('subscriptions.manage'))
        @continue($route === 'admin.analytics.health' && ! auth()->user()->can('settings.manage'))
        <a href="{{ route($route, $route === 'admin.analytics.weekly' ? [] : ['days' => $days]) }}" @if(request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
