@props(['saved', 'label'])
<button class="job-action job-save-action" {{ $attributes }}>
    <flux:icon.bookmark class="size-4" :variant="$saved ? 'solid' : 'outline'"/> {{ $label }}
</button>
