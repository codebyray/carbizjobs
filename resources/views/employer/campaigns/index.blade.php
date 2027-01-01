<x-employer.layout title="Job marketing">
    <div class="em-heading">
        <div>
            <h1>Job marketing</h1>
            <p>Share a public opening with tracked links, graphics, a printable flyer and a QR code.</p>
        </div>
        <div class="em-row">
            @can('applications.own.view')
                <a class="em-btn" href="{{ route('employer.analytics.distribution', ['listing' => $selected?->id]) }}"><flux:icon.chart-bar class="size-4"/> Distribution analytics</a>
            @endcan
            <a class="em-btn" href="{{ route('employer.listings.index') }}"><flux:icon.briefcase class="size-4"/> Job listings</a>
        </div>
    </div>
    @can('jobs.own.update')
        <section class="em-card em-fields">
            <h2>Create a sharing kit</h2>
            @if ($listings->isEmpty())
                <p>Publish a non-confidential job to create your first kit.</p>
            @else
                <form method="post" action="{{ route('employer.campaigns.store') }}" class="grid items-end gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_auto]">
                    @csrf
                    <label>Live job
                        <select name="listing" required>
                            <option value="">Choose a job</option>
                            @foreach ($listings as $job)
                                <option value="{{ $job->id }}" @selected(old('listing', $selected?->id) == $job->id)>{{ $job->title }} · {{ $job->employer->name }} · {{ $job->city ? $job->city.', '.$job->state_code : 'Remote' }} · #{{ $job->id }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Campaign name
                        <input name="name" placeholder="Spring hiring fair" required maxlength="80" value="{{ old('name') }}">
                    </label>
                    <button class="em-btn primary"><flux:icon.plus class="size-4"/> Create sharing kit</button>
                </form>
                <p class="text-sm">The name is private. Create separate kits to compare events or recruiting efforts. Creating a kit is free and never posts automatically.</p>
            @endif
        </section>
    @endcan
    <section class="em-card em-list">
        <div class="em-row p-5">
            <h2>{{ $selected ? 'Campaigns for this job' : 'Your campaigns' }}</h2>
            @if ($selected)<a class="em-link" href="{{ route('employer.campaigns.index') }}">All campaigns →</a>@endif
        </div>
        @forelse ($campaigns as $campaign)
            @php($live = $listings->find($campaign->job_listing_id)?->published_at?->equalTo($campaign->published_at))
            <a href="{{ route('employer.campaigns.show', $campaign) }}" class="listing-line wrap-anywhere">
                <div class="em-main">
                    <strong class="em-link">{{ $campaign->name }}</strong>
                    <p>{{ $campaign->job->title }} · {{ $campaign->job->employer->name }}</p>
                    <small>Created {{ $campaign->created_at->format('M j, Y') }}</small>
                </div>
                <span class="em-badge {{ $live && $campaign->active ? 'active' : '' }}">{{ !$live ? 'Unavailable' : ($campaign->active ? 'Active' : 'Paused') }}</span>
                <flux:icon.chevron-right class="size-4"/>
            </a>
        @empty
            <div class="em-empty"><flux:icon.megaphone class="size-7"/><p>No campaigns yet. Saved kits and results will appear here.</p></div>
        @endforelse
    </section>
    {{ $campaigns->links() }}
</x-employer.layout>
