<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-board.meta :title="$title" :description="$description" :canonical="$job->publicUrl()" :indexable="$indexable" />
    @if ($posting)
        <script type="application/ld+json">{!! Illuminate\Support\Js::encode($posting) !!}</script>
    @endif
    <link rel="icon" href="{{ asset('images/icon.svg') }}">
    @vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body class="board antialiased">
    <header class="board-header">
        <div class="board-wrap board-nav">
            <a class="w-52 max-w-[60%]" href="{{ route('home') }}"><img src="{{ asset('images/logo.png') }}" alt="Car Business Jobs"></a>
            <a class="board-clear" href="{{ auth()->check() ? route('dashboard') : route('jobs.index') }}">{{ auth()->check() ? 'Dashboard' : 'All jobs' }}</a>
        </div>
    </header>
    <main class="employer em-editor px-5 pt-6">
        <div class="em-heading">
            @auth
                <a class="em-link" href="{{ route('jobs.index') }}">← Browse all jobs</a>
            @else
                <span class="text-sm font-semibold text-slate-600">{{ $kind === 'direct' ? 'Direct listing' : 'Partner listing' }}</span>
            @endauth
            @if (isset($job->is_saved))
                @can($job->is_saved ? 'jobs.saved.delete' : 'jobs.saved.create')
                    <form action="{{ route('candidate.bookmark',[$kind,$job->id]) }}" method="POST">
                        @csrf @method($job->is_saved ? 'DELETE' : 'PUT')
                        <input type="hidden" name="return_to" value="listing">
                        <button class="em-btn"><flux:icon.bookmark class="size-4" :variant="$job->is_saved ? 'solid' : 'outline'"/>{{ $job->is_saved ? 'Remove saved job' : 'Save job' }}</button>
                    </form>
                @endcan
            @elseif (auth()->guest())
                <a class="em-link" href="{{ route('login') }}">Sign in to save jobs</a>
            @endif
        </div>
        @if (session('notice'))<div class="message success" role="status">{{ session('notice') }}</div>@endif
        <x-board.job :job="$job" standalone/>
        @if ($kind === 'direct' && ! $job->is_confidential)
            <section class="em-card em-fields">
                <h2>About {{ $job->publicCompanyName() }}</h2>
                @if ($job->employer->description)
                    <p class="whitespace-pre-line">{{ Str::limit($job->employer->description, 360) }}</p>
                @endif
                <a class="em-link" href="{{ $job->employer->publicUrl() }}">View company and open positions →</a>
            </section>
        @endif
        @if ($links)
            <nav class="em-card em-fields" aria-label="Explore more jobs">
                <h2>Explore more jobs</h2>
                <div class="em-row">
                    @foreach ($links as $url => $label)
                        <a class="em-btn" href="{{ $url }}">{{ $label }}</a>
                    @endforeach
                </div>
            </nav>
        @endif
        @if ($related->isNotEmpty())
            <section class="em-card em-fields">
                <h2>Similar openings</h2>
                @foreach ($related as $opening)
                    <div>
                        <a class="em-link" href="{{ $opening->publicUrl() }}">{{ $opening->title }}</a>
                        <p>{{ $opening->publicCompanyName() }} · {{ $opening->city ? $opening->city.', '.$opening->state_code : 'Remote' }}</p>
                    </div>
                @endforeach
            </section>
        @endif
        @if (isset($job->is_saved))<a class="em-link" href="{{ route('candidate.saved') }}">View saved jobs →</a>@endif
    </main>
</body>
</html>
