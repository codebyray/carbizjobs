@props(['role' => 'Account', 'installable' => false])

@php($user = auth()->user())
<flux:dropdown position="bottom" align="end">
    <flux:profile
        :initials="$user->initials()"
        icon-trailing="chevron-down"
        aria-label="{{ __('Account menu for :name', ['name' => $user->name]) }}"
        data-test="user-menu-button"
        class="cursor-pointer"
    />

    <flux:menu class="w-64 max-w-[calc(100vw-1.5rem)]">
        <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
            <flux:avatar :name="$user->name" :initials="$user->initials()" />
            <div class="grid min-w-0 flex-1 leading-tight">
                <flux:heading class="truncate">{{ $user->name }}</flux:heading>
                <flux:text class="truncate" :title="$user->email">{{ $user->email }}</flux:text>
                <flux:text class="text-xs">{{ $role }}</flux:text>
            </div>
        </div>

        <flux:menu.separator />
        <flux:menu.item :href="route($user->dashboardRoute())" icon="chart-bar">
            {{ $role === 'Account' ? 'Dashboard' : $role.' dashboard' }}
        </flux:menu.item>
        <flux:menu.item :href="route('profile.edit')" icon="user-circle">My profile</flux:menu.item>
        @if ($user->hasVerifiedEmail())
            <flux:menu.item :href="route('security.edit')" icon="shield-check">Account security</flux:menu.item>
            <flux:menu.item :href="route('notifications.index')" icon="bell">Notifications</flux:menu.item>
            <flux:menu.item :href="route('appearance.edit')" icon="computer-desktop">Appearance</flux:menu.item>
        @endif

        @if ($installable)
            <flux:menu.item as="button" type="button" icon="arrow-path" class="cursor-pointer"
                data-check-update hidden>Check for updates</flux:menu.item>
            <flux:menu.item as="button" type="button" icon="arrow-down-tray" class="cursor-pointer"
                data-install-open hidden aria-haspopup="dialog" aria-controls="portal-install">Install app</flux:menu.item>
        @endif

        <flux:menu.separator />
        <form method="POST" action="{{ route('logout') }}" class="w-full">
            @csrf
            <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle"
                class="w-full cursor-pointer" data-test="logout-button">
                {{ __('Log out') }}
            </flux:menu.item>
        </form>
    </flux:menu>
</flux:dropdown>
