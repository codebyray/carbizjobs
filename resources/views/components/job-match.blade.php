@props(['fit', 'compact' => false, 'open' => false])
@if ($fit)
    @if ($compact)
        <span @class(['fit-label', 'fit-review' => $fit['review']])>
            <flux:icon :icon="$fit['review'] ? 'clipboard-document-check' : 'sparkles'" class="size-4 shrink-0"/>
            {{ $fit['title'] }}
        </span>
    @else
        <details @class(['fit-details', 'fit-review' => $fit['review']]) @if ($open) open @endif>
            <summary><strong>{{ $fit['title'] }}</strong> · Your job match</summary>
            @if ($fit['review'])
                <div class="fit-check"><strong>Check these requirements</strong><br>{{ implode(' · ', $fit['review']) }}</div>
            @endif
            @if ($fit['matches'])
                <div><strong>What matches</strong><br>{{ implode(' · ', $fit['matches']) }}</div>
            @endif
            <div class="fit-note">Based on <a href="{{ route('candidate.recommendations.preferences') }}">your private preferences</a> and details the employer listed. Check the full requirements before applying.</div>
        </details>
    @endif
@endif
