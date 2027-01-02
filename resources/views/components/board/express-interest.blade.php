@props(['company', 'job' => null])
@if (auth()->guest() || (!($job->has_applied ?? false) && auth()->id() !== $company->user_id && auth()->user()->can(['candidate-portal', 'applications.own.view', 'applications.own.create'])))
    <a class="{{ $job ? 'job-action' : 'follow-button' }}" rel="nofollow"
       href="{{ route('candidate.interests.create', ['slug' => $company->profile_slug, 'listing' => $job?->id]) }}">
        <flux:icon.hand-raised class="size-4"/> I'm interested
    </a>
@endif
