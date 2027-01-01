@props(['count', 'url'])
@if ($count)
    <a class="em-link inline-flex items-center gap-1 text-sm" href="{{ $url }}#portfolio">
        <flux:icon.photo class="size-4"/> {{ $count }} {{ Str::plural('project', $count) }}
    </a>
@endif
