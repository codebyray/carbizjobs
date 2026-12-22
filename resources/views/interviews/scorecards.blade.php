<x-employer.layout title="Interview scorecards">
    <div class="em-heading">
        <div>
            <h1>Interview scorecards</h1>
            <p>Rate completed interviews and review feedback for each round.</p>
        </div>
    </div>
    @include('interviews.tabs', ['tab' => 'scorecards'])
    <nav class="em-row mb-5" aria-label="My scorecards">
        @foreach (['all' => 'All rounds', 'pending' => 'Needs my feedback', 'submitted' => 'Submitted by me'] as $value => $label)
            <a href="{{ route('interviews.scorecards.index', ['view' => $value]) }}" @class(['em-btn compact', 'primary' => $filter === $value]) @if ($filter === $value) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @if ($interviews->isEmpty())
        <section class="em-card em-empty">
            <flux:icon.clipboard-document-check class="size-8"/>
            <h2>{{ $filter === 'pending' ? 'No feedback due' : 'No scorecards yet' }}</h2>
            <p>Scorecards open when the listing owner marks an interview completed.</p>
            <a class="em-btn primary" href="{{ route('interviews.index', ['view' => 'attendance']) }}">Review attendance</a>
        </section>
    @else
        <div class="em-card em-list">
            @foreach ($interviews as $meeting)
                @php
                    $owner = $meeting->listing->employer->user_id === $viewer->id;
                    $mine = $meeting->scorecards->first();
                    $time = $meeting->starts_at->setTimezone($meeting->timezone);
                @endphp
                <a class="listing-line iv-item" href="{{ route('interviews.scorecards.show', $meeting) }}">
                    <div class="iv-date">{{ $time->format('M') }}<strong>{{ $time->day }}</strong></div>
                    <div class="em-main">
                        <strong>{{ $owner ? $meeting->candidateName() : $meeting->listing->title }}</strong>
                        <p>{{ $owner ? $meeting->position() : 'Assigned interviewer' }} · {{ $meeting->roundLabel() }}</p>
                        <p>{{ $time->format('M j, Y · g:i A T') }}</p>
                    </div>
                    <div class="iv-summary">
                        <span @class(['em-badge', $mine?->submitted_at ? 'active' : ($mine ? 'draft' : 'pending')])>
                            {{ $mine?->submitted_at ? 'Submitted' : ($mine ? 'Private draft' : 'Needs my feedback') }}
                        </span>
                        @if ($owner && $meeting->submitted_count)
                            <small>{{ $meeting->submitted_count }} {{ Str::plural('scorecard', $meeting->submitted_count) }} submitted</small>
                        @endif
                    </div>
                    <flux:icon.chevron-right class="size-4"/>
                </a>
            @endforeach
        </div>
        {{ $interviews->links() }}
    @endif
</x-employer.layout>
