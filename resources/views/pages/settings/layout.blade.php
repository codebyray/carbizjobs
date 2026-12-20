<div class="mx-auto max-w-[880px]">
    <nav class="employer em-tabs" aria-label="{{ __('Settings') }}">
        @foreach (['profile.edit' => 'Profile', 'security.edit' => 'Security', 'appearance.edit' => 'Appearance'] as $route => $label)
            <a href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif wire:navigate>{{ __($label) }}</a>
        @endforeach
        @if (auth()->user()->hasVerifiedEmail())
            <a href="{{ route('notifications.preferences') }}">Notifications</a>
        @endif
    </nav>
    <div class="portal-settings">
        <flux:heading size="lg">{{ $heading ?? '' }}</flux:heading>
        <flux:subheading>{{ $subheading ?? '' }}</flux:subheading>
        <div class="mt-5 w-full max-w-xl">
            {{ $slot }}
        </div>
    </div>
</div>
