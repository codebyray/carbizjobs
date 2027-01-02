@php
    $start = $meeting->starts_at->setTimezone($meeting->timezone);
    $completed = array_values(array_intersect($draft?->completed ?? [], array_keys($checklist)));
    $editable = !$conflict && auth()->user()->can('applications.own.update');
@endphp
<x-employer.layout title="Interview preparation">
    <a class="em-link" href="{{ route('interviews.index') }}">← Interviews</a>
    <div class="em-heading">
        <div>
            <div class="em-kicker">Interview preparation · Round {{ $meeting->round_number }}@if ($meeting->round_type !== 'general') · {{ \App\Models\Interview::TYPES[$meeting->round_type] }}@endif</div>
            <h1>{{ $meeting->position() }}</h1>
            <p>{{ $meeting->companyName() }}</p>
        </div>
        <div class="em-row">
            @if ($meeting->application_submission_id)
                <a class="em-btn" href="{{ route('candidate.submissions.show', $meeting->application_submission_id) }}">View application</a>
            @endif
            <a class="em-btn" href="{{ route('interviews.show', $meeting) }}"><flux:icon.calendar-days class="size-4"/> Interview details</a>
            <a class="em-btn primary" href="{{ route('interviews.practice.index', ['interview' => $meeting->id]) }}"><flux:icon.chat-bubble-left-right class="size-4"/> Practice questions</a>
        </div>
    </div>

    <section class="em-card em-row prep-appointment" aria-label="Scheduled interview">
        <time class="iv-date shrink-0" datetime="{{ $start->toAtomString() }}">{{ $start->format('M') }}<strong>{{ $start->format('j') }}</strong></time>
        <div class="em-main">
            <strong>{{ $start->format('D, M j, Y · g:i A T') }}</strong>
            <p>{{ \App\Models\Interview::FORMATS[$meeting->format] }} · {{ $meeting->duration }} min · {{ $meeting->timezone }}</p>
            @if ($meeting->format !== 'video')
                <p class="whitespace-pre-line">{{ $meeting->location }}</p>
            @endif
        </div>
        <span class="em-badge {{ $meeting->status === 'confirmed' ? 'active' : 'pending' }}">{{ $meeting->label() }}</span>
    </section>

    <div class="prep-workspace">
        <form id="prep-checklist" method="post" action="{{ route('interviews.preparation.save', $meeting) }}" autocomplete="off"
              x-data="{ checked: @js($completed), dirty: false }" @input="dirty = true" @submit="dirty = false"
              @beforeunload.window="if (dirty) { $event.preventDefault(); $event.returnValue = true }">
            <a class="prep-jump em-link" href="#prep-context">Review job and employer details ↓</a>
            @csrf
            @method('PUT')
            <input type="hidden" name="revision" value="{{ $draft?->revision ?? 0 }}">
            @if ($conflict)
                <div class="em-card em-fields" role="alert">
                    <strong>Another tab saved changes first.</strong>
                    <p>Your edits below are unsaved. Copy anything you want to keep before reloading.</p>
                    <a class="em-link" href="{{ route('interviews.prepare', $meeting) }}">Load saved preparation →</a>
                </div>
            @endif
            <section class="em-card em-fields">
                <div class="prep-heading">
                    <h2><flux:icon.clipboard-document-check class="size-5"/> Preparation checklist</h2>
                    <span class="em-badge" aria-live="polite" x-text="checked.length + ' of {{ count($checklist) }} done'">{{ count($completed) }} of {{ count($checklist) }} done</span>
                </div>
                <progress aria-label="Checklist progress" max="{{ count($checklist) }}" value="{{ count($completed) }}" :value="checked.length"></progress>
                <div class="prep-tasks">
                    @foreach ($checklist as $key => $label)
                        <label class="em-check">
                            <input type="checkbox" name="completed[]" value="{{ $key }}" x-model="checked"
                                @checked(in_array($key, $completed, true)) @disabled(!$editable)>
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
                <div>
                    <h2><flux:icon.lock-closed class="size-5"/> Private preparation</h2>
                    <p class="mt-2 text-sm">Only you can see this checklist and your notes. Save before leaving. This workspace is available until the interview ends or is cancelled.</p>
                </div>
                @if ($editable)
                    @include('interviews.answers.picker', ['target' => 'talking_points'])
                @endif
                <label>Talking points
                    <textarea name="talking_points" rows="4" maxlength="3000" @readonly(!$editable)
                        placeholder="Which accomplishments or examples do you want to share?">{{ $draft?->talking_points }}</textarea>
                </label>
                @include('interviews.employer-questions')
                <label>Private notes
                    <textarea name="notes" rows="5" maxlength="5000" @readonly(!$editable)
                        placeholder="Jot down reminders or details to clarify.">{{ $draft?->notes }}</textarea>
                </label>
                @if ($editable)
                    <div class="prep-heading">
                        <button class="em-btn primary" type="submit">Save preparation</button>
                        <span aria-live="polite" class="text-sm">
                            <span x-show="dirty" x-cloak>Unsaved changes</span>
                            @if ($draft)
                                <span x-show="!dirty">Saved {{ $draft->updated_at->setTimezone($meeting->timezone)->format('M j · g:i A T') }}</span>
                            @endif
                        </span>
                    </div>
                @endif
            </section>
        </form>
        <div class="prep-context" id="prep-context">
            <a class="prep-jump em-link" href="#prep-checklist">Back to checklist and notes ↑</a>
            <section class="em-card em-fields">
                <h2><flux:icon.briefcase class="size-5"/> Job description</h2>
                @if (!$job)
                    <p>The original listing is no longer available here. You can still prepare for this round.</p>
                @else
                    @if ($job->summary)<p>{{ $job->summary }}</p>@endif
                    @if ($job->description)<p class="whitespace-pre-line">{{ $job->description }}</p>@endif
                    @if (!$job->summary && !$job->description)<p>No description was provided.</p>@endif
                @endif
                @if ($facts)
                    <h3>Qualifications and role details</h3>
                    @include('interviews.preparation-facts', ['items' => $facts])
                @endif
                @if ($responses)
                    <details>
                        <summary>Your application qualifications</summary>
                        <ul class="mt-3 grid gap-3">
                            @foreach ($responses as $row)
                                <li>
                                    <strong>{{ \App\Support\JobQualifications::label($row) }}</strong>
                                    <p>{{ $row['required'] ? 'Required' : 'Preferred' }} · {{ \App\Support\JobQualifications::ANSWERS[$row['answer'] ?? ''] ?? 'No answer' }}</p>
                                    @if (filled($row['note'] ?? null))<p>{{ $row['note'] }}</p>@endif
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </section>
            @if ($company)
                <section class="em-card em-fields">
                    <h2><flux:icon.building-office-2 class="size-5"/> About {{ $company->name }}</h2>
                    @if ($company->description)<p>{{ $company->description }}</p>@endif
                    @if ($company->culture)<p>{{ $company->culture }}</p>@endif
                    @foreach ($workplaces as $site)
                        <div>
                            <h3>{{ $site['title'] }} · {{ $site['place'] }}</h3>
                            @include('interviews.preparation-facts', ['items' => $site['facts']])
                        </div>
                    @endforeach
                    <a class="em-link" href="{{ $company->publicUrl() }}" target="_blank" rel="noopener noreferrer">View career page ↗</a>
                </section>
                @if ($faqs->isNotEmpty())
                    <section class="em-card em-fields">
                        <h2><flux:icon.question-mark-circle class="size-5"/> Employer FAQs</h2>
                        @foreach ($faqs as $faq)
                            <details>
                                <summary>{{ $faq->question }}</summary>
                                <small>{{ $sites[$faq->site] }}</small>
                                <p class="mt-2 whitespace-pre-line">{{ $faq->answer }}</p>
                            </details>
                        @endforeach
                    </section>
                @endif
            @endif
        </div>
    </div>
</x-employer.layout>
