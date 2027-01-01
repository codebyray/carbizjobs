<header class="board-header" x-data="{ menu: false, open: null, compact: window.scrollY > 48 }"
    @scroll.window.passive="compact = window.scrollY > 48" :class="{ 'is-compact': compact }"
    @keydown.escape.window="if (open) { $refs[open].focus(); open = null } else if (menu) { menu = false; $refs.toggle.focus() }"
    @click.outside="menu = false; open = null">
    @php
        $invite = auth()->guest() && \App\Models\PlatformSetting::registrationMode('employer') === 'invite';
        $postUrl = $invite ? route('early-access') : route(auth()->user()?->can(['employer-portal', 'jobs.own.create']) ? 'employer.listings.create' : 'employers');
        $canPost = $invite || \App\Models\PlatformSetting::option('posting');
        $postLabel = match (true) {
            $invite => 'Early access',
            auth()->guest() && ! \App\Models\PlatformSetting::option('employer_registration') => 'Employer tools',
            default => 'Post a job free',
        };
    @endphp
    <div class="board-wrap board-nav">
        <a href="{{ route('home') }}" class="board-brand">
            <img src="{{ asset('images/logo.png') }}" width="300" height="43" alt="Car Business Jobs">
        </a>
        <nav id="public-navigation" aria-label="Main" :class="{ 'is-open': menu }">
            <a href="{{ App\Support\JobSearch::url($boardQuery) }}" @if ($section === 'jobs') aria-current="page" @endif @click="menu = false">Find jobs</a>
            <div class="relative" @click.outside="if (open === 'departments') open = null" @focusout="if (open === 'departments' && !$el.contains($event.relatedTarget)) open = null">
                <button type="button" x-ref="departments" aria-controls="department-menu" @click="open = open === 'departments' ? null : 'departments'" :aria-expanded="open === 'departments'">
                    Departments <flux:icon.chevron-down class="size-4"/>
                </button>
                <div id="department-menu" class="department-menu" x-cloak x-show="open === 'departments'">
                    @foreach($departments as $slug => $name)
                        @php($count = $counts['departments'][$slug] ?? 0)
                        <a href="{{ route('jobs.department', $slug) }}" @class(['is-empty' => !$count])>
                            <span>{{ $name }}</span>
                            <span class="department-count">{{ number_format($count) }}<span class="sr-only"> {{ Str::plural('job', $count) }}</span></span>
                        </a>
                    @endforeach
                    <a class="department-all" href="{{ route('jobs.index') }}">
                        <span>View all jobs <flux:icon.arrow-right class="size-4"/></span>
                        <span class="department-count">{{ number_format($counts['total']) }}</span>
                    </a>
                </div>
            </div>
            <a href="{{ route('companies.index') }}" @if ($section === 'companies') aria-current="page" @endif>Companies</a>
            <a href="{{ route('events.index') }}" @if ($section === 'events') aria-current="page" @endif>Events</a>
            <a href="{{ route('for-candidates') }}" @if ($section === 'for-candidates') aria-current="page" @endif>For Candidates</a>
            <div class="relative employer-links" @click.outside="if (open === 'employers') open = null" @focusout="if (open === 'employers' && !$el.contains($event.relatedTarget)) open = null">
                <button type="button" x-ref="employers" aria-controls="employer-menu" @click="open = open === 'employers' ? null : 'employers'"
                    :aria-expanded="open === 'employers'" @if (in_array($section, ['employers', 'candidates'])) aria-current="true" @endif>For Employers<flux:icon.chevron-down class="size-4"/></button>
                <div id="employer-menu" class="employer-menu" x-cloak x-show="open === 'employers'">
                    <a href="{{ route('employers') }}"><flux:icon.building-office class="size-4"/> Employer Overview</a>
                    @if (\App\Models\PlatformSetting::option('candidate_directory'))
                        <a href="{{ route('candidates.index') }}"><flux:icon.user-group class="size-4"/> Find Candidates</a>
                    @endif
                    <a href="{{ route('pricing') }}"><flux:icon.credit-card class="size-4"/> Plans &amp; Pricing</a>
                </div>
            </div>
            <a class="board-help" href="{{ route('help.index') }}" title="Help Center" @if ($section === 'help') aria-current="page" @endif><flux:icon.question-mark-circle class="size-5"/><span>Help</span></a>
            @guest
                <x-board.signup-link class="mobile-only"/>
            @endguest
            @if ($canPost)
                <a class="board-button menu-post" href="{{ $postUrl }}">{{ $postLabel }}</a>
            @endif
        </nav>
        <div class="board-actions">
            @auth
                <a href="{{ route(auth()->user()->dashboardRoute()) }}">Dashboard</a>
            @else
                <a href="{{ route('login') }}">Sign in</a>
            @endauth
            @if ($canPost)
                <a class="board-button" href="{{ $postUrl }}">{{ $postLabel }}</a>
            @endif
            <button type="button" class="mobile-only" aria-label="Toggle navigation" aria-controls="public-navigation"
                x-ref="toggle" :aria-expanded="menu" @click="menu = !menu; open = null">
                <flux:icon.bars-3 class="size-6"/>
            </button>
        </div>
    </div>
</header>
