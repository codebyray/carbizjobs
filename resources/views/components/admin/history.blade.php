@props(['reviews'])
@if ($reviews->isNotEmpty())
    <h2 class="mb-4">Review history</h2>
    <ol class="em-card em-list">
        @foreach ($reviews as $review)
            <li class="listing-line">
                <div class="em-main">
                    <strong>{{ ucfirst($review->previous_status) }} → {{ ucfirst($review->status) }}</strong>
                    <p>{{ $review->reviewer?->name ?? 'Former admin' }} · {{ $review->created_at->format('M j, Y · g:i A T') }}</p>
                    @if ($review->notes)
                        <p class="whitespace-pre-line">{{ $review->notes }}</p>
                    @endif
                </div>
            </li>
        @endforeach
    </ol>
@endif
