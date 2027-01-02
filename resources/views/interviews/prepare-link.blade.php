<a class="em-btn compact primary prep-link" href="{{ route('interviews.prepare', $meeting) }}">
    <flux:icon.clipboard-document-check class="size-4"/> Prepare for interview
    <span class="sr-only">for {{ $meeting->position() }} at {{ $meeting->companyName() }}</span>
</a>
