<x-employer.layout :title="$title">
    <div class="em-heading">
        <div>
            <div class="em-kicker">{{ $title }}</div>
            <h1>Job listings</h1>
            @if ($liveCount)
                <p>Open a live listing to see optional upgrades.</p>
            @endif
        </div>
        @can('jobs.own.create')
            <a class="em-btn primary" href="{{ route('employer.listings.create') }}"><flux:icon.plus class="size-4"/> Post a job</a>
        @endcan
    </div>
    <div class="em-stats">
        <div><span>Live jobs</span><strong>{{ $liveCount }}</strong></div>
        <div><span>In review</span><strong>{{ $counts->get('pending', 0) }}</strong></div>
        <div><span>Drafts</span><strong>{{ $counts->get('draft', 0) }}</strong></div>
        <div><span>All listings</span><strong>{{ $counts->sum() }}</strong></div>
    </div>
    <nav class="em-tabs" aria-label="Filter by status">
        <a href="{{ route('dashboard') }}" @if (!$filter) aria-current="page" @endif>All jobs</a>
        @foreach (\App\Enums\ListingStatus::cases() as $status)
            <a href="{{ route('dashboard', ['status' => $status->value]) }}" @if ($filter === $status) aria-current="page" @endif>{{ $status->label() }}</a>
        @endforeach
    </nav>
    <section class="em-card em-list" aria-label="Your jobs">
        @forelse ($listings as $job)
            <a href="{{ route('employer.listings.show', $job) }}" class="listing-line">
                <x-employer.logo :company="$job->employer"/>
                <div class="em-main">
                    <strong>{{ $job->title }}</strong>
                    <p>{{ $job->employer->name }} · {{ $job->workplace->value === 'remote' ? 'Remote' : $job->city.', '.$job->state_code }}</p>
                    <small>{{ $job->views_count }} {{ Str::plural('viewer',$job->views_count) }} · {{ $job->saves_count }} saved</small>
                    @foreach ($job->promotions->unique('order.type.value') as $promotion)
                        <small class="em-link">{{ $promotion->order->type->label() }}</small>
                    @endforeach
                </div>
                <div class="em-status">
                    <span class="em-badge {{ $job->effectiveStatus()->value }}">{{ $job->effectiveStatus()->label() }}</span>
                    @if ($job->status->value === 'published' && $job->employer->status->value !== 'active')
                        <small>Hidden pending company approval</small>
                    @elseif ($job->status->value === 'published' && $job->expires_at)
                        <small>{{ $job->effectiveStatus()->value === 'expired' ? 'Expired' : 'Expires' }} {{ $job->expires_at->format('M j, Y') }}</small>
                    @endif
                </div>
                <span class="em-clicks">{{ $job->clicks_count }} {{ Str::plural('click', $job->clicks_count) }}</span>
                <flux:icon.chevron-right class="size-4"/>
            </a>
        @empty
            <div class="em-empty">
                <flux:icon.briefcase class="size-8"/>
                <h2>{{ $filter ? 'No jobs in this view' : 'Post your first job' }}</h2>
                @if ($filter)
                    <a href="{{ route('dashboard') }}" class="em-link">View all listings</a>
                @else
                    <p>List a job for 30 days free. Send candidates straight to your application or job details page.</p>
                    <a class="em-btn primary" href="{{ route('employer.listings.create') }}">Get started</a>
                @endif
            </div>
        @endforelse
    </section>
    {{ $listings->links() }}
    <div class="em-footer">
        <a href="{{ route('employer.companies.index') }}">Manage companies</a>
    </div>
</x-employer.layout>
