<div class="application-list">
    <div class="application-row application-columns" aria-hidden="true">
        <span>Job</span><span>Status</span><span>Applied</span><span>Follow-up</span>
    </div>
    @foreach ($applications as $entry)
        @php
            $job = $entry->listing();
            $date = $entry->follow_up_on?->toDateString();
            $direct = $job instanceof App\Models\JobListing;
        @endphp
        <a href="{{ route('candidate.applications.edit', $entry) }}" class="application-row">
            <div class="application-job">
                @if ($direct && ! $job->is_confidential)
                    <x-employer.logo :company="$job->employer"/>
                @else
                    <span class="em-logo"><flux:icon.briefcase class="size-5"/></span>
                @endif
                <div class="em-main">
                    <strong class="em-link">{{ $entry->label ?: ($job?->title ?? 'Listing unavailable') }}</strong>
                    @if ($job)
                        <p>{{ $direct ? $job->publicCompanyName() : $job->company_name }} · {{ $job->city ? $job->city.', '.$job->state_code : 'Remote' }}</p>
                        @unless ($direct)<small>via {{ $job->source->attribution ?: $job->source->name }}</small>@endunless
                    @elseif ($entry->private_company)
                        <p>{{ $entry->private_company }} · Outside job</p>
                    @else
                        <p>Off the board · Added {{ $entry->created_at->format('M j, Y') }}</p>
                    @endif
                    @if ($entry->priority !== 'normal')<small>{{ ucfirst($entry->priority) }} priority</small>@endif
                </div>
            </div>
            <span class="em-badge {{ $entry->status->badge() }}">{{ $entry->status->label() }}</span>
            <span @class(['application-date', 'application-no-date' => ! $entry->applied_on])><span>Applied </span>{{ $entry->applied_on?->format('M j, Y') ?? '—' }}</span>
            <span @class(['application-date', 'application-no-date' => ! $date, 'application-due' => $date && $date <= $today])>
                <span>Follow-up </span>
                @if ($date === $today) Today
                @elseif ($date && $date < $today) Overdue · {{ $entry->follow_up_on->format('M j') }}
                @else {{ $entry->follow_up_on?->format('M j, Y') ?? '—' }}
                @endif
            </span>
            <flux:icon.chevron-right class="size-4"/>
        </a>
    @endforeach
</div>
