<x-employer.layout title="Job listings">
    <div class="em-heading">
        <div>
            <h1>Job listings</h1>
            <p>Manage your openings and track candidate interest.</p>
        </div>
        <div class="em-row">
            @can('jobs.own.view')
                <a class="em-btn" href="{{ route('employer.listings.health') }}"><flux:icon.heart class="size-4"/> Listing health</a>
            @endcan
            @if (auth()->user()->can(['jobs.own.view', 'applications.own.view']))
                <a class="em-btn" href="{{ route('employer.applicants.index') }}"><flux:icon.inbox class="size-4"/> Applicants</a>
            @endif
            @if (auth()->user()->can(['jobs.own.create', 'jobs.own.view']) && \App\Models\PlatformSetting::option('posting'))
                <a class="em-btn" href="{{ route('employer.imports.index') }}"><flux:icon.arrow-up-tray class="size-4"/> Import jobs</a>
            @endif
            @if (auth()->user()->can('jobs.own.create') && \App\Models\PlatformSetting::option('posting'))
                <a class="em-btn primary" href="{{ route('employer.listings.create') }}"><flux:icon.plus class="size-4"/> Post a job</a>
            @endif
        </div>
    </div>
    <div class="portal-metrics">
        <x-portal.metric icon="briefcase" tone="green" label="Live jobs" :value="$liveCount" :href="route('employer.listings.index', ['status' => 'live'])"/>
        <x-portal.metric icon="clock" tone="amber" label="In review" :value="$counts->get('pending', 0)" :href="route('employer.listings.index', ['status' => 'pending'])"/>
        <x-portal.metric icon="pencil-square" label="Drafts" :value="$counts->get('draft', 0)" :href="route('employer.listings.index', ['status' => 'draft'])"/>
        <x-portal.metric icon="clipboard-document-list" tone="purple" label="All listings" :value="$counts->sum()" :href="route('employer.listings.index')"/>
    </div>
    <section class="em-card em-list" aria-label="Your jobs">
        <x-portal.filter :search="$search" :status="$filter" :live="$live" :statuses="\App\Enums\ListingStatus::cases()" :action="route('employer.listings.index')" />
        @include('employer.listings.rows')
    </section>
    {{ $listings->links() }}
</x-employer.layout>
