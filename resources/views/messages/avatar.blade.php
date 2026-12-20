@if ($employer)
    <span class="shortlist-initials" aria-hidden="true">{{ $thread->profile->initials() }}</span>
@else
    <x-employer.logo :company="$thread->company"/>
@endif
