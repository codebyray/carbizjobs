@if ($employer && $thread instanceof \App\Models\EmployerQuestion)
    <span class="shortlist-initials" aria-hidden="true"><flux:icon.chat-bubble-left-right class="size-5"/></span>
@elseif ($employer)
    <span class="shortlist-initials" aria-hidden="true">{{ $thread->profile->initials() }}</span>
@else
    <x-employer.logo :company="$thread->company"/>
@endif
