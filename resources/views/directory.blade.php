<x-board.layout>
    <x-slot:head>
        <x-board.meta :title="$heading.($page > 1 ? ' · Page '.$page : '')" :canonical="$canonical"
            :description="$heading.'. Browse current openings posted directly by employers and apply on their websites.'" />
    </x-slot:head>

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
</x-board.layout>
