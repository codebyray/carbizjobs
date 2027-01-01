<x-layouts::auth title="Confirm your identity">
    <div class="flex flex-col gap-6">
        <x-auth-header title="Confirm it’s you" description="Use your verified email to unlock security settings for ten minutes." />
        <p class="text-center text-sm font-semibold wrap-anywhere">{{ auth()->user()->email }}</p>
        <x-auth-session-status class="text-center" :status="session('status')" />
        @php($sent = session('email_confirmation.sent', 0) > now()->timestamp)
        @unless ($sent)
            @error('confirmation_code')
                <p class="text-sm text-red-700" role="alert">{{ $message }}</p>
            @enderror
        @endunless
        @if ($sent)
            <form method="post" action="{{ route('security.code.verify') }}" class="grid gap-5">
                @csrf
                <flux:input label="Email code" type="text" name="confirmation_code" inputmode="numeric" autocomplete="one-time-code" maxlength="8" pattern="[0-9]{8}" required autofocus />
                <flux:button type="submit" variant="primary" class="w-full">Confirm code</flux:button>
            </form>
        @endif
        <form method="post" action="{{ route('security.code.send') }}">
            @csrf
            <flux:button type="submit" :variant="$sent ? 'filled' : 'primary'" class="w-full">{{ $sent ? 'Send a new code' : 'Email me a code' }}</flux:button>
        </form>
        <p class="text-center text-sm text-slate-600">Codes expire in ten minutes. Only the latest code works in this browser.</p>
        <flux:link class="text-center text-sm" :href="route('dashboard')">Back to dashboard</flux:link>
    </div>
</x-layouts::auth>
