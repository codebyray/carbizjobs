@php($status = $listing->effectiveStatus())
<x-employer.layout title="Listing preview">
    <div class="em-editor">
        <a class="em-link" href="{{ route('dashboard') }}">← Job listings</a>
        <div class="em-heading">
            <h1>Listing preview</h1>
            <span class="em-badge {{ $status->value }}">{{ $status->label() }}</span>
        </div>
        @if ($listing->employer->status->value !== 'active')
            <div class="message">
                <div>This company needs approval before its jobs can appear on the board.
                    <a class="em-link" href="{{ route('employer.companies.index') }}">Check company status →</a>
                </div>
            </div>
        @endif
        @if (in_array($status->value, ['rejected', 'archived']) && $listing->review_notes)
            <div class="message error">{{ $listing->review_notes }}</div>
        @endif
        <x-board.job :job="$listing" :preview="true"/>
        <p>{{ $listing->clicks_count }} {{ Str::plural('click', $listing->clicks_count) }} from the job board. Preview clicks are excluded.</p>
        @if ($status->value === 'draft')
            <p>Submission is free. Your 30 days start when this job is published.</p>
        @elseif ($status->value === 'pending')
            <p>Your job is waiting for review. Withdraw it to make changes.</p>
        @elseif ($status->value === 'published')
            <p>Expires {{ $listing->expires_at?->format('M j, Y') }}. Close this listing to edit and resubmit it.</p>
        @endif
        <div class="em-row">
            @can('submit', $listing)
                <form method="POST" action="{{ route('employer.listings.submit', $listing) }}">
                    @csrf
                    <button class="em-btn primary">Submit for review</button>
                </form>
            @endcan
            @can('update', $listing)
                <a class="em-btn" href="{{ route('employer.listings.edit', $listing) }}">{{ in_array($status->value, ['expired', 'archived']) ? 'Edit and relist' : 'Edit job' }}</a>
            @endcan
            @can('unpublish', $listing)
                <form method="POST" action="{{ route('employer.listings.unpublish', $listing) }}" onsubmit="return confirm('{{ $status->value === 'pending' ? 'Withdraw this job from review?' : 'Close this job and remove it from the board?' }}')">
                    @csrf
                    <button class="em-btn">{{ $status->value === 'pending' ? 'Withdraw submission' : 'Close listing' }}</button>
                </form>
            @endcan
            @can('delete', $listing)
                <form method="POST" action="{{ route('employer.listings.destroy', $listing) }}" onsubmit="return confirm('Delete this listing?')">
                    @csrf
                    @method('DELETE')
                    <button class="em-btn danger">Delete listing</button>
                </form>
            @endcan
        </div>
        @include('employer.listings.upgrades')
    </div>
</x-employer.layout>
