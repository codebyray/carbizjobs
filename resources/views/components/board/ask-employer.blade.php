@props(['company', 'job' => null])
@if (auth()->guest() || (auth()->id() !== $company->user_id && auth()->user()->can(['candidate-portal', 'profile.own.view', 'profile.own.update'])))
    <a class="{{ $job ? 'job-action' : 'follow-button' }}" rel="nofollow"
       href="{{ route('messages.questions.create', ['slug' => $company->profile_slug, 'listing' => $job?->id]) }}">
        <flux:icon.chat-bubble-left-right class="size-4"/> Ask an employer
    </a>
@endif
