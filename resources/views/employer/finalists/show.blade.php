@php
    use App\Models\Finalist;
    use App\Models\PipelineActivity;
    use App\Models\PipelineEntry;
    $today = now(PipelineEntry::TIMEZONE);
    $mine = $reviews->firstWhere('reviewer_id', $viewer->id);
    $completed = $reviews->whereNotNull('submitted_at');
    $pending = $reviews->whereNull('submitted_at');
    $available = $people->except($reviews->pluck('reviewer_id')->all());
    [$source, $sourceId] = $item->source();
@endphp
<x-employer.layout title="Finalist review">
    <a class="em-link mb-4 inline-block" href="{{ route('employer.finalists.index', ['listing' => $item->job_listing_id]) }}">← Finalists for this position</a>
    <div class="em-heading">
        <div class="min-w-0 wrap-anywhere">
            <div class="em-kicker">Finalist review · Round {{ $item->round }}</div>
            <h1>{{ $item->person() }}</h1>
            <p>{{ $item->listing->title }} · {{ $item->listing->employer->name }} · Job #{{ $item->job_listing_id }}</p>
        </div>
        <div class="em-row">
            <span class="em-badge {{ $item->status === 'offer' ? 'active' : 'draft' }}">{{ Finalist::STATUSES[$item->status] }}</span>
            <a class="em-btn" href="{{ route($source === 'application' ? 'employer.applicants.record' : 'employer.pipeline.record', $sourceId) }}">
                <flux:icon.identification class="size-4"/> Candidate record
            </a>
            @if ($offer)
                <a class="em-btn primary" href="{{ route('offers.show', $offer) }}">View offer <flux:icon.arrow-right class="size-4"/></a>
            @elseif ($prepare)
                <a class="em-btn primary" href="{{ route('offers.create', $item->source()) }}"><flux:icon.document-text class="size-4"/> Prepare job offer</a>
            @endif
        </div>
    </div>
    @if (!$active)
        <p class="message">This application or pipeline card is closed. Review history is read-only.</p>
    @elseif ($owner && $item->status === 'offer' && !$prepare && !$offer)
        <p class="message">Offer preparation is unavailable. Check contact permissions and offer access in the candidate record.</p>
    @endif
    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1.45fr)_minmax(0,1fr)]">
        <div class="grid min-w-0 gap-5">
            @if ($open && $mine && !$mine->submitted_at)
                <form class="em-card em-fields" method="POST" action="{{ route('employer.finalists.submit', [$item, $mine]) }}"
                      data-confirm="Share this evaluation with the listing owner? Submitted feedback is final.">
                    @csrf @method('PATCH')
                    <h2>Your evaluation</h2>
                    <p>Due {{ $mine->due_on->format('M j, Y') }} · Only you and the listing owner can read your feedback.</p>
                    <label>Recommendation
                        <select name="recommendation" required>
                            <option value="">Choose a recommendation</option>
                            @foreach (PipelineActivity::RECOMMENDATIONS as $key => $label)
                                <option value="{{ $key }}" @selected(old('recommendation') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Supporting evidence
                        <textarea name="feedback" required rows="4" maxlength="3000" placeholder="Include job-related strengths, examples or concerns.">{{ is_string(old('feedback')) ? old('feedback') : '' }}</textarea>
                    </label>
                    <button class="em-btn primary justify-self-start">Submit evaluation</button>
                </form>
            @endif
            <section class="em-card em-fields">
                <div class="em-row justify-between">
                    <h2>{{ $owner ? 'Team recommendations' : 'Your review' }}</h2>
                    <span class="em-badge draft">{{ $completed->count() }} of {{ $reviews->count() }} submitted</span>
                </div>
                @if ($owner && $completed->isNotEmpty())
                    <div class="grid grid-cols-3 gap-2">
                        @foreach (PipelineActivity::RECOMMENDATIONS as $key => $label)
                            <div class="rounded-xl bg-[var(--soft)] p-3">
                                <strong class="block text-xl">{{ $completed->where('recommendation', $key)->count() }}</strong>
                                <small>{{ $label }}</small>
                            </div>
                        @endforeach
                    </div>
                @endif
                @forelse ($reviews as $review)
                    <article class="grid gap-2 border-t border-[var(--line)] pt-4 wrap-anywhere">
                        <div class="em-row justify-between">
                            <strong>{{ $review->reviewer?->name ?? 'Former teammate' }}</strong>
                            @if ($review->submitted_at)
                                <span class="em-badge draft">{{ PipelineActivity::RECOMMENDATIONS[$review->recommendation] }}</span>
                            @elseif ($owner && $active && !$people->has($review->reviewer_id))
                                <span class="em-badge rejected">Access unavailable</span>
                            @else
                                <span class="em-badge pending">{{ $review->due_on->toDateString() < $today->toDateString() ? 'Overdue' : 'Due' }} {{ $review->due_on->format('M j, Y') }}</span>
                            @endif
                        </div>
                        @if ($review->submitted_at)
                            <p class="whitespace-pre-line">{{ $review->feedback }}</p>
                            <small>Submitted {{ $review->submitted_at->format('M j, Y · H:i') }} UTC</small>
                        @elseif ($owner && $open)
                            <form method="POST" action="{{ route('employer.finalists.cancel', [$item, $review]) }}" data-confirm="Cancel this outstanding request and stop its reminder?">
                                @csrf @method('DELETE')
                                <input type="hidden" name="revision" value="{{ $item->revision }}">
                                <button class="em-btn compact">Cancel request</button>
                            </form>
                        @endif
                    </article>
                @empty
                    <p>No evaluations in this round.</p>
                @endforelse
            </section>
            @if ($owner && $active)
                <form class="em-card em-fields" method="POST" action="{{ route('employer.finalists.decide', $item) }}"
                      data-confirm="Record this internal decision? Ending the round closes outstanding requests. No offer or rejection will be sent.">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $item->revision }}">
                    <h2>Hiring decision</h2>
                    <p>Only you can see the reason. This won’t change the pipeline stage or contact the candidate.</p>
                    @if ($pending->isNotEmpty())
                        <p>{{ $pending->count() }} outstanding · Selecting for offer, passing or removing ends this round.</p>
                    @endif
                    <label>Decision
                        <select name="status" required>
                            <option value="">Choose a decision</option>
                            @foreach (Finalist::STATUSES as $key => $label)
                                @if ($key !== $item->status && ($open || $key === 'review'))
                                    <option value="{{ $key }}">{{ $key === 'review' ? ($open ? 'Resume review' : 'Reopen in a new round') : $label }}</option>
                                @endif
                            @endforeach
                        </select>
                    </label>
                    <label>Reason for decision
                        <textarea name="reason" required rows="3" maxlength="2000" placeholder="Summarize the job-related evidence behind this decision.">{{ is_string(old('reason')) ? old('reason') : '' }}</textarea>
                    </label>
                    <button class="em-btn primary justify-self-start">Record decision</button>
                </form>
            @endif
        </div>
        @if ($owner)
            <aside class="grid min-w-0 gap-5">
                @if ($open)
                    <section class="em-card em-fields">
                        <h2>Request an evaluation</h2>
                        <p>{{ $source === 'application' ? 'Only you and the current assigned recruiter with candidate consent can evaluate this application.' : 'Choose yourself or a recruiter with access to this candidate’s pipeline card.' }}</p>
                        @if ($available->isNotEmpty())
                            <form class="grid gap-4" method="POST" action="{{ route('employer.finalists.assign', $item) }}" data-confirm="Request a private evaluation by this deadline?">
                                @csrf
                                <input type="hidden" name="revision" value="{{ $item->revision }}">
                                <label>Reviewer
                                    <select name="reviewer" required>
                                        <option value="">Choose a reviewer</option>
                                        @foreach ($available as $person)
                                            <option value="{{ $person->id }}">{{ $person->name }}{{ $person->id === $viewer->id ? ' (you)' : '' }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label>Evaluation due (Eastern time)
                                    <input type="date" name="due_on" required min="{{ $today->toDateString() }}" value="{{ $today->copy()->addDays(3)->toDateString() }}">
                                </label>
                                <small>Outstanding evaluations get one reminder on the due date.</small>
                                <button class="em-btn primary justify-self-start">Request evaluation</button>
                            </form>
                        @else
                            <p>All eligible reviewers have been included.</p>
                        @endif
                    </section>
                @endif
                <section class="em-card em-fields">
                    <h2>Decision history</h2>
                    @foreach ($history as $event)
                        <div class="grid gap-1 border-t border-[var(--line)] pt-3 wrap-anywhere">
                            <strong>{{ Finalist::STATUSES[$event->status] }} · Round {{ $event->round }}</strong>
                            <small>{{ $viewer->name }} · {{ $event->created_at->format('M j, Y · H:i') }} UTC</small>
                            @if ($event->reason)<p class="whitespace-pre-line">{{ $event->reason }}</p>@endif
                        </div>
                    @endforeach
                </section>
                @if ($past->isNotEmpty())
                    <section class="em-card em-fields">
                        <h2>Previous evaluations</h2>
                        @foreach ($past as $review)
                            <div class="wrap-anywhere">
                                <strong>{{ $review->reviewer?->name ?? 'Former teammate' }} · Round {{ $review->round }}</strong>
                                <p>{{ PipelineActivity::RECOMMENDATIONS[$review->recommendation] }}</p>
                                <p class="whitespace-pre-line">{{ $review->feedback }}</p>
                            </div>
                        @endforeach
                    </section>
                @endif
            </aside>
        @endif
    </div>
</x-employer.layout>
