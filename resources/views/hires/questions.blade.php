<section id="questions" class="em-card scroll-mt-28">
    <header class="portal-section-title flex-wrap gap-2">
        <h2><flux:icon.chat-bubble-left-right class="size-5"/> First-day questions</h2>
        @if ($hire->open_questions)
            <span class="em-badge pending">{{ $hire->open_questions }} awaiting reply</span>
        @endif
    </header>
    <div class="offer-body">
        @if (!$owner && $viewer->can('applications.own.update'))
            <form method="post" action="{{ route('hires.questions.store', $hire) }}" class="em-fields"
                  data-confirm="Send your question to {{ $terms['company'] }}?">
                @csrf
                <input type="hidden" name="question_for" value="{{ $hire->getKey() }}">
                <label>Ask a question
                    <textarea required maxlength="750" rows="2" name="question" placeholder="What should I bring for orientation?">{{ old('question_for') == $hire->getKey() && is_string(old('question')) ? old('question') : '' }}</textarea>
                </label>
                <small>Keep questions about your first day here. Leave out sensitive personal or payroll information.</small>
                <button class="em-btn primary justify-self-start"><flux:icon.paper-airplane class="size-4"/> Send question</button>
            </form>
        @elseif ($questions->isEmpty())
            <p>Questions from {{ $terms['candidate'] }} will appear here.</p>
        @endif
        @foreach ($questions as $question)
            <article class="grid gap-3 rounded-xl bg-[var(--soft)] p-4">
                <div>
                    <strong>{{ $owner ? $terms['candidate'] : 'You' }}</strong>
                    <small class="ml-1">{{ $question->created_at->setTimezone($zone)->format('M j, Y · g:i A T') }}</small>
                    <p class="mt-1 whitespace-pre-line">{{ $question->question }}</p>
                </div>
                @if ($question->answered_at)
                    <div class="border-l-2 border-[var(--blue)] pl-3">
                        <strong>{{ $owner ? 'You' : $terms['company'] }}</strong>
                        <small class="ml-1">{{ $question->answered_at->setTimezone($zone)->format('M j, Y · g:i A T') }}</small>
                        <p class="mt-1 whitespace-pre-line">{{ $question->answer }}</p>
                    </div>
                @elseif ($owner && $viewer->can('applications.own.update'))
                    <form method="post" class="em-fields" action="{{ route('hires.questions.answer', [$hire, $question]) }}"
                          data-confirm="Send your answer to {{ $terms['candidate'] }}?">
                        @csrf
                        <input type="hidden" name="answer_for" value="{{ $question->id }}">
                        <label>Your answer
                            <textarea required maxlength="1500" rows="2" name="answer">{{ old('answer_for') == $question->id && is_string(old('answer')) ? old('answer') : '' }}</textarea>
                        </label>
                        <button class="em-btn primary justify-self-start"><flux:icon.paper-airplane class="size-4"/> Send answer</button>
                    </form>
                @else
                    <small>Awaiting employer reply</small>
                @endif
            </article>
        @endforeach
        {{ $questions->links() }}
    </div>
</section>
