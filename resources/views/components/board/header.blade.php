<header class="board-header" x-data="{ menu: false, departments: false }"
    @keydown.escape.window="menu = departments = false" @click.outside="menu = departments = false">
    <div class="board-wrap board-nav">
        <a href="{{ route('home') }}" class="board-brand">
            <img src="{{ asset('images/logo.png') }}" width="300" height="43" alt="Car Business Jobs">
        </a>
        <nav aria-label="Main" :class="{ 'is-open': menu }">
            <a href="{{ App\Support\JobSearch::url($boardQuery) }}" @if ($section === 'jobs') aria-current="page" @endif @click="menu = false">Find jobs</a>
            <a href="{{ route('companies.index') }}" @if ($section === 'companies') aria-current="page" @endif>Companies</a>
            @if (\App\Models\PlatformSetting::option('candidate_directory'))
                <a href="{{ route('candidates.index') }}" @if ($section === 'candidates') aria-current="page" @endif>Candidates</a>
            @endif
            <div class="relative" @click.outside="departments = false" @focusout="if (!$el.contains($event.relatedTarget)) departments = false">
                <button type="button" @click="departments = !departments" :aria-expanded="departments">
                    Departments <flux:icon.chevron-down class="size-4"/>
                </button>
                <div class="department-menu" x-cloak x-show="departments">
                    @foreach($departments as $slug => $name)
                        <a href="{{ route('jobs.department', $slug) }}">{{ $name }}</a>
                    @endforeach
                </div>
            </div>
            <a href="{{ route('employers') }}" @if ($section === 'employers') aria-current="page" @endif>For employers</a>
            <a href="{{ route('help.index') }}" @if ($section === 'help') aria-current="page" @endif>Help</a>
            @guest
                <a class="mobile-only" href="{{ route('register') }}">Create account</a>
            @endguest
        </nav>
        <div class="board-actions">
            @auth
                <a href="{{ route(auth()->user()->dashboardRoute()) }}">Dashboard</a>
            @else
                <a href="{{ route('login') }}">Sign in</a>
            @endauth
            @if (auth()->guest() && \App\Models\PlatformSetting::registrationMode('employer') === 'invite')
                <a class="board-button" href="{{ route('early-access') }}">Early access</a>
            @elseif (\App\Models\PlatformSetting::option('posting'))
            @if (auth()->user()?->can(['employer-portal', 'jobs.own.create']))
                <a class="board-button" href="{{ route('employer.listings.create') }}"><flux:icon.plus class="size-4"/> Post a job</a>
            @else
                <a class="board-button" href="{{ route('employers') }}"><flux:icon.plus class="size-4"/> Post a job</a>
            @endif
            @endif
            <button type="button" class="mobile-only" aria-label="Toggle navigation" :aria-expanded="menu" @click="menu = !menu">
                <flux:icon.bars-3 class="size-6"/>
            </button>
        </div>
    </div>
</header>
