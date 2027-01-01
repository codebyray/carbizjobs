<x-layouts::auth :title="__('Recover your account')">
    <div class="flex flex-col gap-6">
        <x-auth-header :title="__('Recover your account')" :description="__('Enter your Car Business Jobs email to set or reset a password. This also works if you registered with Google, LinkedIn or Facebook and can no longer sign in there.')" />

        <!-- Session Status -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-6">
            @csrf

            <!-- Email Address -->
            <flux:input
                name="email"
                :label="__('Email address')"
                type="email"
                autocomplete="email"
                :value="old('email')"
                required
                autofocus
                placeholder="email@example.com"
            />

            <flux:button variant="primary" type="submit" class="w-full" data-test="email-password-reset-link-button">
                {{ __('Send recovery link') }}
            </flux:button>
        </form>

        <div class="space-x-1 rtl:space-x-reverse text-center text-sm text-slate-600">
            <span>{{ __('Back to') }}</span>
            <flux:link :href="route('login')" wire:navigate>{{ __('Sign in') }}</flux:link>
        </div>
    </div>
</x-layouts::auth>
