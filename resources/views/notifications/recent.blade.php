@forelse ($recent as $notice)
    <form method="POST" action="{{ route('notifications.open', $notice->id) }}">
        @csrf
        <flux:menu.item as="button" type="submit" class="w-full cursor-pointer">
            <x-slot:icon>
                <span @class(['me-3 mt-1.5 size-2 shrink-0 self-start rounded-full', 'bg-sky-500' => !$notice->read_at]) aria-hidden="true"></span>
            </x-slot:icon>
            <span class="grid min-w-0 flex-1">
                <span class="truncate font-semibold">{{ $notice->data['title'] }}</span>
                <span class="notice-detail truncate text-xs font-normal">{{ $notice->data['message'] }}</span>
                <span class="notice-detail mt-0.5 text-xs font-normal">{{ $notice->created_at->diffForHumans() }}</span>
            </span>
        </flux:menu.item>
    </form>
@empty
    <flux:text class="px-2 py-4">No notifications yet.</flux:text>
@endforelse
