@php($status = $listing->effectiveStatus())
<x-employer.layout title="Listing preview">
    <div class="em-editor">
        <a class="em-link" href="{{ route('dashboard') }}">← Job listings</a>
        <div class="em-heading">
            <h1>Listing preview</h1>
            <span class="em-badge {{ $status->value }}">{{ $status->label() }}</span>
        </div>
        @if ($status->value === 'published' && $listing->published_at?->lte(now()) && $listing->employer->status->value === 'active' && $listing->employer->user_id === auth()->id() && \App\Models\PlatformSetting::option('candidate_directory'))
            <a class="em-btn primary mb-4" href="{{ route('employer.search.recommendations', ['company' => $listing->employer_id, 'job' => $listing->id]) }}"><flux:icon.sparkles class="size-4"/> Suggested candidates</a>
        @endif
        @if ($status->value === 'published' && $listing->published_at?->lte(now()) && !$listing->is_confidential && !$listing->previewOnly() && $listing->employer->status->value === 'active')
            <a class="em-btn primary mb-4" href="{{ route('employer.campaigns.index', ['listing' => $listing->id]) }}"><flux:icon.share class="size-4"/> Share &amp; promote job</a>
        @endif
        @if ($listing->employer_feed_id)
            <div class="message flex-wrap">
                <flux:icon.rss class="size-5"/>
                <span>Managed by job feed · {{ $listing->feed_job_id }}. Update job details at the source.</span>
                @if (auth()->user()->can(\App\Models\EmployerFeed::PERMISSIONS))
                    <a class="em-link" href="{{ route('employer.feeds.show', $listing->employer_feed_id) }}">View feed →</a>
                @endif
            </div>
        @endif
        @include('employer.listings.locations')
        @if ($guided)
            <section class="em-card setup-card" aria-label="First job preview">
                <div class="setup-top">
                    <span class="em-kicker">First listing · Step 3 of 4</span>
                    <x-employer.setup-help review/>
                </div>
                <x-employer.setup-progress :step="3"/>
                <p>Check the title, location and pay below.
                    @if ($listing->acceptsOnSite())
                        Review the questions candidates will see in Quick Apply.
                    @else
                        Open your link to check it leads to the right job.
                    @endif
                    @if ($listing->is_confidential)
                        Check the text and application instructions for anything that identifies your company.
                    @endif
                </p>
                <a class="em-link" href="#listing-actions">Go to submission options ↓</a>
            </section>
        @endif
        @if ($listing->employer->status->value !== 'active')
            <div class="message">
                <div>This company needs approval before its jobs can appear on the board.
                    <a class="em-link" href="{{ route('employer.companies.index') }}">Check company status →</a>
                </div>
            </div>
        @endif
        @if (in_array($status->value, ['rejected', 'archived']) && $listing->review_notes)
            <div class="message error">{{ $listing->review_notes }}</div>
        @endif
        @if ($listing->employer->status->value === 'active' && auth()->user()->can('applications.own.view'))
            <a class="em-btn mb-4" href="{{ route('employer.pipeline.index', ['listing' => $listing->id]) }}"><flux:icon.view-columns class="size-4"/> Recruiting pipeline</a>
        @endif
        @if ($submissions && ($listing->acceptsOnSite() || $submissions->total()))
            @include('employer.listings.applicants')
        @endif
        <x-board.job :job="$listing" :preview="true"/>
        @include('employer.listings.questions')
        @if ($benchmark)
            <section class="em-card quality-insight" aria-label="Pay benchmark">
                <h2><flux:icon.chart-bar class="size-5"/> Pay benchmark</h2>
                @if (isset($benchmark['range']))
                    @php($range = $benchmark['range'])
                    <p><strong>{{ $benchmark['place'] }} · {{ $range['label'] }}</strong> · {{ $range['owners'] }} other employer accounts</p>
                    <p>Typical range for full-time {{ $listing->category->name }} jobs
                        <strong>{{ $range['range'] }} {{ $range['unit'] }}</strong>.</p>
                    <p>Your midpoint of <strong>{{ $benchmark['offer'] }}</strong> is {{ $benchmark['comparison'] }} the median midpoint of {{ $range['midpoint'] }}.</p>
                    <p class="text-sm">We use the closest qualifying area, starting with the city, then the state and the US. All your companies are excluded.</p>
                @else
                    <p>{{ $benchmark['notice'] }}</p>
                @endif
                <a class="em-link mt-3 inline-block" href="{{ $benchmark['guide'] }}">Explore the public salary guide →</a>
            </section>
        @endif
        <x-employer.quality :quality="$quality" title="Listing quality"
            :edit="auth()->user()->can('update', $listing) ? route('employer.listings.edit', $listing) : null"/>
        @if ($insight)
            <x-employer.insight :insight="$insight" :suggested="$suggested"/>
        @endif
        <div class="em-heading">
            <h2>Lifetime performance</h2>
            <div class="em-row">
                <a class="em-link" href="{{ route('employer.orders.index', ['reports' => 1, 'listing' => $listing->id]) }}">Upgrade reports →</a>
                <a class="em-link" href="{{ route('employer.analytics', ['listing' => $listing->id]) }}">View analytics →</a>
            </div>
        </div>
        <div class="em-stats">
            <div><span>Unique viewers</span><strong>{{ number_format($listing->views_count) }}</strong></div>
            <div><span>Link clicks</span><strong>{{ number_format($listing->clicks_count) }}</strong></div>
            <div><span>Currently saved</span><strong>{{ number_format($listing->saves_count) }}</strong></div>
            <div><span>Click-through</span><strong>{{ $clickRate === null ? '—' : $clickRate.'%' }}</strong></div>
        </div>
        <p class="text-sm">Each browser session counts once per listing. Click-through measures the share of viewers who followed your external link. On-site applications are separate from external clicks.</p>
        @if ($listing->employer_feed_id)
            @if ($status->value === 'published')
                <p>Expires {{ $listing->expires_at->format('M j, Y') }} or earlier if removed from your feed.</p>
            @elseif ($status->value === 'pending')
                <p>Waiting for review. Withdrawing stops future imports of this job ID.</p>
            @elseif ($status->value === 'rejected')
                <p>Correct the job in your feed. A changed submission will return to review.</p>
            @else
                <p>Sync will leave this job off the board. Use a new ID for a new opening.</p>
            @endif
        @elseif (! \App\Models\PlatformSetting::option('posting') && in_array($status->value, ['expired','draft']))
            <p>New submissions and renewals are temporarily paused.</p>
        @elseif ($status->value === 'expired')
            <p>This job has expired. Renew it free for another {{ \App\Models\JobListing::termDays() }} days{{ \App\Models\PlatformSetting::option('review_renewals') ? ' after review' : '' }}. Previous upgrades won’t carry over.</p>
        @elseif ($status->value === 'draft')
            <p>Submission is free. Your {{ \App\Models\JobListing::termDays() }} days start when this job is published.</p>
        @elseif ($status->value === 'pending')
            <p>Your job is waiting for review. Withdraw it to make changes.</p>
        @elseif ($status->value === 'published')
            @php($remaining = (int) ceil(now()->diffInDays($listing->expires_at)))
            <p>{{ $remaining }} {{ Str::plural('day', $remaining) }} remaining · Expires {{ $listing->expires_at?->format('M j, Y') }}. Close this listing to edit and resubmit it.</p>
        @endif
        @include('employer.listings.maintenance')
        <div id="listing-actions" class="em-row">
            @can('renew', $listing)
                <form method="POST" action="{{ route('employer.listings.renew',$listing) }}">
                    @csrf
                    <button class="em-btn primary">Renew free for {{ \App\Models\JobListing::termDays() }} days</button>
                </form>
            @endcan
            @can('duplicate', $listing)
                <a class="em-btn" href="{{ route('employer.templates.create', ['listing' => $listing->id]) }}">
                    <flux:icon.bookmark class="size-4"/> Save as template
                </a>
                <form method="POST" action="{{ route('employer.listings.duplicate',$listing) }}">
                    @csrf
                    <button class="em-btn">Duplicate as draft</button>
                </form>
            @endcan
            @can('submit', $listing)
                <form method="POST" action="{{ route('employer.listings.submit', $listing) }}">
                    @csrf
                    <button class="em-btn primary">{{ \App\Models\PlatformSetting::option('review_jobs') || $listing->employer->status !== \App\Enums\EmployerStatus::Active ? 'Submit for review' : 'Publish job' }}</button>
                </form>
            @endcan
            @can('update', $listing)
                <a class="em-btn" href="{{ route('employer.listings.edit', $listing) }}">{{ in_array($status->value, ['expired', 'archived']) ? 'Edit and relist' : 'Edit job' }}</a>
            @endcan
            @can('unpublish', $listing)
                <form method="POST" action="{{ route('employer.listings.unpublish', $listing) }}" data-confirm="{{ $status->value === 'pending' ? 'Withdraw this job from review?' : 'Close this job and remove it from the board?' }}{{ $listing->employer_feed_id ? ' Sync will stop importing this job ID.' : '' }}">
                    @csrf
                    <button class="em-btn">{{ $status->value === 'pending' ? 'Withdraw submission' : 'Close listing' }}</button>
                </form>
            @endcan
            @can('delete', $listing)
                <form method="POST" action="{{ route('employer.listings.destroy', $listing) }}" data-confirm="Delete this listing?">
                    @csrf
                    @method('DELETE')
                    <button class="em-btn danger">Delete listing</button>
                </form>
            @endcan
        </div>
        @include('employer.listings.upgrades')
    </div>
</x-employer.layout>
