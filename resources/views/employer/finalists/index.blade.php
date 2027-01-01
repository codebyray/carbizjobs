@php
    use App\Models\Finalist;
    use App\Models\PipelineEntry;
    $today = now(PipelineEntry::TIMEZONE)->toDateString();
    $reportJob = $jobs->first(fn ($job) => $job->employer->user_id === $viewer->id && (!isset($filters['listing']) || $job->id == $filters['listing']));
@endphp
<x-employer.layout title="Finalists">
    <div class="em-heading">
        <div>
            <h1>Finalists</h1>
            <p>Review candidates by position, collect feedback and record internal decisions.</p>
        </div>
        <div class="em-row">
            @if ($reportJob)
                <a class="em-btn" href="{{ route('employer.analytics.screening', ['company' => $reportJob->employer_id, 'listing' => $filters['listing'] ?? null]) }}"><flux:icon.chart-bar class="size-4"/> Screening analytics</a>
            @endif
            <a class="em-btn primary" href="{{ route('employer.applicants.index', Arr::only($filters, ['listing'])) }}"><flux:icon.inbox class="size-4"/> Applicants</a>
            <a class="em-btn" href="{{ route('employer.pipeline.index', Arr::only($filters, ['listing'])) }}"><flux:icon.view-columns class="size-4"/> Recruiting pipeline</a>
        </div>
    </div>
    <form method="GET" class="em-card em-fields mb-5 items-end md:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_auto]">
        <label>Job listing
            <select name="listing">
                <option value="">All positions</option>
                @foreach ($jobs as $job)
                    <option value="{{ $job->id }}" @selected(($filters['listing'] ?? null) == $job->id)>{{ $job->title }} · {{ $job->employer->name }} · #{{ $job->id }}</option>
                @endforeach
            </select>
        </label>
        <label>Review status
            <select name="status">
                <option value="">All statuses</option>
                @foreach (['mine' => 'Awaiting my evaluation', 'pending' => 'Outstanding evaluations'] + Finalist::STATUSES as $key => $label)
                    <option value="{{ $key }}" @selected(($filters['status'] ?? null) === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <div class="em-row">
            <button class="em-btn primary"><flux:icon.funnel class="size-4"/> Filter</button>
            <a href="{{ route('employer.finalists.index') }}" class="em-btn">Reset</a>
        </div>
    </form>
    @include('employer.comparison.picker')
    <section class="em-card submission-panel">
        <header>
            <h2><flux:icon.star class="size-5"/> Finalist reviews</h2>
            <span class="em-badge draft">{{ $finalists->total() }}</span>
        </header>
        @forelse ($finalists as $item)
            @php
                $round = $item->reviews->where('round', $item->round);
                $pending = $round->whereNull('submitted_at');
                $mine = $pending->firstWhere('reviewer_id', $viewer->id);
                $next = $mine ?? $pending->first();
            @endphp
            <article class="submission-row flex-wrap">
                <div class="em-main wrap-anywhere">
                    <a class="em-link" href="{{ route('employer.finalists.show', $item) }}">{{ $item->person() }}</a>
                    <p>{{ $item->listing->title }} · {{ $item->listing->employer->name }} · #{{ $item->job_listing_id }}</p>
                    <small>Round {{ $item->round }} · {{ $round->count() ? $round->count() - $pending->count().' of '.$round->count().' evaluations in' : 'No evaluations requested' }}</small>
                </div>
                @if ($next)
                    <span class="em-badge {{ $next->due_on->toDateString() < $today ? 'rejected' : 'pending' }}">
                        {{ $mine ? 'Your review' : 'Next review' }} · {{ $next->due_on->toDateString() < $today ? 'Overdue' : 'Due' }} {{ $next->due_on->format('M j') }}
                    </span>
                @endif
                <span class="em-badge {{ $item->status === 'offer' ? 'active' : 'draft' }}">{{ Finalist::STATUSES[$item->status] }}</span>
                @include('employer.comparison.toggle', ['key' => implode('-', $item->source()), 'name' => $item->person()])
                <a class="em-btn compact primary" href="{{ route('employer.finalists.show', $item) }}">{{ $mine ? 'Evaluate' : 'Open review' }} <flux:icon.arrow-right class="size-4"/></a>
            </article>
        @empty
            <div class="em-empty">
                <flux:icon.star/>
                <h2>{{ $jobs->isEmpty() ? 'No finalists yet' : 'No reviews match these filters' }}</h2>
                <p>Listing owners can choose Add to finalists from Applicants, a pipeline card or a comparison.</p>
            </div>
        @endforelse
    </section>
    {{ $finalists->links() }}
</x-employer.layout>
