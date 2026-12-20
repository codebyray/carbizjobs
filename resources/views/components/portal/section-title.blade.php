@props(['icon', 'title', 'href', 'action'])
<header class="portal-section-title">
    <h2><flux:icon :icon="$icon" class="size-5"/>{{ $title }}</h2>
    <a class="em-link" href="{{ $href }}">{{ $action }} <flux:icon.arrow-right class="size-4"/></a>
</header>
