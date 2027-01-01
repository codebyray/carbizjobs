@php
    $profile = $card->profile;
    $mayEdit = ! $card->confirmed_hire_exists && $editable->contains($card->employer_id);
@endphp
<article class="pipeline-card" data-entry="{{ $card->id }}" @if ($board && count($stages) > 1 && $mayEdit) draggable="true" @endif>
    <button class="pipeline-person" type="button" data-details="{{ route('employer.pipeline.show', $card) }}" aria-haspopup="dialog">
        @if ($profile?->photo)
            <img src="{{ route('candidates.photo', $profile->handle) }}" alt="" loading="lazy" draggable="false">
        @else
            <span class="shortlist-initials">@if ($profile){{ $profile->initials() }}@else<flux:icon.inbox class="size-5"/>@endif</span>
        @endif
        <span class="min-w-0"><strong>{{ $card->candidateName() }}</strong>
            <small class="block truncate">{{ $profile ? ($profile->location() ?: $profile->headline) : 'Quick Apply · #'.$card->application_submission_id }}</small>
        </span>
    </button>
    <div class="pipeline-job">
        <strong>{{ $card->listing->title }}</strong>
        <x-employer.portfolio-link :count="$profile?->portfolio_projects_count ?: $card->submission?->portfolio_projects_count" :url="route('employer.pipeline.record', $card)"/>
        <small>{{ $card->company->name }} · #{{ $card->job_listing_id }}</small>
        @if ($card->auto_advance && $card->user_id === auth()->id() && !in_array($card->stage, \App\Models\PipelineEntry::CLOSED, true))
            <small class="block">Automatic stage updates on</small>
        @endif
        @if ($card->assignee)
            <small class="block truncate">Assigned to {{ $card->assigned_to === auth()->id() ? 'you' : $card->assignee->name }}</small>
        @endif
        @if ($card->listing->effectiveStatus() !== \App\Enums\ListingStatus::Published)
            <small> · {{ $card->listing->effectiveStatus()->label() }}</small>
        @endif
    </div>
    @if ($mayEdit)
        <form data-move method="POST" action="{{ route('employer.pipeline.update', $card) }}">
            @csrf @method('PATCH')
            <input type="hidden" name="revision" value="{{ $card->revision }}">
            <input type="hidden" name="stage" value="{{ $card->stage->value }}">
            <select data-stage-select aria-label="Stage for {{ $card->candidateName() }}, {{ $card->listing->title }}">
                @foreach (\App\Enums\HiringStage::cases() as $next)
                    <option value="{{ $next->value }}" @selected($card->stage === $next)>{{ $next->label() }}</option>
                @endforeach
            </select>
            <button type="submit" hidden>Move candidate</button>
        </form>
    @else
        <span class="em-badge draft">{{ $card->stage->label() }}</span>
    @endif
    <div class="pipeline-meta">
        @if ($card->submission || (!$card->application_submission_id && $profile))
            @include('employer.finalists.add', [
                'position' => $card->job_listing_id, 'personId' => $card->submission?->user_id ?? $profile?->user_id,
                'personName' => $card->candidateName(), 'target' => ['pipeline', $card],
                'canNominate' => $mayEdit && $card->user_id === auth()->id() && !in_array($card->stage, \App\Models\PipelineEntry::CLOSED, true)
                    && !$card->submission?->hired_at && !$card->submission?->rejected_at,
            ])
            @include('employer.comparison.toggle', [
                'key' => $card->submission ? 'application-'.$card->submission->id : 'pipeline-'.$card->id,
                'name' => $card->candidateName(),
            ])
        @endif
        <a class="em-btn compact" href="{{ route('employer.pipeline.record', $card) }}">
            <flux:icon.identification class="size-4"/> Candidate record
        </a>
        <a class="em-btn compact" href="{{ route('employer.pipeline.record', ['id' => $card->id, 'tab' => 'team']) }}">
            <flux:icon.user-group class="size-4"/> Team
        </a>
        @if ($card->follow_up_on)
            <button type="button" class="em-badge {{ $card->follow_up_on->toDateString() < now(\App\Models\PipelineEntry::TIMEZONE)->toDateString() ? 'rejected' : 'pending' }}" data-details="{{ route('employer.pipeline.show', $card) }}" aria-haspopup="dialog">
                <flux:icon.calendar-days class="size-4"/> {{ $card->followUpLabel() }}
            </button>
        @elseif ($mayEdit && !in_array($card->stage, \App\Models\PipelineEntry::CLOSED, true))
            <button type="button" class="em-btn compact" data-details="{{ route('employer.pipeline.show', $card) }}" aria-haspopup="dialog">
                <flux:icon.calendar-days class="size-4"/> Follow up
            </button>
        @endif
        <button type="button" data-details="{{ route('employer.pipeline.show', $card) }}" aria-haspopup="dialog" class="em-btn compact">
            <flux:icon.clock class="size-4"/> Activity @if ($card->notes_count) · {{ $card->notes_count }} {{ Str::plural('note', $card->notes_count) }} @endif
        </button>
        @include('employer.pipeline.interview', ['activeId' => $card->interview_id, 'editableCard' => $mayEdit, 'connected' => $card->connection_id])
        @if ($card->application_submission_id && $card->user_id === auth()->id())
            <a class="em-link inline-flex items-center gap-1" href="{{ route('employer.applicants.index', ['application' => $card->application_submission_id]) }}"><flux:icon.inbox class="size-4"/> Application</a>
        @endif
        <small title="{{ $card->updated_at->format('M j, Y H:i T') }}">{{ $card->updated_at->isCurrentMinute() ? 'Just now' : $card->updated_at->diffForHumans(short: true) }}</small>
    </div>
</article>
