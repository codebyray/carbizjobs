<div class="em-heading">
    <div>
        <h1>{{ $heading }}</h1>
        <p>{{ $start->format($start->year === $end->year ? 'M j' : 'M j, Y') }} – {{ $end->format('M j, Y') }} UTC · Compared with the prior {{ $days }} days</p>
    </div>
    <nav class="analytics-period" aria-label="Reporting period">
        @foreach ([7, 30, 90] as $length)
            <a href="{{ route(request()->route()->getName(), ['days' => $length]) }}" @if ($length === $days) aria-current="page" @endif>{{ $length }} days</a>
        @endforeach
    </nav>
</div>
<nav class="em-tabs" aria-label="Analytics reports">
    @foreach (['admin.analytics' => 'Overview', 'admin.analytics.revenue' => 'Revenue', 'admin.analytics.search' => 'Search intelligence'] as $route => $label)
        @continue($route === 'admin.analytics.revenue' && ! auth()->user()->can('subscriptions.manage'))
        <a href="{{ route($route, ['days' => $days]) }}" @if(request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
