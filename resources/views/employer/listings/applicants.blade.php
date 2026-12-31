@php($inbox = $inbox ?? false)
<section class="em-card submission-panel" id="applicants" aria-labelledby="applicants-title">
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
    @forelse ($submissions as $entry)
        @php($applicant = $entry->applicant)
        <details @if ($inbox && isset($filters['application'])) open @endif>
            <summary>
                <div class="em-main">
                    <strong>{{ $applicant['name'] }}</strong>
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
                <span class="sr-only">Application #{{ $entry->id }}</span>
                @if ($entry->reviewed_at)
                    @include('candidate.submission-status', ['submission' => $entry])
                @else
                    <span class="em-badge draft">New</span>
                @endif
                <flux:icon.chevron-down class="size-4"/>
            </summary>
            <div class="submission-body">
                @include('candidate.application-content', ['fileRoute' => 'employer.applicants.resume', 'entry' => $entry])
                <div class="em-row">
                    <a class="em-link" href="mailto:{{ $applicant['email'] }}">{{ $applicant['email'] }}</a>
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
