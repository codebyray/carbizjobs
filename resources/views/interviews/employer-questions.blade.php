<div class="interview-draft" x-data="interviewDraft">
    <h2><flux:icon.question-mark-circle class="size-5"/> Questions to ask the employer</h2>
    <p class="text-sm">Save questions for your conversation. You can record the answers in History after this round.</p>
    @if ($editable)
        <details class="practice-hint">
            <summary>Browse suggested questions</summary>
            <div class="interview-suggestions">
                @foreach ([
                    'Expectations' => 'What would you like me to accomplish in my first 90 days?',
                    'Compensation' => 'How do base pay, flat rate, bonuses and guaranteed hours work for this role?',
                    'Schedule' => 'How do you rotate weekends and handle overtime during busy periods?',
                    'Equipment' => 'Which tools and diagnostic equipment do you provide, and what should I bring?',
                    'Training' => 'Do you offer paid training, mentoring or reimbursement for ASE or manufacturer certifications?',
                    'Teamwork' => 'How do service, parts and technicians coordinate when a repair takes longer than expected?',
                    'Next steps' => 'When should I expect to hear about the next step, and how should I follow up?',
                ] as $topic => $question)
                    <button type="button" @click="insert(@js($question))">
                        <span><strong>{{ $topic }}</strong>{{ $question }}</span>
                        <flux:icon.plus class="size-4 shrink-0"/>
                    </button>
                @endforeach
            </div>
        </details>
    @endif
    <label>My questions
        <textarea name="questions" x-ref="draft" rows="4" maxlength="3000" @readonly(!$editable)
            placeholder="Add a suggestion or write your own questions.">{{ $draft?->questions }}</textarea>
    </label>
    <small role="status" x-show="message" x-text="message"></small>
</div>
