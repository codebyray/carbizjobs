@php
    use App\Models\InterviewScorecard;
    $draft = $mine?->feedback ?? [];
    $restore = $errors->any() && ! $errors->has('revision') && old('form_key') === $meeting->id.'-'.auth()->id();
    $value = function ($field) use ($draft, $restore) {
        $input = $restore ? old($field) : data_get($draft, $field);
        return is_scalar($input) ? (string) $input : '';
    };
@endphp
<form method="post" action="{{ route('interviews.scorecards.save', $meeting) }}" class="iv-grid iv-scorecard"
      data-confirm="Drafts are private. Submitted feedback is final and visible to you and the listing owner. The candidate won’t be notified."
      x-data="{ average: '—', refresh() {
          const ratings = Array.from(this.$root.querySelectorAll('input[type=radio]:checked'), el => Number(el.value)).filter(Boolean)
          this.average = ratings.length ? (ratings.reduce((a,b) => a+b, 0) / ratings.length).toFixed(1) : '—'
      }}" x-init="refresh()" @change="refresh()">
    @csrf
    @method('PUT')
    <input type="hidden" name="revision" value="{{ $mine?->revision ?? 0 }}">
    <input type="hidden" name="form_key" value="{{ $meeting->id }}-{{ auth()->id() }}">
    <section class="em-card em-fields iv-rubric">
        <div>
            <h2>Your scorecard</h2>
            <p>Rate each skill against the job requirements. Choose N/A if you didn’t assess it.</p>
        </div>
        <div class="iv-scale">
            <span><strong>1</strong> Well below</span>
            <span><strong>3</strong> Meets expectations</span>
            <span><strong>5</strong> Exceptional</span>
        </div>
        @foreach (InterviewScorecard::CRITERIA as $key => [$label, $hint])
            <fieldset>
                <legend>{{ $label }}</legend>
                <p>{{ $hint }}</p>
                <div class="iv-choices">
                    @foreach (InterviewScorecard::RATINGS as $score => $description)
                        <label title="{{ $description }}">
                            <input type="radio" name="ratings[{{ $key }}]" value="{{ $score }}"
                                @checked($value("ratings.$key") === (string) $score)
                                aria-label="{{ $score ? $score.' · '.$description : $description }}">
                            <span>{{ $score ?: 'N/A' }}</span>
                        </label>
                    @endforeach
                </div>
                @error('ratings.'.$key)<small class="iv-error">{{ $message }}</small>@enderror
            </fieldset>
        @endforeach
        @error('ratings')<p class="iv-error">{{ $message }}</p>@enderror
    </section>
    <aside class="em-card em-fields iv-assessment">
        <div class="em-row">
            <h2>Feedback</h2>
            <span class="em-badge draft">{{ $mine ? 'Private draft' : 'Not submitted' }}</span>
        </div>
        <div class="iv-average">
            <span>Average rating</span>
            <strong aria-live="polite"><span x-text="average">—</span> / 5</strong>
        </div>
        <label>Recommendation
            <select name="recommendation">
                <option value="">Choose a recommendation</option>
                @foreach (InterviewScorecard::RECOMMENDATIONS as $key => $label)
                    <option value="{{ $key }}" @selected($value('recommendation') === $key)>{{ $label }}</option>
                @endforeach
            </select>
            @error('recommendation')<small class="iv-error">{{ $message }}</small>@enderror
        </label>
        <p>Include at least one example from the interview. Focus on job requirements and leave out personal details.</p>
        @foreach (InterviewScorecard::NOTES as $key => $label)
            <label>{{ $label }}
                <textarea name="{{ $key }}" rows="3" maxlength="2000">{{ $value($key) }}</textarea>
                @error($key)<small class="iv-error">{{ $message }}</small>@enderror
            </label>
        @endforeach
        <small>Only you can see your draft. Submitted feedback is final and visible to you and the listing owner. It won’t change the application or notify the candidate.</small>
        <div class="em-row">
            <button name="action" value="draft" class="em-btn"><flux:icon.pencil-square class="size-4"/> Save draft</button>
            <button name="action" value="submit" class="em-btn primary"><flux:icon.check class="size-4"/> Submit feedback</button>
        </div>
    </aside>
</form>
