@php
    $editable = !$conflict && auth()->user()->can('applications.own.update');
    $start = $meeting->starts_at->setTimezone($meeting->timezone);
@endphp
<x-employer.layout title="Interview follow-up">
    <a class="em-link" href="{{ route('interviews.index', ['view' => 'past']) }}">← Interview history</a>
    <div class="em-heading">
        <div>
            <div class="em-kicker">{{ $meeting->roundLabel() }} · {{ $start->format('M j, Y') }}</div>
            <h1>Interview follow-up</h1>
            <p>{{ $meeting->position() }} · {{ $meeting->companyName() }}</p>
        </div>
        <div class="em-row">
            <a class="em-btn compact" href="{{ route('interviews.show', $meeting) }}">Interview details</a>
            <a class="em-btn compact" href="{{ route('interviews.practice.index') }}">Interview practice</a>
        </div>
    </div>
    @if ($conflict)
        <div class="em-card em-fields" role="alert">
            <strong>Another tab saved changes first.</strong>
            <p>Copy your unsaved text below before reloading.</p>
            <a class="em-link" href="{{ route('interviews.follow-up', $meeting) }}">Load saved follow-up →</a>
        </div>
    @elseif ($problems)
        <ul class="message error" role="alert">@foreach ($problems as $problem)<li>{{ $problem }}</li>@endforeach</ul>
    @endif
    <form class="prep-workspace interview-recap" method="post" action="{{ route('interviews.follow-up.save', $meeting) }}"
          autocomplete="off" x-data="{ dirty: @js((bool) $problems) }" @input="dirty = true" @submit="dirty = false"
          @beforeunload.window="if (dirty) { $event.preventDefault(); $event.returnValue = true }">
        @csrf @method('PUT')
        <input name="revision" type="hidden" value="{{ $draft->revision ?? 0 }}">
        <div>
            <a href="#thank-you" class="prep-jump em-link">Thank-you note and reminder ↓</a>
            <section class="em-card em-fields">
                <h2><flux:icon.lock-closed class="size-5"/> Private reflection</h2>
                <p class="text-sm">Only you can see these notes. They stay separate from hiring feedback and employer reviews.</p>
                @if (filled($draft->questions))
                    <div class="practice-hint">
                        <strong>Your questions for the employer</strong>
                        <p class="mt-2 whitespace-pre-line">{{ $draft->questions }}</p>
                    </div>
                @endif
                @foreach ($prompts as $key => [$label, $hint])
                    <label>{{ $label }}
                        <textarea name="{{ $key }}" maxlength="2000" rows="4" @readonly(!$editable)
                                  placeholder="{{ $hint }}">{{ $fields[$key] ?? '' }}</textarea>
                    </label>
                @endforeach
            </section>
        </div>
        <div id="thank-you">
            <section class="em-card em-fields interview-draft" x-data="interviewDraft(@js($templates))">
                <h2><flux:icon.envelope class="size-5"/> Thank-you note</h2>
                <p class="text-sm">Personalize your draft and copy it to a conversation or email. Nothing is sent from this page.</p>
                @if ($editable)
                    <label>Choose a template
                        <select x-model="selected" @input.stop aria-label="Thank-you template">
                            <option value="">Write my own</option>
                            @foreach ($templates as $label => $text)
                                <option value="{{ $label }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="practice-hint" x-cloak x-show="selected">
                        <p class="whitespace-pre-line" x-text="templates[selected]"></p>
                        <button class="em-btn compact mt-3" type="button" @click="insert(templates[selected])">Append template</button>
                    </div>
                @endif
                <label>My thank-you note
                    <textarea name="thank_you" rows="8" maxlength="3000" x-ref="draft" @readonly(!$editable)
                        placeholder="Mention a detail from the conversation and why it mattered to you.">{{ $fields['thank_you'] ?? '' }}</textarea>
                </label>
                <div class="em-row">
                    <button class="em-btn compact" type="button" @click="copy()"><flux:icon.clipboard-document class="size-4"/> Copy message</button>
                    <label class="em-check"><input type="checkbox" name="thank_you_sent" value="1" @checked($fields['thank_you_sent'] ?? false) @disabled(!$editable)> I sent my thank-you</label>
                </div>
                <small role="status" x-show="message" x-text="message"></small>
            </section>
            <section class="em-card em-fields" x-data="{ done: @js((bool) ($fields['follow_up_done'] ?? false)) }">
                <div class="prep-heading">
                    <h2><flux:icon.bell class="size-5"/> Follow-up reminder</h2>
                    @if ($draft->follow_up_done_at)
                        <span class="em-badge active">Completed</span>
                    @elseif ($draft->follow_up_at)
                        <span class="em-badge pending">{{ $draft->follow_up_at->isPast() ? 'Due' : 'Scheduled' }} · {{ $draft->follow_up_at->setTimezone($meeting->timezone)->format('M j, Y') }}</span>
                    @endif
                </div>
                <label>Remind me on (optional)
                    <input type="date" name="follow_up_on" value="{{ $fields['follow_up_on'] ?? '' }}" @change="done = false" @readonly(!$editable)>
                </label>
                <small>Reminders go out at 9 AM ({{ \App\Services\InterviewTimes::zones()[$meeting->timezone] ?? $meeting->timezone }}). If it’s already past 9 AM today, choosing today sends a reminder shortly after saving. Clear the date to cancel.</small>
                <label class="em-check"><input name="follow_up_done" type="checkbox" value="1" x-model="done"
                    @checked($fields['follow_up_done'] ?? false) @disabled(!$editable)> Follow-up complete</label>
                <a class="em-link" href="{{ route('notifications.preferences') }}">Notification preferences →</a>
            </section>
        </div>
        @if ($editable)
            <div class="prep-heading recap-save">
                <button type="submit" class="em-btn primary">Save follow-up</button>
                <small aria-live="polite" x-cloak x-show="dirty">Unsaved changes</small>
            </div>
        @endif
    </form>
</x-employer.layout>
