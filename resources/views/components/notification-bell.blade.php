@php(['unreadCount' => $unreadCount, 'recent' => $recent] = \App\Services\PortalInbox::bell(auth()->user()))
<flux:dropdown position="bottom" align="end">
    <flux:button variant="ghost" square size="sm" class="relative cursor-pointer" data-test="notification-bell"
        aria-label="Notifications, {{ $unreadCount }} unread">
        <x-portal.inbox-icon icon="bell" :count="$unreadCount"/>
    </flux:button>
    <flux:menu class="w-88 max-w-[calc(100vw-1.5rem)]">
        <div class="portal-menu-header">
            <flux:icon.bell class="size-5" />
            <flux:heading>Notifications</flux:heading>
            <span data-live-total>{{ $unreadCount }} unread</span>
        </div>
        <div class="contents" data-live-recent>
            @include('notifications.recent')
        </div>
        <hr>
        <flux:menu.item icon="inbox" :href="route('notifications.index')">View all notifications</flux:menu.item>
        <flux:menu.item icon="adjustments-horizontal" :href="route('notifications.preferences')">Notification preferences</flux:menu.item>
    </flux:menu>
</flux:dropdown>
