@php
    $unreadCount = auth()->user()->inbox()->whereNull('read_at')->count();
    $recent = auth()->user()->inbox()->limit(4)->get();
@endphp
<flux:dropdown position="bottom" align="end">
    <flux:button variant="ghost" square size="sm" class="relative cursor-pointer" data-test="notification-bell"
        aria-label="Notifications, {{ $unreadCount }} unread">
        <flux:icon.bell class="size-5" variant="solid" />
        @if ($unreadCount)
            <span class="absolute -end-1 -top-1 min-w-4 rounded-full bg-sky-600 px-1 text-[10px] font-bold leading-4 text-white" aria-hidden="true">
                {{ $unreadCount > 99 ? '99+' : $unreadCount }}
            </span>
        @endif
    </flux:button>
    <flux:menu class="w-80 max-w-[calc(100vw-1.5rem)]">
        <div class="flex items-center justify-between gap-2 px-2 py-1.5">
            <flux:heading>Notifications</flux:heading>
            <flux:text class="text-xs">{{ $unreadCount }} unread</flux:text>
        </div>
        <flux:menu.separator />
        @forelse ($recent as $notice)
            <form method="POST" action="{{ route('notifications.open', $notice->id) }}">
                @csrf
                <flux:menu.item as="button" type="submit" class="w-full cursor-pointer">
                    <span class="flex w-full min-w-0 items-start gap-2 text-start">
                        <span @class(['mt-1.5 size-2 shrink-0 rounded-full', 'bg-sky-500' => !$notice->read_at])></span>
                        <span class="grid min-w-0 flex-1">
                            <span class="truncate font-semibold">{{ $notice->data['title'] }}</span>
                            <span class="truncate text-xs font-normal opacity-80">{{ $notice->data['message'] }}</span>
                            <span class="mt-0.5 text-xs font-normal opacity-70">{{ $notice->created_at->diffForHumans() }}</span>
                        </span>
                    </span>
                </flux:menu.item>
            </form>
        @empty
            <flux:text class="px-2 py-4">No notifications yet.</flux:text>
        @endforelse
        <flux:menu.separator />
        <flux:menu.item icon="inbox" :href="route('notifications.index')">View all notifications</flux:menu.item>
        <flux:menu.item icon="adjustments-horizontal" :href="route('notifications.preferences')">Notification preferences</flux:menu.item>
    </flux:menu>
</flux:dropdown>
