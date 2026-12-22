@php
    use App\Models\InterviewScorecard;
    $editable = ! $mine?->submitted_at && auth()->user()->can('applications.own.update');
    $time = $meeting->starts_at->setTimezone($meeting->timezone);
@endphp
<x-employer.layout title="Interview scorecard">
    <a class="em-link" href="{{ route('interviews.scorecards.index') }}">← All scorecards</a>
    <div class="em-heading">
        <div>
            <div class="em-kicker">{{ $meeting->roundLabel() }}</div>
            <h1>{{ $owner ? $meeting->candidateName() : $meeting->listing->title }}</h1>
            <p>{{ $owner ? $meeting->position() : 'Assigned interviewer' }} · {{ $time->format('M j, Y · g:i A T') }}</p>
        </div>
        @if ($owner)
            <div class="em-row">
                <a class="em-btn" href="{{ route('interviews.show', $meeting) }}"><flux:icon.calendar-days class="size-4"/> Interview details</a>
                @if ($canOffer)
                    <a class="em-btn primary" href="{{ route('offers.create', $meeting->application_submission_id ? ['application', $meeting->application_submission_id] : ['pipeline', $meeting->pipeline_entry_id]) }}">
                        <flux:icon.document-text class="size-4"/> Manage job offer
                    </a>
                @endif
            </div>
        @endif
    </div>
    @if ($editable)
        @include('interviews.scorecard-form')
    @endif
    @if ($owner)
        @foreach ($rounds as $round)
            @if ($round->is($meeting) || $round->scorecards->isNotEmpty())
                <section class="em-card em-fields iv-feedback">
                    <div class="em-row">
                        <h2>{{ $round->is($meeting) ? 'Submitted feedback' : $round->roundLabel() }}</h2>
                        @unless ($round->is($meeting))
                            <a class="em-btn compact" href="{{ route('interviews.scorecards.show', $round) }}">View round {{ $round->round_number }}</a>
                        @endunless
                    </div>
                    @if ($round->scorecards->isEmpty())
                        <p>No feedback submitted for this round yet. Drafts stay private to each reviewer.</p>
                    @else
                        @if ($round->scorecards->count() > 1)
                            <div class="iv-comparison">
                                <div class="em-kicker">Round averages</div>
                                @foreach (InterviewScorecard::CRITERIA as $key => [$label])
                                    @php
                                        $scores = $round->scorecards->map(fn ($card) => $card->feedback['ratings'][$key])->filter();
                                    @endphp
                                    <div class="iv-result">
                                        <span>{{ $label }}</span>
                                        <span class="iv-track"><span style="width: {{ ($scores->avg() ?? 0) * 20 }}%"></span></span>
                                        <strong>{{ $scores->isEmpty() ? 'N/A' : number_format($scores->avg(), 1).' / 5' }}</strong>
                                    </div>
                                @endforeach
                                <small>Each average uses only the reviewers who assessed that skill.</small>
                            </div>
                        @endif
                        <div class="iv-reviewers">
                            @foreach ($round->scorecards as $card)
                                @include('interviews.scorecard-result')
                            @endforeach
                        </div>
                    @endif
                </section>
            @endif
        @endforeach
    @elseif ($mine?->submitted_at)
        <section class="em-card em-fields iv-feedback">
            <h2>Your submitted feedback</h2>
            @include('interviews.scorecard-result', ['card' => $mine])
        </section>
    @endif
</x-employer.layout>
