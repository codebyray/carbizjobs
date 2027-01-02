<x-employer.layout title="Hiring feedback">
    <div class="em-editor">
        <div class="em-heading">
            <div>
                <h1>Hiring feedback</h1>
                <p>Rate your experience once per job. Your answers are anonymous. Sharing scores in group ratings is optional. Employers won’t see whether you responded.</p>
            </div>
        </div>
        <p class="text-sm">No one should pressure you to leave, change or disclose a rating. You can report a concern even if you haven’t submitted feedback. <a class="em-link" href="{{ route('disputes.ratings.index') }}">My reports →</a></p>
        <nav class="em-tabs" aria-label="Hiring feedback">
            <a href="{{ route('candidate.hiring-feedback.index') }}" @if (! $sent) aria-current="page" @endif>Available</a>
            <a href="{{ route('candidate.hiring-feedback.index', ['sent' => 1]) }}" @if ($sent) aria-current="page" @endif>Submitted</a>
        </nav>
        <section class="em-card em-list" aria-label="{{ $sent ? 'Submitted feedback' : 'Available for feedback' }}">
            @forelse ($jobs as $job)
                <article class="hiring-feedback-row">
                    <div>
                        <strong>{{ $job->title }}</strong>
                        <p>{{ $job->name }}</p>
                    </div>
                    @if ($sent)
                        <span class="em-badge active">Feedback submitted</span>
                    @else
                        <a class="em-btn primary" aria-label="Rate experience for {{ $job->title }} at {{ $job->name }}" href="{{ route('candidate.hiring-feedback.show', $job->id) }}"><flux:icon.star class="size-4"/> Rate experience</a>
                    @endif
                    <x-hiring-concern :company-id="$job->employer_id" :name="$job->name"/>
                </article>
            @empty
                <div class="em-empty">
                    <flux:icon.star class="size-7"/>
                    <h2>{{ $sent ? 'No feedback submitted yet' : 'No jobs to rate right now' }}</h2>
                    <p>{{ $sent ? 'Jobs you rate will appear here while you still have access.' : 'Eligible jobs appear after a completed interview, a final Quick Apply decision or a confirmed hire.' }}</p>
                    <a class="em-btn" href="{{ route('candidate.submissions.index') }}">Submitted applications</a>
                </div>
            @endforelse
        </section>
        {{ $jobs->links() }}
        <p class="text-sm">{{ $sent ? 'Only your participation is recorded here. We can’t retrieve your answers.' : 'We verify your participation through Car Business Jobs. Confidential listings and jobs you track yourself are excluded.' }}</p>
    </div>
</x-employer.layout>
