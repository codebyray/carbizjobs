<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $job->title }} | Car Business Jobs</title>
    <link rel="icon" href="{{ asset('images/icon.svg') }}">
    @vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body class="board antialiased">
    <header class="board-header">
        <div class="board-wrap board-nav">
            <a class="w-52 max-w-[60%]" href="{{ route('home') }}"><img src="{{ asset('images/logo.png') }}" alt="Car Business Jobs"></a>
            <a class="board-clear" href="{{ route('jobs.index') }}">All jobs</a>
        </div>
    </header>
    <main class="employer em-editor px-5 pt-6">
        <div class="em-heading">
            <h1>Job details</h1>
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
        @if (isset($job->is_saved))<a class="em-link" href="{{ route('candidate.saved') }}">View saved jobs →</a>@endif
    </main>
</body>
</html>
