<x-employer.layout :title="$inbox ? 'Candidate interest' : 'My interests'">
    <div class="em-heading">
        <div>
            <h1>{{ $inbox ? 'Candidate interest' : 'My interests' }}</h1>
            <p>{{ $inbox ? 'Review private introductions and invite candidates to apply. Only the company owner can read these.' : 'Track introductions and invitations to apply. Each job still requires a separate application.' }}</p>
        </div>
        @if ($inbox)
            <div class="em-row">
                <a class="em-btn" href="{{ route('employer.analytics.engagement', ['company' => request('company')]) }}"><flux:icon.chart-bar class="size-4"/> Engagement analytics</a>
                <a class="em-btn" href="{{ route('employer.pipeline.index') }}">Recruiting pipeline</a>
            </div>
        @else
            <a class="em-btn primary" href="{{ route('companies.index') }}">Browse companies</a>
        @endif
    </div>
    @if ($inbox)
        <form method="get" class="em-card em-fields">
            <div class="grid items-end gap-4 md:grid-cols-[1fr_1fr_auto]">
                <label>Company
                    <select name="company">
                        <option value="">All companies</option>
                        @foreach ($companies as $company)
                            <option value="{{ $company->id }}" @selected(request('company') == $company->id)>{{ $company->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Show
                    <select name="status">
                        <option value="">All introductions</option>
                        @foreach (['new' => 'New', 'reviewed' => 'Reviewed', 'invited' => 'Invited to apply', 'community' => 'Talent community'] as $key => $label)
                            <option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="em-row">
                    <button class="em-btn primary">Filter</button>
                    <a class="em-link" href="{{ route('employer.interests.index') }}">Reset</a>
                </div>
            </div>
        </form>
    @endif
    <section class="em-card em-list">
        @forelse ($entries as $entry)
            <a class="listing-line wrap-anywhere" href="{{ route($inbox ? 'employer.interests.show' : 'candidate.interests.show', $entry) }}">
                <div class="em-main">
                    <strong class="em-link">{{ $inbox ? $entry->introduction['name'].' · '.$entry->company_name : $entry->company_name }}</strong>
                    <p>{{ $entry->job_title ?? 'Future opportunities' }}</p>
                    <small>Sent {{ $entry->created_at->format('M j, Y') }}</small>
                </div>
                <div class="em-row">
                    @if ($entry->community_at)<span class="em-badge active">Talent community</span>@endif
                    <span class="em-badge">{{ $entry->label() }}</span>
                    <flux:icon.chevron-right class="size-4"/>
                </div>
            </a>
        @empty
            <div class="em-empty">
                <flux:icon.hand-raised class="size-7"/>
                <h2>No introductions here yet</h2>
                <p>{{ $inbox ? 'Candidates can introduce themselves from your career page or a public opening.' : 'Choose “I’m interested” on a company page or job listing to introduce yourself.' }}</p>
            </div>
        @endforelse
    </section>
    {{ $entries->links() }}
</x-employer.layout>
