@php
    use App\Models\InterviewScorecard;
    $result = $card->feedback;
@endphp
<article class="iv-review">
    <div class="em-row">
        <div class="em-main">
            <strong>{{ $card->reviewer_id === auth()->id() ? 'You' : $card->reviewer->name }}</strong>
            <p>Submitted {{ $card->submitted_at->setTimezone($round->timezone ?? $meeting->timezone)->format('M j, Y · g:i A T') }}</p>
        </div>
        <span class="em-badge draft">{{ InterviewScorecard::RECOMMENDATIONS[$result['recommendation']] }}</span>
        <strong>{{ number_format($card->average(), 1) }} / 5</strong>
    </div>
    <dl class="iv-rating-list">
        @foreach (InterviewScorecard::CRITERIA as $key => [$label])
            <div><dt>{{ $label }}</dt><dd>{{ $result['ratings'][$key] ?: 'N/A' }}</dd></div>
        @endforeach
    </dl>
    @foreach (InterviewScorecard::NOTES as $key => $label)
        @if (filled($result[$key]))
            <div>
                <strong>{{ $label }}</strong>
                <p class="whitespace-pre-wrap">{{ $result[$key] }}</p>
            </div>
        @endif
    @endforeach
</article>
