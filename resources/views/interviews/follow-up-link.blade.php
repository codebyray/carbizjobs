<a class="em-btn compact primary prep-link" href="{{ route('interviews.follow-up', $meeting) }}">
    <flux:icon.pencil-square class="size-4"/> Interview follow-up
    <span class="sr-only">for {{ $meeting->position() }} at {{ $meeting->companyName() }}</span>
</a>
