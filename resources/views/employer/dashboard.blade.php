<x-employer.layout :title="$title">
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
            @if (! $setup && auth()->user()->can('jobs.own.create') && \App\Models\PlatformSetting::option('posting'))
                <a class="em-btn primary" href="{{ route('employer.listings.create') }}"><flux:icon.plus class="size-4"/> Post a job</a>
            @endif
        </div>
    </div>
    @if ($setup)
        @include('employer.onboarding')
    @elseif ($restoreGuide)
        <x-portal.welcome-tour restore/>
    @endif
    @if (! $setup || $counts->sum())
        <div class="portal-metrics">
            <x-portal.metric icon="briefcase" tone="green" label="Live jobs" :value="$liveCount" :href="route('dashboard', ['status' => 'live'])"/>
            <x-portal.metric icon="clock" tone="amber" label="In review" :value="$counts->get('pending', 0)" :href="route('dashboard', ['status' => 'pending'])"/>
            <x-portal.metric icon="pencil-square" label="Drafts" :value="$counts->get('draft', 0)" :href="route('dashboard', ['status' => 'draft'])"/>
            <x-portal.metric icon="clipboard-document-list" tone="purple" label="All listings" :value="$counts->sum()" :href="route('dashboard')"/>
        </div>
    @endif
    @if ($due)
        <a class="em-card listing-line" href="{{ route('employer.pipeline.index', ['view'=>'list','follow'=>'due']) }}">
            <flux:icon.calendar-days class="size-5"/>
            <span class="em-main"><strong>{{ $due }} recruiting {{ Str::plural('follow-up', $due) }} due</strong></span>
            <span class="em-link">Review →</span>
        </a>
    @endif
    @if (! $setup || $counts->sum())
        <section class="em-card em-list" aria-label="Your jobs">
            <x-portal.filter :search="$search" :status="$filter" :live="$live" :statuses="\App\Enums\ListingStatus::cases()" />
            @if ($listings->isNotEmpty())
                <div class="hiring-row hiring-labels" aria-hidden="true">
                    <span>Position</span><span>Status</span><span>Viewers</span><span>Saves</span><span>Clicks</span>
                </div>
            @endif
            @forelse ($listings as $job)
                <a href="{{ route('employer.listings.show', $job) }}" class="listing-line hiring-row">
                    <div class="flex min-w-0 items-center gap-3">
                        <x-employer.logo :company="$job->employer"/>
                        <div class="em-main">
                            <strong>{{ $job->title }}</strong>
                            <p>{{ $job->employer->name }} · {{ $job->workplace->value === 'remote' ? 'Remote' : $job->city.', '.$job->state_code }}</p>
                            <div class="quality-badges">
                                @if ($job->auto_renew)<span class="em-badge published">Auto-renewal</span>@endif
                                @if ($job->link_health === 'broken')<span class="em-badge rejected">Broken link</span>@endif
                                @if ($job->employer_feed_id)<span class="em-badge draft">Feed</span>@endif
                                @if ($job->location_listings_count > 1)
                                    <span class="em-badge draft">{{ $job->location_listings_count }} locations</span>
                                @endif
                                <x-employer.completeness label="Listing" :quality="App\Support\EmployerQuality::listing($job)"/>
                                @if (isset($job->submissions_count) && ($job->acceptsOnSite() || $job->submissions_count))
                                    <span class="em-badge draft">{{ $job->submissions_count }} {{ Str::plural('applicant', $job->submissions_count) }}</span>
                                @endif
                                @isset($insights[$job->id])
                                    <span class="quality-flag"><flux:icon.arrow-trending-down class="size-4"/> {{ $insights[$job->id]->label }}</span>
                                @endisset
                            </div>
                            @foreach ($job->promotions->unique('order.type.value') as $promotion)
                                <small class="em-link">{{ $promotion->order->type->label() }}</small>
                            @endforeach
                        </div>
                    </div>
                    <div class="em-status">
                        <span class="em-badge {{ $job->effectiveStatus()->value }}">{{ $job->effectiveStatus()->label() }}</span>
                        @if ($job->status->value === 'published' && $job->employer->status->value !== 'active')
                            <small>Hidden pending company approval</small>
                        @elseif ($job->status->value === 'published' && $job->expires_at)
                            <small>{{ $job->effectiveStatus()->value === 'expired' ? 'Expired' : 'Expires' }} {{ $job->expires_at->format('M j, Y') }}</small>
                        @endif
                    </div>
                    <span>{{ $job->views_count }} <small>{{ Str::plural('viewer', $job->views_count) }}</small></span>
                    <span>{{ $job->saves_count }} <small>saved</small></span>
                    <span>{{ $job->clicks_count }} <small>{{ Str::plural('click', $job->clicks_count) }}</small></span>
                    <flux:icon.chevron-right class="size-4"/>
                </a>
            @empty
                <div class="em-empty">
                    <flux:icon.briefcase class="size-8"/>
                    <h2>{{ ($filter || $live || $search !== '') ? 'No jobs in this view' : 'No job listings yet' }}</h2>
                    @if ($filter || $live || $search !== '')
                        <a href="{{ route('dashboard') }}" class="em-link">View all listings</a>
                    @else
                        <p>{{ \App\Models\PlatformSetting::option('posting') ? 'Jobs you post will appear here.' : 'New job postings are temporarily paused.' }}</p>
                        @if (auth()->user()->can('jobs.own.create') && \App\Models\PlatformSetting::option('posting'))
                            <a class="em-btn primary" href="{{ route('employer.listings.create') }}">Get started</a>
                        @endif
                    @endif
                </div>
            @endforelse
        </section>
        {{ $listings->links() }}
    @endif
</x-employer.layout>
