<x-employer.layout title="Applicants">
    <div class="em-heading">
        <div>
            <h1>Applicants</h1>
            <p>Review Quick Apply submissions or <a class="em-link" href="{{ route('employer.general.index') }}">view general applications</a>.</p>
        </div>
        <div class="em-row">
            @can('applications.own.update')
                <a class="em-btn" href="{{ route('employer.finalists.index', Arr::only($filters, ['listing'])) }}"><flux:icon.star class="size-4"/> Finalists</a>
                <a class="em-btn" href="{{ route('employer.applicants.templates') }}"><flux:icon.document-text class="size-4"/> Response templates</a>
            @endcan
            <a class="em-btn" href="{{ route('employer.pipeline.index', Arr::only($filters, ['listing'])) }}">
                <flux:icon.view-columns class="size-4"/> Recruiting pipeline
            </a>
        </div>
    </div>
    @include('employer.comparison.picker')
    @if (isset($filters['application']))
        <a class="em-link mb-4 inline-block" href="{{ route('employer.applicants.index') }}">← All applicants</a>
    @else
        <form method="GET" action="{{ route('employer.applicants.index') }}" role="search" class="em-card em-fields applicant-filters"
              x-data="{ expanded: @js($screening || (bool) array_filter(Arr::only($filters, ['status', 'pipeline', 'resume'])) || ($filters['sort'] ?? 'newest') !== 'newest') }">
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
                <details class="screening-filters" @if ($screening) open @endif x-data="{ condition: @js($filters['match'] ?? 'contains') }" @invalid.capture="$el.open = true; expanded = true">
                    <summary class="em-link cursor-pointer">Filter by screening answers</summary>
                    <div class="mt-3 grid min-w-0 gap-3 md:grid-cols-4">
                        <label class="md:col-span-2">Question contains
                            <input name="question" type="search" list="screening-prompts" maxlength="200" value="{{ $filters['question'] ?? '' }}" placeholder="Any question">
                        </label>
                        <datalist id="screening-prompts">
                            @foreach ($jobs->flatMap(fn ($job) => $job->screeningQuestions())->pluck('prompt')->unique()->sort() as $prompt)
                                <option value="{{ $prompt }}"></option>
                            @endforeach
                        </datalist>
                        <label>Response
                            <select name="match" x-model="condition">
                                @foreach (\App\Support\ScreeningQuestions::FILTERS as $key => $label)
                                    <option value="{{ $key }}" @selected(($filters['match'] ?? '') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label x-show="!['answered', 'skipped'].includes(condition)">Answer
                            <input name="answer" maxlength="1000" value="{{ $filters['answer'] ?? '' }}" :required="['min', 'max', 'equals'].includes(condition)"
                                :disabled="['answered', 'skipped'].includes(condition)" :inputmode="['min', 'max'].includes(condition) ? 'decimal' : 'text'"
                                :placeholder="['min', 'max'].includes(condition) ? 'Enter a number' : 'e.g. Yes'">
                        </label>
                    </div>
                    <small>Matches submitted answers. Skipped means the question was asked and left blank.</small>
                </details>
            </div>
            <div class="em-row">
                <button class="em-btn primary"><flux:icon.funnel class="size-4"/> Filter</button>
                <a class="em-link" href="{{ route('employer.applicants.index') }}">Reset</a>
            </div>
        </form>
    @endif
    @include('employer.listings.applicants', ['inbox' => true])
    <template id="board-error-toast"><x-portal-toast :error="true"><span data-toast-text></span></x-portal-toast></template>
</x-employer.layout>
