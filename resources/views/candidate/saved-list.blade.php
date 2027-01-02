<section @class(['em-card em-list', 'saved-compact' => $compact ?? false])>
    @forelse ($saved as $item)
        @php
            $job = $item->listing();
            $kind = $item->job_listing_id ? 'direct' : 'partner';
            $id = $item->job_listing_id ?? $item->external_job_id;
        @endphp
        <div class="listing-line" @if ($job) data-impression="saved:{{ $job->id }}{{ $kind === 'partner' ? ':partner' : '' }}" @endif>
            <span class="em-logo"><flux:icon.bookmark variant="solid" class="size-5"/></span>
            <div class="em-main">
                @if ($job)
                    <a class="em-link" href="{{ $job->publicUrl('saved') }}"><strong>{{ $job->title }}</strong></a>
                    <p>{{ $kind === 'direct' ? $job->publicCompanyName() : $job->company_name }} · {{ $job->city ? $job->city.', '.$job->state_code : 'Remote' }}</p>
                    @if ($kind === 'partner')<small>via {{ $job->source->attribution ?: $job->source->name }}</small>@endif
                @else
                    <strong>Listing unavailable</strong>
                    <p>This job is no longer on the board.</p>
                @endif
                @if ($job && ! ($compact ?? false) && ! $job->previewOnly() && auth()->user()->can(['jobs.view', 'profile.own.view']))
                    <div class="em-row text-sm">
                        <a class="em-link" href="{{ route('candidate.resumes.match', ['job' => $kind.'-'.$id]) }}">Match my resume →</a>
                        @can('profile.own.update')
                            <a class="em-link" href="{{ route('candidate.letters.create', ['job' => $kind.'-'.$id]) }}">Write cover letter →</a>
                        @endcan
                    </div>
                @endif
                <small>Saved {{ $item->created_at->format('M j, Y') }}</small>
            </div>
            @if ($job && ! ($compact ?? false) && auth()->user()->can('jobs.view'))
                <x-board.compare-button :job="$job" :kind="$kind" class="em-btn"/>
            @endif
            @if ($job && ! ($compact ?? false) && auth()->user()->can('applications.own.view'))
                <a class="em-btn" href="{{ route('candidate.applications.track', [$kind, $id]) }}">
                    <flux:icon.clipboard-document-list class="size-4"/> Track application
                </a>
            @endif
            @can('jobs.saved.delete')
                <form action="{{ route('candidate.bookmark',[$kind,$id]) }}" method="POST">
                    @csrf @method('DELETE')
                    <button class="em-btn" aria-label="Remove {{ $job?->title ?? 'unavailable job' }}" title="Remove from saved jobs">
                        <flux:icon.bookmark-slash class="size-4"/>
                        @unless ($compact ?? false) Remove @endunless
                    </button>
                </form>
            @endcan
        </div>
    @empty
        <div class="em-empty">
            <flux:icon.bookmark class="size-8"/>
            <h2>No saved jobs yet</h2>
            <p>Use the bookmark on a job to save it here.</p>
            <a class="em-link" href="{{ route('jobs.index') }}">Browse openings →</a>
        </div>
    @endforelse
</section>
