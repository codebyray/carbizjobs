@if($job->summary)<p>{{ $job->summary }}</p>@endif
@if($job->description)<p class="whitespace-pre-line">{{ $job->description }}</p>@endif
@if($job->pay_notes && $job->pay_notes !== $pay)<p>{{ $job->pay_notes }}</p>@endif
@if ($kind === 'partner')
    <p>Listed via {{ $job->source->attribution ?: $job->source->name }} · Checked {{ $job->last_seen_at->format('M j, Y') }}</p>
    @if ($job->source->isAffiliate())<p>We may earn a referral fee when you follow this link or apply.</p>@endif
    @if ($job->source->slug === 'usajobs')
        <p>Closes {{ $job->expires_at->setTimezone('America/New_York')->subSecond()->format('M j, Y') }}. Check the official USAJOBS announcement for eligibility and deadlines.</p>
        <p class="text-sm">Car Business Jobs is independent and is not operated or endorsed by the U.S. Office of Personnel Management.</p>
    @endif
@endif
