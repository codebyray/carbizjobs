<header class="board-header">
    <div class="board-wrap board-nav company-nav">
        <a class="board-brand" href="{{ route('home') }}"><img src="{{ asset('images/logo.png') }}" width="300" height="43" alt="Car Business Jobs"></a>
        <div class="board-actions">
            <a href="{{ route('jobs.index') }}">All jobs</a>
            <a href="{{ route('companies.index') }}" @if (request()->routeIs('companies.index')) aria-current="page" @endif>Companies</a>
            <a class="employers-nav" href="{{ route('employers') }}" @if (request()->routeIs('employers')) aria-current="page" @endif>For employers</a>
            @auth
                <a class="board-clear" href="{{ route(auth()->user()->dashboardRoute()) }}">Dashboard</a>
            @else
                <a class="board-clear" href="{{ route('login') }}">Sign in</a>
            @endauth
        </div>
    </div>
</header>
