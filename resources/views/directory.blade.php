<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-board.meta :title="$heading.($page > 1 ? ' · Page '.$page : '')" :canonical="$canonical"
        :description="$heading.'. Browse current openings posted directly by employers and apply on their websites.'" />
    <link rel="icon" href="{{ asset('images/icon.svg') }}">
    @vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body class="board antialiased">
    <header class="board-header">
        <div class="board-wrap board-nav">
            <a class="board-brand" href="{{ route('home') }}"><img src="{{ asset('images/logo.png') }}" width="300" height="43" alt="Car Business Jobs"></a>
            <a class="board-clear" href="{{ route('jobs.index') }}">All jobs</a>
        </div>
    </header>
    <main class="employer em-editor px-5 pt-6">
        <div class="em-heading">
            <div>
                <h1>{{ $heading }}</h1>
                <p>{{ number_format($jobs->total()) }} {{ Str::plural('opening', $jobs->total()) }} posted directly by employers</p>
            </div>
            <a class="em-btn primary" href="{{ route('jobs.index', $filters) }}">Search all sources</a>
        </div>
        <section class="em-card em-list" aria-label="Current openings">
            @foreach ($jobs as $job)
                <div class="listing-line" data-impression="search:{{ $job->id }}">
                    <div class="em-main">
                        <h2><a class="em-link" href="{{ $job->publicUrl('search') }}">{{ $job->title }}</a></h2>
                        <p>{{ $job->publicCompanyName() }} · {{ $job->workplace === App\Enums\Workplace::Remote ? 'Remote · '.implode(', ', $job->eligible_states ?: ['US']) : $job->city.', '.$job->state_code }} · {{ $job->employmentType->name }}</p>
                        @if ($job->summary)<p>{{ Str::limit($job->summary, 180) }}</p>@endif
                    </div>
                    <time datetime="{{ $job->published_at->toDateString() }}">{{ $job->published_at->format('M j') }}</time>
                </div>
            @endforeach
        </section>
        {{ $jobs->links() }}
    </main>
</body>
</html>
