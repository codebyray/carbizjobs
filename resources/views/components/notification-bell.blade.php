@php(['unreadCount' => $unreadCount, 'recent' => $recent] = \App\Services\PortalInbox::bell(auth()->user()))
<flux:dropdown position="bottom" align="end">
    <flux:button variant="ghost" square size="sm" class="relative cursor-pointer" data-test="notification-bell"
        aria-label="Notifications, {{ $unreadCount }} unread">
        <flux:icon.bell class="size-5" variant="solid" />
        <span data-live-count @if (!$unreadCount) hidden @endif class="absolute -end-1 -top-1 min-w-4 rounded-full bg-sky-600 px-1 text-[10px] font-bold leading-4 text-white" aria-hidden="true">
            {{ $unreadCount > 99 ? '99+' : $unreadCount }}
        </span>
    </flux:button>
    <flux:menu class="w-80 max-w-[calc(100vw-1.5rem)]">
        <div class="flex items-center justify-between gap-2 px-2 py-1.5">
            <flux:heading>Notifications</flux:heading>
            <flux:text class="text-xs" data-live-total>{{ $unreadCount }} unread</flux:text>
        </div>
        <flux:menu.separator />
        <div class="contents" data-live-recent>
            @include('notifications.recent')
        </div>
        <flux:menu.separator />
        <flux:menu.item icon="inbox" :href="route('notifications.index')">View all notifications</flux:menu.item>
        <flux:menu.item icon="adjustments-horizontal" :href="route('notifications.preferences')">Notification preferences</flux:menu.item>
    </flux:menu>
</flux:dropdown>
