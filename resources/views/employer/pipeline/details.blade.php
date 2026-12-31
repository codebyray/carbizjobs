<header>
    <span class="user-avatar">@if ($card->profile){{ $card->profile->initials() }}@else<flux:icon.inbox class="size-5"/>@endif</span>
    <h2 id="pipeline-title">{{ $card->candidateName() }}</h2>
    <button type="button" aria-label="Close" data-close><flux:icon.x-mark class="size-5"/></button>
</header>
<div class="dialog-content">
    <div>
        <span class="em-badge draft">{{ $card->stage->label() }}</span>
        <h3 class="mt-3 font-bold">{{ $card->listing->title }}</h3>
        <p>{{ $card->company->name }} · #{{ $card->job_listing_id }}</p>
    </div>
    <div class="pipeline-links">
        <a class="em-link" href="{{ route('employer.pipeline.record', $card) }}"><flux:icon.identification class="size-4"/> Candidate record</a>
        <a class="em-link" href="{{ route('employer.pipeline.record', ['id' => $card->id, 'tab' => 'team']) }}"><flux:icon.user-group class="size-4"/> Team collaboration</a>
        @if ($card->profile)
            <a class="em-link" href="{{ $card->profile->url() }}"><flux:icon.user class="size-4"/> Profile</a>
        @endif
        @if ($card->submission)
            <a class="em-link" href="{{ route('employer.applicants.index', ['application' => $card->application_submission_id]) }}"><flux:icon.inbox class="size-4"/> View application</a>
        @endif
        @if ($isOwner)
            <a class="em-link" href="{{ route('employer.listings.show', $card->listing) }}"><flux:icon.briefcase class="size-4"/> Position</a>
        @endif
        @if ($conversation)
            <a class="em-link" href="{{ route('messages.show', $conversation) }}"><flux:icon.chat-bubble-left-right class="size-4"/> Messages</a>
        @endif
    </div>
    @if (! $card->profile && ! $card->submission)
        <p class="dialog-help">The application and resume are private to the listing owner. You can update the stage and follow-up date here.</p>
    @endif
    @if ($isOwner && $canEdit && ($card->submission || $conversation) && ! in_array($card->stage, \App\Models\PipelineEntry::CLOSED, true) && ! $card->submission?->rejected_at)
        <a class="em-btn" href="{{ route('offers.create', ['pipeline', $card]) }}"><flux:icon.document-text class="size-4"/> Manage job offer</a>
    @endif
    @include('employer.pipeline.interview', ['activeId' => $interview?->id, 'editableCard' => $canEdit && !$card->confirmed_hire_exists, 'connected' => $conversation])
    @if ($canEdit)
        @if (! $card->application_submission_id && ($recruiters->isNotEmpty() || $card->assigned_to))
            <form data-follow="{{ route('employer.pipeline.show', $card) }}" method="post" action="{{ route('employer.pipeline.assign', $card) }}">
                @csrf @method('PATCH')
                <input type="hidden" name="revision" value="{{ $card->revision }}">
                <label>Assigned recruiter
                    <select name="assigned_to">
                        <option value="">Unassigned</option>
                        @foreach ($recruiters as $member)
                            <option value="{{ $member->user_id }}" @selected($member->user_id === $card->assigned_to)>{{ $member->user->name }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="em-btn mt-2"><flux:icon.user-plus class="size-4"/> Update assignment</button>
            </form>
        @endif
        @unless (in_array($card->stage, \App\Models\PipelineEntry::CLOSED, true))
            @include('employer.pipeline.follow-up')
        @endunless
        <form data-note method="POST" action="{{ route('employer.pipeline.update', $card) }}">
            @csrf @method('PATCH')
            <input type="hidden" name="revision" value="{{ $card->revision }}">
            <label>Note visibility
                <select name="team_note">
                    <option value="0">Private · Only you</option>
                    <option value="1">Team · Everyone hiring for this company</option>
                </select>
            </label>
            <label class="mt-2">Recruiting note
                <textarea name="note" rows="3" maxlength="3000" required placeholder="Record a job-related observation or next step"></textarea>
            </label>
            <button class="em-btn primary mt-2" type="submit"><flux:icon.plus class="size-4"/> Add note</button>
        </form>
    @endif
    <div role="alert" hidden></div>
    <section class="pipeline-history">
        <div class="em-row justify-between">
            <h3 class="font-bold">Activity history</h3>
            <a class="em-link" href="{{ route('employer.pipeline.record', ['id' => $card->id, 'tab' => 'activity']) }}">Full activity timeline →</a>
        </div>
        @foreach ($history as $event)
            <article>
                <flux:icon :icon="$event->follow_up_action ? 'calendar-days' : ($event->note !== null ? ($event->team_note ? 'user-group' : 'lock-closed') : 'arrows-right-left')" class="size-4 shrink-0"/>
                <div>
                    @if ($event->task_action)
                        <strong>{{ $event->taskLabel() }}</strong>
                        <p>{{ $event->task?->title }}</p>
                    @elseif ($event->assignment)
                        <strong>{{ $event->assignee ? 'Assigned to '.$event->assignee->name : 'Assignment cleared' }}</strong>
                    @elseif ($event->follow_up_action)
                        <strong>Follow-up {{ $event->follow_up_action }} · {{ $event->follow_up_on->format('M j, Y') }}</strong>
                    @elseif ($event->note !== null)
                        <strong>{{ $event->noteLabel() }}</strong>
                        @if ($event->mentions->isNotEmpty())<p>{{ $event->mentionNames() }}</p>@endif
                        <p class="whitespace-pre-wrap">{{ $event->note }}</p>
                    @elseif ($event->previous_stage)
                        <strong>{{ $event->previous_stage->label() }} → {{ $event->stage->label() }}</strong>
                    @else
                        <strong>Added to {{ $event->stage->label() }}</strong>
                    @endif
                    <small>{{ $event->automatic ? 'Automatic stage update' : ($event->actor?->name ?? 'Former user') }} · {{ $event->created_at->format('M j, Y · H:i T') }}</small>
                </div>
            </article>
        @endforeach
        <div class="em-row">
            @if ($history->previousPageUrl())<button class="em-link" data-details="{{ $history->previousPageUrl() }}">← Newer</button>@endif
            @if ($history->nextPageUrl())<button class="em-link" data-details="{{ $history->nextPageUrl() }}">Older →</button>@endif
        </div>
    </section>
</div>
<footer>
    @if ($isOwner && $canEdit && ! $card->confirmed_hire_exists)
        <form data-remove data-confirm="Remove {{ $card->candidateName() }} from {{ $card->listing->title }} and permanently delete this position’s notes and history? Other positions and shortlists will stay unchanged." method="POST" action="{{ route('employer.pipeline.remove', $card) }}">
            @csrf @method('DELETE')
            <input type="hidden" name="revision" value="{{ $card->revision }}">
            <button type="submit" class="em-btn danger"><flux:icon.trash class="size-4"/> Remove from position</button>
        </form>
    @endif
    <button type="button" class="em-btn" data-close>Done</button>
</footer>
