@foreach ($history as $update)
    <article class="application-message">
        <strong>{{ $update->kind->label() }}</strong>
        <time datetime="{{ $update->created_at->toAtomString() }}">{{ $update->created_at->format('M j, Y · g:i A T') }}</time>
        <p class="mt-2 whitespace-pre-line">{{ $update->body }}</p>
        @if ($update->next_steps)
            <p class="mt-2 whitespace-pre-line"><strong>Next steps</strong> · {{ $update->next_steps }}</p>
        @endif
        @if ($update->expected_response_on)
            <p class="mt-2">Expected response by {{ $update->expected_response_on->format('M j, Y') }}</p>
        @endif
        @if ($update->answered_at)
            <div class="mt-3 border-t border-[var(--line)] pt-3">
                <strong>Candidate reply</strong>
                <time datetime="{{ $update->answered_at->toAtomString() }}">{{ $update->answered_at->format('M j, Y · g:i A T') }}</time>
                <p class="mt-2 whitespace-pre-line">{{ $update->answer }}</p>
            </div>
        @endif
    </article>
@endforeach
