@can('applications.own.update')
    @if ($reviewId = $finalistLinks[$position.'-'.$personId] ?? null)
        <a href="{{ route('employer.finalists.show', $reviewId) }}" class="em-btn compact primary">
            <flux:icon.star class="size-4"/> Finalist review
        </a>
    @elseif ($canNominate)
        <form method="POST" action="{{ route('employer.finalists.store', $target) }}"
              data-confirm="Add {{ $personName }} to the finalists for this job? This is internal and won’t contact the candidate.">
            @csrf
            <button class="em-btn compact" aria-label="Add {{ $personName }} to finalists">
                <flux:icon.star class="size-4"/> Add to finalists
            </button>
        </form>
    @endif
@endcan
