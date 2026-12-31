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
