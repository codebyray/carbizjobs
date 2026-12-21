@if ($demo)
    <p class="demo-note">Sample listing for local preview. Applications are disabled.</p>
@elseif ($kind === 'direct' && $job->acceptsOnSite())
    @if ($preview)
        <p class="demo-note">Candidates apply through Car Business Jobs. Applications appear on this listing in your dashboard.</p>
    @elseif (auth()->guest() || (auth()->user()->can(['candidate-portal', 'applications.own.view']) && ($job->has_applied || auth()->user()->can('applications.own.create'))))
        <a class="board-button" href="{{ route('candidate.submissions.create', $job->id) }}" rel="nofollow">
            <flux:icon.paper-airplane class="size-4"/>
            {{ $job->has_applied ? 'View application' : (auth()->guest() ? 'Sign in to apply' : 'Quick Apply') }}
        </a>
    @else
        <p class="demo-note">A verified candidate account is required to apply here.</p>
    @endif
@else
    <a class="board-button" href="{{ $preview ? $job->apply_url : route('jobs.out', [$kind, $job->id, 'via' => $kind === 'direct' && $via !== 'direct' ? $via : null]) }}" rel="nofollow noopener noreferrer{{ $kind === 'partner' && $job->source->isAffiliate() ? ' sponsored' : '' }}" target="_blank">
        {{ $job->link_type === \App\Enums\LinkType::Details ? 'View job details' : 'Apply now' }}
        <flux:icon.arrow-up-right class="size-4"/>
    </a>
@endif
