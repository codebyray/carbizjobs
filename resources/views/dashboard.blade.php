<x-layouts::app :title="$title">
    <div class="mx-auto w-full max-w-3xl py-6">
        <flux:heading size="xl" level="1">{{ $title }}</flux:heading>
        <flux:text class="mt-2">{{ __('Welcome, :name.', ['name' => $user->name]) }}</flux:text>

        <div class="mt-8 divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
            <a href="{{ route('profile.edit') }}" wire:navigate class="flex items-center gap-4 rounded-t-xl p-5 hover:bg-zinc-50 dark:hover:bg-zinc-700/50">
                <flux:icon.user-circle class="shrink-0 text-zinc-500" />
                <div class="min-w-0 flex-1">
                    <flux:heading>{{ __('Profile') }}</flux:heading>
                    <flux:text class="truncate">{{ $user->email }}</flux:text>
                </div>
                <flux:icon.arrow-right variant="mini" />
            </a>
            <a href="{{ route('security.edit') }}" wire:navigate class="flex items-center gap-4 rounded-b-xl p-5 hover:bg-zinc-50 dark:hover:bg-zinc-700/50">
                <flux:icon.shield-check class="shrink-0 text-zinc-500" />
                <div class="min-w-0 flex-1">
                    <flux:heading>{{ __('Security') }}</flux:heading>
                    <flux:text>{{ __('Manage your password and two-factor authentication.') }}</flux:text>
                </div>
                <flux:icon.arrow-right variant="mini" />
            </a>
        </div>
    </div>
</x-layouts::app>
