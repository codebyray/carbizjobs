@php
    $card = $entry->pipelineEntry;
    $owner = auth()->id() === $entry->owner_id;
    $team = $recruiters->get($entry->listing->employer_id, collect())->where('user_id', '!=', $entry->user_id);
@endphp
<div class="applicant-actions">
    <div class="em-row">
        <strong>Recruiting pipeline</strong>
        @if ($card)
            <a class="em-btn compact" href="{{ route('employer.pipeline.index', ['listing' => $entry->job_listing_id, 'entry' => $card->id]) }}">
                <flux:icon.view-columns class="size-4"/> Open card
            </a>
        @endif
    </div>
    @if ($owner && auth()->user()->can('applications.own.update'))
        <p>{{ $entry->share_with_recruiter
            ? 'The candidate allows the assigned recruiter to read this application and download the resume.'
            : 'Only you can read this application. The recruiter can manage the pipeline card without access to these details.' }}</p>
        @if (! $card || $team->isNotEmpty() || $card->assigned_to)
            <form class="em-fields" method="POST" action="{{ route('employer.applicants.pipeline', $entry) }}"
                  data-confirm="{{ $card ? 'Update the recruiter for' : 'Add' }} {{ $applicant['name'] }} {{ $card ? 'on' : 'to the pipeline for' }} {{ $entry->job_title }}? {{ $entry->share_with_recruiter ? 'The assigned recruiter can read this application and any attached resume.' : 'The application stays private to you.' }}">
                @csrf
                <input type="hidden" name="revision" value="{{ $card?->revision ?? 0 }}">
                @unless ($card)
                    <label>Starting stage
                        <select name="stage" required>
                            @foreach (\App\Enums\HiringStage::cases() as $stage)
                                <option value="{{ $stage->value }}">{{ $stage->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                @endunless
                <label>Assigned recruiter
                    <select name="assigned_to">
                        <option value="">Unassigned</option>
                        @foreach ($team as $member)
                            <option value="{{ $member->user_id }}" @selected($member->user_id === $card?->assigned_to)>{{ $member->user->name }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="em-btn primary"><flux:icon.user-plus class="size-4"/> {{ $card ? 'Update assignment' : 'Add to pipeline' }}</button>
            </form>
        @endif
        @unless ($card)
            <small>If a card exists for this job, it keeps its stage and history and uses the assignment you choose here.</small>
        @endunless
        @if ($team->isEmpty())
            <a class="em-link" href="{{ route('employer.teams.index', ['company' => $entry->listing->employer_id]) }}">Manage hiring team →</a>
        @endif
    @endif
</div>
