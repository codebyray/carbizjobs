@php
    $status = $listing->effectiveStatus();
    $live = $status->value === 'published' && $listing->published_at?->lte(now()) && $listing->employer->status->value === 'active';
    $showApplicants = $submissions && (($live && $listing->acceptsOnSite()) || $submissions->total());
@endphp
<x-employer.layout title="Listing preview">
    <div class="em-editor listing-workspace">
        <div class="listing-trail">
            <a class="em-link" href="{{ route('employer.listings.index') }}">← Job listings</a>
            <span>Job #{{ $listing->id }}</span>
        </div>
        @if ($listing->employer_feed_id)
            <div class="message flex-wrap">
                <flux:icon.rss class="size-5"/>
                <span>Managed by job feed · {{ $listing->feed_job_id }}. Update job details at the source.</span>
                @if (auth()->user()->can(\App\Models\EmployerFeed::PERMISSIONS))
                    <a class="em-link" href="{{ route('employer.feeds.show', $listing->employer_feed_id) }}">View feed →</a>
                @endif
            </div>
        @endif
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
        <div class="listing-layout">
            <div class="listing-stack">
                <x-board.job :job="$listing" :preview="true">
                    <x-slot:statusBadge>
                        <span class="em-badge {{ $status->value }}">{{ $status->label() }}</span>
                    </x-slot:statusBadge>
                </x-board.job>
                @include('employer.listings.questions')
                @if ($locations->count() > 1)
                    @include('employer.listings.locations')
                @endif
                @if ($showApplicants)
                    @include('employer.listings.applicants')
                @endif
                @if ($listing->published_at || $listing->views_count || $listing->clicks_count || $listing->saves_count)
                    @include('employer.listings.performance')
                @endif
                <x-employer.quality :quality="$quality" title="Listing quality"
                    :edit="auth()->user()->can('update', $listing) ? route('employer.listings.edit', $listing) : null"/>
                @if ($insight)
                    <x-employer.insight :insight="$insight" :suggested="$suggested"/>
                @endif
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
            </div>
            <aside class="listing-stack" aria-label="Manage listing">
                @include('employer.listings.actions')
                @include('employer.listings.maintenance')
            </aside>
        </div>
        @include('employer.listings.upgrades')
    </div>
</x-employer.layout>
