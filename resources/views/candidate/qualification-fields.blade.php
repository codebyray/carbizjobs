@php
    use App\Support\JobQualifications;

    $criteria = JobQualifications::criteria($job);
@endphp
@if ($criteria)
    <section class="em-card em-fields">
        <div>
            <h2>Job qualifications</h2>
            <p>Do you meet each qualification? Your answers are optional, even for required qualifications. You can still apply if you leave them blank.</p>
            <small>Share a work or training example if helpful. Leave out certificate numbers and private information.</small>
        </div>
        @foreach (collect($criteria)->groupBy('required', preserveKeys: true) as $required => $group)
            <fieldset class="screening-box wrap-anywhere">
                <legend class="font-semibold">{{ $required ? 'Required' : 'Preferred' }} qualifications</legend>
                @foreach ($group as $index => $criterion)
                    @php
                        $label = JobQualifications::label($criterion);
                        $answer = $field("qualifications.$index.answer");
                        $note = $field("qualifications.$index.note");
                    @endphp
                    <div class="grid min-w-0 gap-2" x-data="{ answer: @js($answer), note: @js($note) }">
                        <label for="qualification-{{ $index }}">{{ $label }}</label>
                        <div class="grid gap-2 sm:grid-cols-[10rem_minmax(0,1fr)]" x-show="!reviewing">
                            <select id="qualification-{{ $index }}" name="qualifications[{{ $index }}][answer]" x-model="answer">
                                <option value="">No answer</option>
                                @foreach (JobQualifications::ANSWERS as $key => $option)
                                    <option value="{{ $key }}" @selected($key === $answer)>{{ $option }}</option>
                                @endforeach
                            </select>
                            <input name="qualifications[{{ $index }}][note]" aria-label="Example for {{ $label }}"
                                   maxlength="300" placeholder="Example (optional)" value="{{ $note }}" x-model="note">
                        </div>
                        <div x-cloak x-show="reviewing">
                            <p x-text="(@js(JobQualifications::ANSWERS))[answer] || 'No answer'"></p>
                            <p x-text="note" x-show="note.trim()"></p>
                        </div>
                        @error("qualifications.$index.answer") <small role="alert">{{ $message }}</small> @enderror
                        @error("qualifications.$index.note") <small role="alert">{{ $message }}</small> @enderror
                    </div>
                @endforeach
            </fieldset>
        @endforeach
    </section>
@endif
