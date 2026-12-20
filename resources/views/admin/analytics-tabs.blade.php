<nav class="em-tabs" aria-label="Analytics reports">
    @foreach (['admin.analytics' => 'Overview', 'admin.analytics.revenue' => 'Revenue', 'admin.analytics.search' => 'Search intelligence', 'admin.analytics.health' => 'Platform health'] as $route => $label)
        @continue($route === 'admin.analytics.revenue' && ! auth()->user()->can('subscriptions.manage'))
        @continue($route === 'admin.analytics.health' && ! auth()->user()->can('settings.manage'))
        <a href="{{ route($route, ['days' => $days]) }}" @if(request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
