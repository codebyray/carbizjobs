<div class="em-heading">
    <div>
        <h1>{{ $title }}</h1>
        <p>{{ $subtitle }}</p>
    </div>
    <div class="em-row match-links">
        @if (request()->routeIs('candidate.employers.saved'))
            <a class="em-btn primary" href="{{ route('candidate.employers.index') }}"><flux:icon.sparkles class="size-4"/> Employer matches</a>
        @else
            @can('jobs.saved.view')
                <a class="em-btn primary" href="{{ route('candidate.employers.saved') }}"><flux:icon.bookmark class="size-4"/> Saved employers</a>
            @endcan
        @endif
        <a class="em-btn" href="{{ route('companies.index') }}">Browse companies <flux:icon.arrow-right class="size-4"/></a>
    </div>
</div>
