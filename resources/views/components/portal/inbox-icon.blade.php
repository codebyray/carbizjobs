@props(['icon', 'count'])
<span class="portal-inbox-icon" aria-hidden="true">
    <span @if ($icon === 'bell') data-live-count @else data-announcement-badge @endif @if (!$count) hidden @endif
        class="absolute -end-1 -top-1 min-w-4 rounded-full bg-sky-600 px-1 text-[10px] font-bold leading-4 text-white">{{ $count > 99 ? '99+' : $count }}</span>
    <flux:icon :icon="$icon" variant="outline" :class="$icon === 'megaphone' ? 'size-5 -rotate-12' : 'size-5'"/>
    <flux:icon :icon="$icon" variant="solid" :class="$icon === 'megaphone' ? 'size-5 -rotate-12' : 'size-5'"/>
</span>
