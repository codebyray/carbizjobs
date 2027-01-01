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
            <a href="{{ route('employer.listings.index') }}" class="em-link">View all listings</a>
        @else
            <p>{{ \App\Models\PlatformSetting::option('posting') ? 'Jobs you post will appear here.' : 'New job postings are temporarily paused.' }}</p>
            @if (auth()->user()->can('jobs.own.create') && \App\Models\PlatformSetting::option('posting'))
                <a class="em-btn primary" href="{{ route('employer.listings.create') }}">Get started</a>
            @endif
        @endif
    </div>
@endforelse
