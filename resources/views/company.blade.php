<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-board.meta :title="$title" :description="$description" :canonical="$canonical" :indexable="$indexable" :image="$company->coverUrl()" />
    <link rel="icon" href="{{ asset('images/icon.svg') }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="board antialiased">
    <header class="board-header">
        <div class="board-wrap board-nav">
            <a class="board-brand" href="{{ route('home') }}"><img src="{{ asset('images/logo.png') }}" width="300" height="43" alt="Car Business Jobs"></a>
            <div class="board-actions">
                <a href="{{ route('jobs.index') }}">All jobs</a>
                @auth
                    <a class="board-clear" href="{{ route(auth()->user()->dashboardRoute()) }}">Dashboard</a>
                @else
                    <a class="board-clear" href="{{ route('login') }}">Sign in</a>
                @endauth
            </div>
        </div>
    </header>
    <main class="careers">
        @if ($preview)
            <div class="board-wrap careers-preview">
                <a class="board-clear" href="{{ route('employer.companies.index') }}">← Companies</a>
                <span>Private preview · Only live, non-confidential jobs appear here.</span>
            </div>
        @endif
        <header class="careers-banner">
            <img class="careers-cover" src="{{ $company->coverUrl() ?? asset('images/automotive.webp') }}" alt="" fetchpriority="high">
            <div class="board-wrap">
                <x-employer.logo :company="$company"/>
                <div class="careers-identity">
                    <div class="careers-eyebrow">Careers at</div>
                    <h1>{{ $company->name }}</h1>
                    <div class="careers-facts">
                        @if ($location)
                            <span><flux:icon.map-pin class="size-4"/>{{ $location }}</span>
                        @endif
                        @if ($website)
                            <a href="{{ $website }}" rel="noopener noreferrer nofollow ugc" target="_blank">Company website <flux:icon.arrow-up-right class="size-4"/></a>
                        @endif
                    </div>
                </div>
            </div>
        </header>
        <div class="careers-tools">
            <div class="board-wrap">
                <nav aria-label="Company profile">
                    <a href="#openings"><span class="hidden sm:inline">Open positions</span><span class="sm:hidden">Jobs</span> <span class="careers-count">{{ $jobs->total() }}</span></a>
                    @if ($company->description || $company->culture)<a href="#about">About</a>@endif
                    @if ($benefits->isNotEmpty())<a href="#benefits">Benefits</a>@endif
                </nav>
                @unless ($preview)
                    <a class="careers-share" href="{{ $company->publicUrl() }}" data-copy-profile>
                        <flux:icon.link class="size-4"/><span aria-live="polite">Copy link</span>
                    </a>
                @endunless
            </div>
        </div>
        <div class="board-wrap careers-body">
            <section id="openings" aria-labelledby="openings-heading">
                <h2 id="openings-heading">Open positions</h2>
                @forelse ($jobs as $job)
                    <a class="careers-opening" href="{{ $job->publicUrl() }}">
                        <div>
                            <h3>{{ $job->title }}</h3>
                            <div class="careers-facts">
                                <span><flux:icon.map-pin class="size-4"/>{{ $job->workplace === App\Enums\Workplace::Remote ? 'Remote · '.implode(', ', $job->eligible_states ?: ['US']) : $job->city.', '.$job->state_code }}</span>
                                <span><flux:icon.briefcase class="size-4"/>{{ $job->employmentType->name }}</span>
                                @if ($job->workplace === App\Enums\Workplace::Hybrid)<span>Hybrid</span>@endif
                            </div>
                            @if ($pay = $job->payLabel())<span class="careers-pay">{{ $pay }}</span>@endif
                        </div>
                        <div class="careers-posted">
                            <time datetime="{{ $job->published_at->toDateString() }}">{{ $job->published_at->format('M j') }}</time>
                            <flux:icon.arrow-right class="size-5"/>
                        </div>
                    </a>
                @empty
                    <p>Approved openings that show your company name will appear here.</p>
                @endforelse
                {{ $jobs->fragment('openings')->links('pagination::tailwind') }}
            </section>
            @if ($company->description || $company->culture || $benefits->isNotEmpty())
                <aside class="careers-info">
                    @if ($company->description || $company->culture)
                        <section id="about">
                            @if ($company->description)
                                <h2>About us</h2>
                                <p>{{ $company->description }}</p>
                            @endif
                            @if ($company->culture)
                                <h2>Working here</h2>
                                <p>{{ $company->culture }}</p>
                            @endif
                        </section>
                    @endif
                    @if ($benefits->isNotEmpty())
                        <section id="benefits">
                            <h2>Benefits</h2>
                            <ul>
                                @foreach ($benefits as $benefit)
                                    <li><flux:icon.check-circle class="size-5"/>{{ $benefit }}</li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                </aside>
            @endif
        </div>
    </main>
</body>
</html>
