@if ($feedback)
    <aside class="em-card hiring-feedback-row" aria-label="Hiring feedback">
        <div>
            <strong>{{ $feedback->sent ? 'Feedback submitted' : 'How was your hiring experience?' }}</strong>
            <p>{{ $feedback->sent ? 'Your individual answers stay private.' : 'Your feedback is optional. The hiring team won’t see your answers.' }}</p>
        </div>
        @unless ($feedback->sent)
            <a class="em-btn primary" href="{{ route('candidate.hiring-feedback.show', $feedback->id) }}"><flux:icon.star class="size-4"/> Rate experience</a>
        @endunless
    </aside>
@endif
