@php($inbox = $inbox ?? false)
@php($finalistLinks = \App\Models\Finalist::links(auth()->user(), $submissions->map(fn ($entry) => [$entry->job_listing_id, $entry->user_id])))
@php($bulk = $inbox && !isset($filters['application']) && count($selectable) > 0)
<section class="em-card submission-panel" id="applicants" aria-labelledby="applicants-title" x-data="{ selected: [] }">
    <header>
        <h2 id="applicants-title"><flux:icon.inbox class="size-5"/> Applications</h2>
        <div class="em-row">
            <span class="em-badge draft">{{ $submissions->total() }}</span>
            @unless ($inbox)
                <a class="em-btn compact primary" href="{{ route('employer.applicants.index', ['listing' => $listing->id]) }}">
                    <flux:icon.inbox class="size-4"/> Manage applicants
                </a>
            @endunless
        </div>
    </header>
    @if ($bulk)
        <form class="application-bulk em-row" method="GET" action="{{ route('employer.applicants.compose') }}" id="selected-applications">
            <label class="em-check">
                <input type="checkbox" :checked="selected.length === {{ count($selectable) }}"
                    @change="selected = $event.target.checked ? @js(array_map('strval', $selectable)) : []"/>
                Select eligible on this page
            </label>
            <button class="em-btn primary compact" :disabled="!selected.length" disabled>
                <flux:icon.envelope class="size-4"/> Write to selected <span x-text="selected.length">0</span>
            </button>
        </form>
    @endif
    @forelse ($submissions as $entry)
        @php($applicant = $entry->applicant)
        <details @if ($inbox && isset($filters['application'])) open @endif>
            <summary>
                @if ($bulk && in_array($entry->id, $selectable, true))
                    <input type="checkbox" form="selected-applications" name="applications[]" value="{{ $entry->id }}"
                        aria-label="Select {{ $applicant['name'] }} for {{ $entry->job_title }}" x-model="selected" @click.stop/>
                @endif
                <div class="em-main">
                    <strong>{{ $applicant['name'] }}</strong>
                    @if ($inbox && $entry->owner_id === auth()->id() && !$entry->rejected_at && !$entry->hired_at && !$entry->invited_at && ($last = $entry->communications->first()))
                        <small class="em-link">{{ $last->status() }}</small>
                    @endif
                    @if ($inbox)
                        <p>{{ $entry->job_title }} · {{ $entry->listing->employer->name }} · Job #{{ $entry->job_listing_id }}</p>
                    @endif
                    <x-credential-badges :certificates="$badges->get($entry->user_id)"/>
                    <small>Submitted {{ $entry->created_at->format('M j, Y') }}{{ isset($applicant['resume']) ? ' · Resume attached' : '' }}</small>
                </div>
                @if ($inbox)
                    <div class="applicant-stage">
                        <strong>{{ $entry->pipelineEntry?->stage->label() ?? 'Not in pipeline' }}</strong>
                        <small>{{ $entry->pipelineEntry?->assignee?->name ?? 'Unassigned' }}</small>
                    </div>
                @endif
                @if ($inbox)
                    @include('employer.comparison.toggle', ['key' => 'application-'.$entry->id, 'name' => $applicant['name']])
                @endif
                <x-employer.record-link source="applicants" :record="$entry"/>
                <span class="sr-only">Application #{{ $entry->id }}</span>
                @if ($entry->reviewed_at)
                    @include('candidate.submission-status', ['submission' => $entry])
                @else
                    <span class="em-badge draft">New</span>
                @endif
                @if ($inbox && $entry->owner_id === auth()->id() && !$entry->rejected_at && !$entry->hired_at)
                    @include('employer.interview-action', ['eligible' => in_array($entry->id, $selectable, true), 'waiting' => $entry->communications->first()?->awaitingAnswer()])
                @endif
                <flux:icon.chevron-down class="size-4"/>
            </summary>
            <div class="submission-body">
                @include('employer.finalists.add', [
                    'position' => $entry->job_listing_id, 'personId' => $entry->user_id, 'personName' => $applicant['name'],
                    'target' => ['application', $entry], 'canNominate' => $entry->owner_id === auth()->id() && !$entry->hired_at && !$entry->rejected_at,
                ])
                @include('candidate.application-content', ['fileRoute' => 'employer.applicants.resume', 'entry' => $entry,
                    'qualificationJob' => $inbox ? $entry->listing : $listing, 'reviewed' => $badges->get($entry->user_id)?->pluck('shared_label')])
                <div class="em-row">
                    <x-employer.portfolio-link :count="$entry->portfolio_projects_count" :url="route('employer.applicants.record', $entry)"/>
                    <a class="em-link" href="mailto:{{ $applicant['email'] }}">{{ $applicant['email'] }}</a>
                    <x-employer.pool-button :submission="$entry" :company-id="$inbox ? $entry->listing->employer_id : $listing->employer_id"/>
                    @can('applications.own.update')
                        @unless ($entry->reviewed_at)
                            <form method="POST" action="{{ route('employer.applicants.review', $entry) }}"
                                data-confirm="{{ $applicant['name'] }} will see that you reviewed this application.">
                                @csrf
                                @if ($inbox)<input type="hidden" name="inbox" value="1">@endif
                                @method('PATCH')
                                <button class="em-btn compact primary"><flux:icon.check class="size-4"/> Mark reviewed</button>
                            </form>
                        @endunless
                    @endcan
                </div>
                @if ($inbox)
                    @include('employer.applicant-update')
                    @include('employer.applicant-actions')
                @else
                    <a class="em-btn compact" href="{{ route('employer.applicants.index', ['application' => $entry->id]) }}">
                        <flux:icon.calendar-days class="size-4"/> Updates &amp; interviews
                    </a>
                @endif
            </div>
        </details>
    @empty
        <div class="em-empty">
            <flux:icon.inbox class="size-8"/>
            @if ($inbox && array_filter($filters))
                <h2>No matching applications</h2>
                <a class="em-link" href="{{ route('employer.applicants.index') }}">Clear filters →</a>
            @else
                <h2>No applications yet</h2>
                <p>Applications will appear here when candidates use Quick Apply.</p>
            @endif
        </div>
    @endforelse
    @if ($submissions->hasPages())
        <div class="submission-body">{{ $submissions->links() }}</div>
    @endif
</section>
@include('support.preview', ['previewId' => 'application-preview', 'previewTitle' => 'Submitted resume'])
