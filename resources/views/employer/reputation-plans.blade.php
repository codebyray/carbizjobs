@php
    use App\Services\HiringFeedback;
    $available = array_diff_key($scores, $active->all());
    $restore = old('snapshot') === $profile->snapshotKey();
@endphp
<section id="improvements" class="portal-section">
    <header class="portal-section-title">
        <h2><flux:icon.clipboard-document-check class="size-5"/> Improvement plans</h2>
        <span class="em-badge">Private to owner</span>
    </header>
    <p class="subscription-note">Track one action per category. Scores are cumulative and may include earlier feedback. A change alone cannot show what caused it. Review dates use UTC.</p>
    @if ($available)
        <form class="em-fields rep-form" method="post" action="{{ route('employer.analytics.reputation.store',$company) }}">
            @csrf
            <input type="hidden" name="snapshot" value="{{ $profile->snapshotKey() }}">
            <div class="rep-inputs">
                <label>Category and starting score
                    <select name="category" required>
                        @foreach ($available as $key => $score)
                            <option value="{{ $key }}" @selected($restore && old('category') === $key)>{{ HiringFeedback::RATINGS[$key][0] }} · {{ number_format($score['average'],1) }}/5</option>
                        @endforeach
                    </select>
                </label>
                <label>Target out of 5
                    <input type="number" name="target" step="0.1" min="1" max="5" required value="{{ $restore ? old('target') : '' }}" placeholder="4.5">
                </label>
                <label>Review on
                    <input type="date" name="review_on" min="{{ today('UTC')->addDay()->toDateString() }}" required value="{{ $restore ? old('review_on') : '' }}">
                </label>
            </div>
            <label>What will you change?
                <textarea name="plan" minlength="10" maxlength="400" rows="2" required placeholder="Send a written agenda before each interview.">{{ $restore ? old('plan') : '' }}</textarea>
                <small>Choose a target at or above the starting score. Leave out candidate names and personal details.</small>
            </label>
            <div><button class="em-btn primary"><flux:icon.plus class="size-4"/> Start improvement plan</button></div>
        </form>
    @endif
    @foreach ([$active, $closed] as $plans)
        @continue($plans->isEmpty())
        <h3 class="rep-subtitle">{{ $loop->first ? 'Active plans' : 'Recent history' }}</h3>
        @foreach ($plans as $plan)
            @php
                $label = HiringFeedback::RATINGS[$plan->category][0];
                $progress = $plan->progress($scores[$plan->category]);
            @endphp
            <article class="em-fields rep-plan">
                <div class="em-row">
                    <strong>{{ $label }}</strong>
                    @if ($plan->finished_at)
                        <span class="em-badge">{{ ucfirst($plan->status) }} · {{ $plan->finished_at->format('M j, Y') }}</span>
                    @else
                        <span class="em-badge {{ $plan->review_on->lte(today()) ? 'pending' : '' }}">{{ $plan->review_on->lte(today()) ? 'Review due' : 'Review on' }} {{ $plan->review_on->format('M j, Y') }}</span>
                    @endif
                </div>
                <p>{{ $plan->plan }}</p>
                <div class="em-row">
                    <span>Start {{ number_format($plan->baseline,1) }} · {{ $plan->baseline_count }} ratings</span>
                    <span>Target {{ number_format($plan->target,1) }}</span>
                    @if ($progress['additional'] > 0)
                        <span>{{ $plan->finished_at ? 'Final' : 'Current' }} {{ number_format($progress['score'],1) }} ({{ $delta($progress['change']) }}) · {{ $progress['additional'] }} additional ratings</span>
                        <strong>{{ $progress['met'] ? 'Target met' : 'Below target' }}</strong>
                    @else
                        <span>{{ $plan->finished_at ? 'No new scores at close' : 'Awaiting new approved ratings' }}</span>
                    @endif
                </div>
                @unless ($plan->finished_at)
                    <form method="post" class="em-row" action="{{ route('employer.analytics.reputation.finish',[$company,$plan]) }}" data-confirm="{{ $company->name }} · {{ $label }}">
                        @csrf
                        @method('PATCH')
                        <button class="em-btn compact primary" name="status" value="completed">Complete plan</button>
                        <button class="em-btn compact" name="status" value="stopped">Stop plan</button>
                    </form>
                @endunless
            </article>
        @endforeach
    @endforeach
</section>
