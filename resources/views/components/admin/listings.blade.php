@props(['jobs', 'empty' => 'No matching jobs.'])
<div class="em-card em-list">
    @forelse ($jobs as $job)
        <a class="listing-line" href="{{ route('admin.listings.show', $job) }}">
            <x-employer.logo :company="$job->employer"/>
            <div class="em-main">
                <strong>{{ $job->title }}</strong>
                <p>{{ $job->employer->name }} · {{ $job->workplace->value === 'remote' ? 'Remote' : $job->city.', '.$job->state_code }}</p>
                @if ($job->status->value === 'pending' && $job->submitted_at)
                    <small>Submitted {{ $job->submitted_at->diffForHumans() }}</small>
                @endif
            </div>
            <div class="em-status">
                <span class="em-badge {{ $job->effectiveStatus()->value }}">{{ $job->effectiveStatus()->label() }}</span>
                @if ($job->employer->status->value !== 'active')
                    <small>Company {{ $job->employer->status->value }}</small>
                @elseif ($job->effectiveStatus()->value === 'published')
                    <small>Expires {{ $job->expires_at->format('M j, Y') }}</small>
                @endif
            </div>
            <flux:icon.chevron-right class="size-4"/>
        </a>
    @empty
        <p class="flex items-center gap-3 p-6"><flux:icon.check-circle class="size-5"/> {{ $empty }}</p>
    @endforelse
</div>
