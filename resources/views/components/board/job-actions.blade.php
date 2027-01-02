@if ($demo)
    <p class="demo-note">Sample listing for local preview. Applications are disabled.</p>
@elseif ($kind === 'partner' && $job->isSample())
    <p class="demo-note">Sample partner job. Practice recording an application without contacting an external site.</p>
    @if (auth()->guest() || auth()->user()->can(['candidate-portal', 'applications.own.view', 'applications.own.create']))
        <a class="board-button" href="{{ route('candidate.applications.track', ['partner', $job->id, 'simulate' => 1]) }}" rel="nofollow">
            <flux:icon.clipboard-document-check class="size-4"/> {{ auth()->guest() ? 'Sign in to simulate applying' : 'Simulate partner application' }}
        </a>
    @endif
@elseif ($kind === 'direct' && $job->acceptsOnSite())
    @if ($job->isSample() && ! $preview)
        <p class="demo-note">Sample job · Applications go to the test employer.</p>
    @endif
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
    @if ($warnings = \App\Services\RecruitmentSafety::application($job))
        <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-950! wrap-anywhere"><strong>Check the application link.</strong> {{ $warnings[0] }}</p>
    @endif
    <a class="board-button" href="{{ $preview ? $job->apply_url : route('jobs.out', [$kind, $job->id, 'via' => ($kind === 'direct' && $via !== 'direct') || $via === 'comparison' ? $via : null, 'school' => $via === 'school' ? request()->query('school') : null]) }}" rel="nofollow noopener noreferrer{{ $kind === 'partner' && $job->source->isAffiliate() ? ' sponsored' : '' }}" target="_blank">
        {{ $job->link_type === \App\Enums\LinkType::Details ? 'View job details' : 'Apply now' }}
        <flux:icon.arrow-up-right class="size-4"/>
    </a>
@endif
