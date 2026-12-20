@if ($standalone ?? false)
    <h1>{{ $job->title }}</h1>
@else
    <h2>{{ $job->title }}</h2>
@endif
<p>
    @if ($companyUrl)
        <a class="company-link" href="{{ $companyUrl }}">{{ $company }}</a>
    @else
        {{ $company }}
    @endif
    · {{ $location }}
</p>
<div class="job-meta">
    <span>{{ $job->employmentType->name }}</span>
    <span>{{ $workplace }}</span>
    @if($pay)<span class="job-pay">{{ $pay }}</span>@endif
</div>
@if (($standalone ?? false) && $kind === 'direct')
    <p class="text-sm">Posted {{ $job->published_at->format('M j, Y') }} · Closes {{ $job->expires_at->format('M j, Y') }}</p>
@endif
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
@if ($demo)
    <p class="demo-note">Sample listing for local preview. Applications are disabled.</p>
@else
    <a class="board-button" href="{{ $preview ? $job->apply_url : route('jobs.out', [$kind, $job->id]) }}" rel="nofollow noopener noreferrer{{ $kind === 'partner' && $job->source->isAffiliate() ? ' sponsored' : '' }}" target="_blank">
        {{ $job->link_type === \App\Enums\LinkType::Details ? 'View job details' : 'Apply now' }}
        <flux:icon.arrow-up-right class="size-4"/>
    </a>
@endif
@if (!$preview)
    <a class="board-clear mt-3 inline-block text-sm" rel="nofollow" href="{{ route('jobs.report',[$kind,$job->id]) }}">Report this job</a>
@endif
