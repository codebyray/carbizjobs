<h2>{{ $job->title }}</h2>
<p>{{ $company }} · {{ $location }}</p>
<div class="job-meta">
    <span>{{ $job->employmentType->name }}</span>
    <span>{{ $workplace }}</span>
    @if($pay)<span class="job-pay">{{ $pay }}</span>@endif
</div>
@if($job->summary)<p>{{ $job->summary }}</p>@endif
@if($job->description)<p class="whitespace-pre-line">{{ $job->description }}</p>@endif
@if($job->pay_notes && $job->pay_notes !== $pay)<p>{{ $job->pay_notes }}</p>@endif
@if($kind === 'partner')<p>Listed via {{ $job->source->attribution ?: $job->source->name }}</p>@endif
@if ($demo)
    <p class="demo-note">Sample listing for local preview. Applications are disabled.</p>
@else
    <a class="board-button" href="{{ $preview ? $job->apply_url : route('jobs.out', [$kind, $job->id]) }}" rel="noopener noreferrer" target="_blank">
        {{ $job->link_type === \App\Enums\LinkType::Details ? 'View job details' : 'Apply now' }}
        <flux:icon.arrow-up-right class="size-4"/>
    </a>
@endif
