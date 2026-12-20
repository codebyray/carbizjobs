<section class="em-card em-list">
    @forelse ($saved as $item)
        @php
            $job = $item->listing();
            $kind = $item->job_listing_id ? 'direct' : 'partner';
            $id = $item->job_listing_id ?? $item->external_job_id;
        @endphp
        <div class="listing-line">
            <span class="em-logo"><flux:icon.bookmark variant="solid" class="size-5"/></span>
            <div class="em-main">
                @if ($job)
                    <a class="em-link" href="{{ route('jobs.show',[$kind,$id]) }}"><strong>{{ $job->title }}</strong></a>
                    <p>{{ $kind === 'direct' ? $job->publicCompanyName() : $job->company_name }} · {{ $job->city ? $job->city.', '.$job->state_code : 'Remote' }}</p>
                    @if ($kind === 'partner')<small>via {{ $job->source->attribution ?: $job->source->name }}</small>@endif
                @else
                    <strong>Listing unavailable</strong>
                    <p>This job is no longer on the board.</p>
                @endif
            </div>
            <small>Saved {{ $item->created_at->format('M j, Y') }}</small>
            @can('jobs.saved.delete')
                <form action="{{ route('candidate.bookmark',[$kind,$id]) }}" method="POST">
                    @csrf @method('DELETE')
                    <button class="em-btn" aria-label="Remove {{ $job?->title ?? 'unavailable job' }}">Remove</button>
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
