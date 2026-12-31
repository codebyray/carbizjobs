<x-employer.layout title="Applicants">
    <div class="em-heading">
        <div>
            <h1>Applicants</h1>
            <p>Review Quick Apply submissions and choose who follows up.</p>
        </div>
        <div class="em-row">
            @can('applications.own.update')
                <a class="em-btn" href="{{ route('employer.applicants.templates') }}"><flux:icon.document-text class="size-4"/> Response templates</a>
            @endcan
            <a class="em-btn" href="{{ route('employer.pipeline.index', Arr::only($filters, ['listing'])) }}">
                <flux:icon.view-columns class="size-4"/> Recruiting pipeline
            </a>
        </div>
    </div>
    @if (isset($filters['application']))
        <a class="em-link mb-4 inline-block" href="{{ route('employer.applicants.index') }}">← All applicants</a>
    @else
        <form method="GET" action="{{ route('employer.applicants.index') }}" role="search" class="em-card em-fields applicant-filters"
              x-data="{ expanded: @js((bool) array_filter(Arr::only($filters, ['status', 'pipeline', 'resume'])) || ($filters['sort'] ?? 'newest') !== 'newest') }">
            <label>Search
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Name, email, job or company" maxlength="100">
            </label>
            <label>Job listing
                <select name="listing">
                    <option value="">All jobs</option>
                    @foreach ($jobs as $job)
                        <option value="{{ $job->id }}" @selected(($filters['listing'] ?? '') == $job->id)>{{ $job->title }} · {{ $job->employer->name }} · #{{ $job->id }}</option>
                    @endforeach
                </select>
            </label>
            <button type="button" class="em-btn compact filter-options" @click="expanded = !expanded" aria-controls="application-options" :aria-expanded="expanded">
                <flux:icon.adjustments-horizontal class="size-4"/><span x-text="expanded ? 'Fewer filters' : 'More filters'">More filters</span>
            </button>
            <div id="application-options" :class="{ 'filters-expanded': expanded }">
                @foreach ([
                    'status' => ['Application status', ['' => 'All applications', 'new' => 'New', 'reviewed' => 'All reviewed', 'invited' => 'Awaiting reply', 'interested' => 'Interested', 'declined' => 'Interview declined', 'rejected' => 'Not selected', 'hired' => 'Hired']],
                    'pipeline' => ['Pipeline', ['' => 'All applicants', 'waiting' => 'Not in pipeline', 'added' => 'In pipeline', 'assigned' => 'Assigned', 'unassigned' => 'Unassigned', 'mine' => 'Assigned to me']],
                    'resume' => ['Resume', ['' => 'Any', 'attached' => 'Attached', 'none' => 'No resume']],
                    'sort' => ['Sort by', ['newest' => 'Newest first', 'oldest' => 'Oldest first', 'unread' => 'New before reviewed']],
                ] as $key => [$label, $options])
                    <label>{{ $label }}
                        <select name="{{ $key }}">
                            @foreach ($options as $value => $option)
                                <option value="{{ $value }}" @selected(($filters[$key] ?? '') === $value)>{{ $option }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
            </div>
            <div class="em-row">
                <button class="em-btn primary"><flux:icon.funnel class="size-4"/> Filter</button>
                <a class="em-link" href="{{ route('employer.applicants.index') }}">Reset</a>
            </div>
        </form>
    @endif
    @include('employer.listings.applicants', ['inbox' => true])
</x-employer.layout>
