<x-layouts::auth :title="__('Register')">
    <div class="flex flex-col gap-4">
        <x-auth-header
            :title="__('Create your account')"
            :description="__('Choose your account type and enter your details.')"
        />

        <x-auth-session-status class="text-center" :status="session('status')" />

        @if (! \App\Models\PlatformSetting::option('candidate_registration') && ! \App\Models\PlatformSetting::option('employer_registration'))
            <p>New registrations are temporarily paused.</p>
        @else
        <form method="POST" action="{{ route('register.store') }}" class="flex flex-col gap-4">
            @csrf

            <fieldset>
                <legend class="sr-only">{{ __('Account type') }}</legend>
                <div class="grid grid-cols-2 gap-3">
                    @foreach (['candidate' => __('Find a job'), 'employer' => __('Hire for my team')] as $role => $goal)
                        @continue(! \App\Models\PlatformSetting::option($role.'_registration'))
                        <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-300 p-3 transition hover:border-blue-400 has-checked:border-[#0676d7] has-checked:bg-sky-50 has-checked:ring-1 has-checked:ring-[#0676d7] sm:gap-3 sm:p-4">
                            <input type="radio" name="role" value="{{ $role }}"
                                class="mt-0.5 size-4 shrink-0 cursor-pointer accent-[#0676d7]"
                                @checked(old('role', request('role')) === $role) required>
                            <span class="text-sm leading-5">
                                <span class="block font-semibold">{{ __(ucfirst($role)) }}</span>
                                <span class="text-slate-600">{{ $goal }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                @error('role')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </fieldset>

            <flux:input
                name="name"
                :label="__('Full name')"
                :value="old('name')"
                type="text"
                required
                autocomplete="name"
                :placeholder="__('Your name')"
            />

            <flux:input
                name="email"
                :label="__('Email address')"
                :value="old('email')"
                type="email"
                required
                autocomplete="email"
                placeholder="email@example.com"
            />

            <flux:input
                name="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Password')"
                viewable
            />

            <flux:input
                name="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Confirm password')"
                viewable
            />

            <div class="flex items-center justify-end">
                <flux:button type="submit" variant="primary" class="w-full" data-test="register-user-button">
                    {{ __('Create account') }}
                </flux:button>
            </div>
        </form>
        @endif

        <div class="space-x-1 rtl:space-x-reverse text-center text-sm text-slate-600">
            <span>{{ __('Already have an account?') }}</span>
            <flux:link :href="route('login')" wire:navigate>{{ __('Sign in') }}</flux:link>
        </div>
    </div>
</x-layouts::auth>
