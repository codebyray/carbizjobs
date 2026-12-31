@php
    $today = now(\App\Models\PipelineEntry::TIMEZONE)->toDateString();
    $share = route('employer.pipeline.collaboration', $card);
    $base = route('employer.pipeline.record', $card);
@endphp
<div class="em-row team-intro">
    <flux:icon.user-group class="size-5 shrink-0"/>
    <div class="min-w-0 flex-1">
        <strong>Hiring team only</strong>
        <p>Everyone with access to this card can read team activity. Keep application details, private messages and personal information out of shared notes.</p>
        @if (!$editable)<small>You have read-only access.</small>
        @elseif ($closed)<small>This card is closed. You can finish outstanding tasks and share notes.</small>@endif
    </div>
    @if ($owner)
        <a class="em-btn compact" href="{{ route('employer.teams.index', ['company' => $company->id]) }}">Manage team</a>
    @endif
</div>
<div class="record-columns team-panel">
    <div>
        <section class="em-card" id="team-tasks">
            <h2><flux:icon.clipboard-document-check/> Team tasks <span class="em-badge draft">{{ $tasks->count() }} open</span></h2>
            @if ($editable && !$closed)
                <details class="record-content" @if(old('kind') === 'task') open @endif>
                    <summary class="em-btn primary compact"><flux:icon.plus class="size-4"/> Add task</summary>
                    <form class="em-fields" method="POST" action="{{ $share }}" data-confirm="Share this task with the hiring team and assign it to the selected person?">
                        @csrf
                        <input type="hidden" name="kind" value="task">
                        <input type="hidden" name="revision" value="{{ $card->revision }}">
                        <label>Task
                            <input name="title" required maxlength="180" value="{{ old('title') }}" placeholder="Review the technical assessment">
                        </label>
                        <div class="em-pair">
                            <label>Assign to
                                <select name="assignee" required>
                                    @foreach ($assignees as $person)
                                        <option value="{{ $person->id }}" @selected(old('assignee', auth()->id()) == $person->id)>{{ $person->name }}{{ $person->id === auth()->id() ? ' (you)' : '' }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label>Due date (Eastern)
                                <input type="date" name="due_on" required min="{{ $today }}" value="{{ old('due_on') }}">
                            </label>
                        </div>
                        <button class="em-btn primary compact">Assign task</button>
                    </form>
                </details>
            @endif
            @forelse ($tasks as $task)
                @include('employer.records.task')
            @empty
                <p class="record-content">No open tasks for this position.</p>
            @endforelse
            <a class="record-link text-sm" href="{{ $base }}?tab=activity&amp;type=tasks">Task history →</a>
        </section>

        <section class="em-card" id="team-notes">
            <h2><flux:icon.chat-bubble-left-right/> Team notes</h2>
            @if ($focus)
                <a class="record-link text-sm" href="{{ $base }}?tab=team#team-notes">Show all team notes →</a>
            @elseif ($editable)
                <form method="POST" action="{{ $share }}" class="em-fields record-content" data-confirm="Share this note with everyone who can access the card and notify any teammates you mentioned?">
                    @csrf
                    <input type="hidden" name="kind" value="note">
                    <input type="hidden" name="revision" value="{{ $card->revision }}">
                    <label>Shared note
                        <textarea name="body" rows="3" required maxlength="3000" placeholder="What should the team know?">{{ old('kind') === 'note' ? old('body') : '' }}</textarea>
                    </label>
                    @if ($people->isNotEmpty())
                        <fieldset>
                            <legend class="font-semibold">Mention teammates</legend>
                            <div class="em-row mt-2">
                                @foreach ($people as $person)
                                    <label class="em-check"><input type="checkbox" name="mentions[]" value="{{ $person->id }}" @checked(in_array($person->id, (array) old('mentions', [])))> {{ '@'.$person->name }}</label>
                                @endforeach
                            </div>
                        </fieldset>
                    @else
                        <p>No other teammates have access to this card.</p>
                    @endif
                    <button class="em-btn primary compact"><flux:icon.paper-airplane class="size-4"/> Share note</button>
                </form>
            @endif
            @forelse ($notes as $note)
                <article class="record-content">
                    <div><strong>{{ $note->actor?->name ?? 'Former teammate' }}</strong> <small>· {{ $note->created_at->format('M j, Y · g:i A T') }}</small></div>
                    @if ($note->mentions->isNotEmpty())<span class="team-mentions">{{ $note->mentionNames() }}</span>@endif
                    <p class="whitespace-pre-wrap">{{ $note->note }}</p>
                </article>
            @empty
                <p class="record-content">{{ $focus ? 'This team note is unavailable.' : 'No team notes yet.' }}</p>
            @endforelse
            @if ($notes->hasPages())
                <nav class="em-row px-5 pb-4" aria-label="Team notes">
                    @if ($notes->previousPageUrl())<a class="em-btn compact" href="{{ $notes->previousPageUrl() }}">← Newer</a>@endif
                    @if ($notes->nextPageUrl())<a class="em-btn compact" href="{{ $notes->nextPageUrl() }}">Older →</a>@endif
                </nav>
            @endif
        </section>
    </div>
    <aside>
        <section class="em-card" id="team-evaluations">
            <h2><flux:icon.clipboard-document-list/> Evaluations</h2>
            <div class="record-content">
                <p>Each teammate’s latest recommendation appears here. Sharing feedback leaves the stage unchanged and sends nothing to the candidate.</p>
                @if ($editable && !$closed)
                    <details @if(old('kind') === 'evaluation') open @endif>
                        <summary class="em-btn primary compact">{{ $evaluations->contains('actor_id', auth()->id()) ? 'Update evaluation' : 'Add evaluation' }}</summary>
                        <form class="em-fields" method="POST" action="{{ $share }}" data-confirm="Share your recommendation with the hiring team? Earlier evaluations stay in the activity timeline.">
                            @csrf
                            <input type="hidden" name="kind" value="evaluation">
                            <input type="hidden" name="revision" value="{{ $card->revision }}">
                            <label>Recommendation
                                <select name="recommendation" required>
                                    <option value="">Choose a recommendation</option>
                                    @foreach (\App\Models\PipelineActivity::RECOMMENDATIONS as $key => $label)
                                        <option value="{{ $key }}" @selected(old('recommendation') === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label>Job-related evidence
                                <textarea name="body" rows="4" required maxlength="3000" placeholder="Which skills or examples support your recommendation?">{{ old('kind') === 'evaluation' ? old('body') : '' }}</textarea>
                            </label>
                            <button class="em-btn primary compact">Share evaluation</button>
                        </form>
                    </details>
                @endif
            </div>
            @forelse ($evaluations as $evaluation)
                <article class="record-content">
                    <div><strong>{{ $evaluation->actor?->name ?? 'Former teammate' }}</strong> <small>· {{ $evaluation->created_at->format('M j, Y') }}</small></div>
                    <div><span class="em-badge draft">{{ \App\Models\PipelineActivity::RECOMMENDATIONS[$evaluation->recommendation] }}</span></div>
                    <p class="whitespace-pre-wrap">{{ $evaluation->note }}</p>
                </article>
            @empty
                <p class="record-content">No evaluations yet.</p>
            @endforelse
            <a class="record-link text-sm" href="{{ $base }}?tab=activity&amp;type=evaluations">Evaluation history →</a>
        </section>
    </aside>
</div>
