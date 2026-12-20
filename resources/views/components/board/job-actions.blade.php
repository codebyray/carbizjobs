@if ($demo)
    <p class="demo-note">Sample listing for local preview. Applications are disabled.</p>
@else
    <a class="board-button" href="{{ $preview ? $job->apply_url : route('jobs.out', [$kind, $job->id, 'via' => $kind === 'direct' && $via !== 'direct' ? $via : null]) }}" rel="nofollow noopener noreferrer{{ $kind === 'partner' && $job->source->isAffiliate() ? ' sponsored' : '' }}" target="_blank">
        {{ $job->link_type === \App\Enums\LinkType::Details ? 'View job details' : 'Apply now' }}
        <flux:icon.arrow-up-right class="size-4"/>
    </a>
@endif
@if (!$preview)
    <a class="board-clear mt-3 inline-block text-sm" rel="nofollow" href="{{ route('jobs.report',[$kind,$job->id]) }}">Report this job</a>
@endif
