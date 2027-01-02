@php
    use App\Models\InterviewPractice;
    use App\Models\InterviewQuestion;
    $index = $practice->answered();
    $total = count($practice->questions);
    $back = route('interviews.practice.index', $meeting ? ['interview' => $meeting->id] : []);
@endphp
<x-employer.layout title="Interview practice">
    <div class="em-editor">
        <a class="em-link" href="{{ $back }}">← Interview practice</a>
        <div class="em-heading">
            <div>
                <div class="em-kicker">{{ $practice->completed_at ? 'Session review' : 'Interview practice' }}</div>
                <h1>{{ $practice->role_name }}</h1>
                <p>{{ $index }} of {{ $total }} rated · Private to you</p>
            </div>
            @if ($meeting)
                <a class="em-btn" href="{{ route('interviews.prepare', $meeting) }}">Interview preparation</a>
            @endif
        </div>

        @if ($practice->completed_at)
            <section class="em-card em-fields">
                <h2>Practice complete</h2>
                <p>Review your self-assessments and pick one detail to strengthen next time.</p>
                @foreach ($practice->questions as $position => $question)
                    @php $response = $practice->responses[$position]; @endphp
                    <article class="practice-review">
                        <div class="prep-heading">
                            <span class="em-kicker">{{ InterviewQuestion::TOPICS[$question['topic']] }}</span>
                            <span class="em-badge {{ $response['rating'] === 'ready' ? 'active' : 'pending' }}">{{ InterviewPractice::RATINGS[$response['rating']] }}</span>
                        </div>
                        <strong>{{ $question['title'] }}</strong>
                        <p class="whitespace-pre-line">{{ $response['answer'] ?? 'No written answer' }}</p>
                        @if ($response['reflection'])
                            <strong>Next time</strong>
                            <p class="whitespace-pre-line">{{ $response['reflection'] }}</p>
                        @endif
                        <p class="practice-hint">{{ $question['guidance'] }}</p>
                        @can('applications.own.update')
                            <a class="em-btn compact" href="{{ route('interviews.answers.create', ['practice' => $practice->id, 'position' => $position]) }}">Build STAR answer</a>
                        @endcan
                    </article>
                @endforeach
                <div class="em-row">
                    <a class="em-btn primary" href="{{ $back }}">Choose another session</a>
                    <a class="em-btn" href="{{ route('interviews.readiness') }}">View readiness</a>
                </div>
            </section>
        @else
            @php
                $question = $practice->questions[$index];
                $response = $practice->responses[$index] ?? [];
                $editable = auth()->user()->can('applications.own.update');
            @endphp
            <form method="post" class="em-card em-fields practice-answer" autocomplete="off"
                  action="{{ route('interviews.practice.answer', $practice) }}" x-data="{ dirty: false }"
                  @input="dirty = true" @submit="dirty = false"
                  @beforeunload.window="if (dirty) { $event.preventDefault(); $event.returnValue = true }">
                @csrf @method('PUT')
                <input type="hidden" name="revision" value="{{ $practice->revision }}">
                <div class="em-kicker">Question {{ $index + 1 }} of {{ $total }} · {{ InterviewQuestion::TOPICS[$question['topic']] }}</div>
                <h2>{{ $question['title'] }}</h2>
                <details class="practice-hint">
                    <summary>Show coaching tip</summary>
                    <p class="mt-2 whitespace-pre-line">{{ $question['guidance'] }}</p>
                </details>
                @if ($editable)
                    @include('interviews.answers.picker', ['target' => 'answer'])
                @endif
                <label>Your answer (optional)
                    <textarea name="answer" rows="6" maxlength="4000" @readonly(!$editable)
                        placeholder="Practice aloud or write your answer here.">{{ $response['answer'] ?? '' }}</textarea>
                </label>
                <fieldset>
                    <legend class="font-semibold">How did your answer feel?</legend>
                    <p class="my-2 text-sm">Consider how clearly you explained your actions and the result. Choose a rating to continue.</p>
                    <div class="practice-ratings">
                        @foreach (InterviewPractice::RATINGS as $value => $label)
                            <label>
                                <input type="radio" name="rating" required value="{{ $value }}" @checked(($response['rating'] ?? null) === $value) @disabled(!$editable)>
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <label>What would you improve next time? (optional)
                    <textarea name="reflection" rows="2" maxlength="1000" @readonly(!$editable)>{{ $response['reflection'] ?? '' }}</textarea>
                </label>
                @if ($editable)
                    <div class="em-row">
                        <button class="em-btn primary" name="action" value="next">{{ $index + 1 === $total ? 'Finish practice' : 'Save and continue' }}</button>
                        <button class="em-btn" name="action" value="draft" formnovalidate>Save draft</button>
                        <small x-show="dirty" x-cloak>Unsaved changes</small>
                    </div>
                @endif
            </form>
        @endif
        @can('applications.own.update')
            <form method="post" action="{{ route('interviews.practice.destroy', $practice) }}"
                data-confirm="Permanently delete this practice session, including all your answers and ratings?">
                @csrf @method('DELETE')
                <input type="hidden" name="revision" value="{{ $practice->revision }}">
                <button class="em-link" style="color:var(--negative)">Delete session</button>
            </form>
        @endcan
    </div>
</x-employer.layout>
