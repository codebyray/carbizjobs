<x-layouts::auth :title="__('Register')">
    <div class="flex flex-col gap-4">
        <x-auth-header
            :title="$signup ? __('Finish signing up') : ($open ? __('Create your account') : __('Registration'))"
            :description="$invitation ? 'Your '.$invitation->role.' invitation is ready.' : ($open ? 'Registration is free. No credit card required.' : ($waiting ? 'Signups are by invitation. Join a waitlist below.' : 'Please check back later.'))"
        />

        <x-auth-session-status class="text-center" :status="session('status')" />

        @error('social')
            <p role="alert" class="text-sm text-red-700">{{ $message }}</p>
        @enderror
        @error('role')
            <p role="alert" class="text-sm text-red-600">{{ $message }}</p>
        @enderror
        @foreach ($waiting as $type)
            <a href="{{ route('early-access', ['role' => $type]) }}" class="flex items-center justify-between gap-2 rounded-xl bg-sky-50 p-4 text-sm font-semibold text-sky-800">
                Join the {{ $type }} waitlist <flux:icon.arrow-right class="size-4"/>
            </a>
        @endforeach
        @if (! $open && ! $waiting)
            <p>New registrations are temporarily paused.</p>
        @endif
        @if ($open)
        @if ($signup)
            <div class="space-y-2 rounded-xl bg-sky-50 p-4 text-sm text-slate-700">
                <p class="font-semibold wrap-anywhere">{{ $signup['provider'] }} @if ($signup['hint']) · {{ $signup['hint'] }} @endif</p>
                <p>Review your details and verify your email after signing up. You can sign in with {{ $signup['provider'] }} without a password.</p>
                <a class="font-semibold text-sky-800 underline" href="{{ route('register', $invitation ? ['invited' => 1] : []) }}">Use another account</a>
            </div>
        @else
            <x-social-auth intent="register" />
        @endif
        <form method="POST" action="{{ route('register.store') }}" class="flex flex-col gap-4">
            @csrf
            @if ($signup)
                <input type="hidden" name="social_nonce" value="{{ $signup['nonce'] }}">
            @endif

            @if ($invitation)
                <input type="hidden" name="invitation" value="{{ $invitation->id }}">
                <input type="hidden" name="role" value="{{ $invitation->role }}">
            @else
            <fieldset>
                <legend class="sr-only">{{ __('Account type') }}</legend>
                <div @class(['grid gap-3', 'grid-cols-2' => count($open) > 1])>
                    @foreach (['candidate' => __('Save jobs, get alerts and apply for free.'), 'employer' => __('Post jobs for free and manage applicants.')] as $role => $goal)
                        @continue(! in_array($role, $open, true))
                        <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-300 p-3 transition hover:border-blue-400 has-checked:border-[#0676d7] has-checked:bg-sky-50 has-checked:ring-1 has-checked:ring-[#0676d7] sm:gap-3 sm:p-4">
                            <input type="radio" name="role" value="{{ $role }}"
                                class="mt-0.5 size-4 shrink-0 cursor-pointer accent-[#0676d7]"
                                @checked(count($open) === 1 || old('role', request('role')) === $role) required>
                            <span class="text-sm leading-5">
                                <span class="block font-semibold">{{ __(ucfirst($role)) }}</span>
                                <span class="text-slate-600">{{ $goal }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            @endif

            @if (($invitation?->referral_link_id || session(\App\Services\ReferralProgram::SESSION)) && \App\Models\PlatformSetting::option('referrals'))
                <div class="grid gap-2 rounded-xl bg-sky-50 p-4 text-sm text-slate-700">
                    <p>When you join through a referral, the sender sees totals without your name or email. An employer may earn a promotion credit after your first job goes live.</p>
                    <label class="flex items-center gap-2"><input type="checkbox" name="skip_referral" value="1" @checked(old('skip_referral'))> Join without referral credit</label>
                </div>
            @endif

            <flux:input
                name="name"
                :label="__('Full name')"
                :value="old('name', $signup['name'] ?? '')"
                type="text"
                required
                autocomplete="name"
                :placeholder="__('Your name')"
            />

            <flux:input
                name="email"
                :label="__('Email address')"
                :value="$invitation?->email ?? old('email', $signup['email'] ?? '')"
                :readonly="(bool) $invitation?->email"
                type="email"
                required
                autocomplete="email"
                placeholder="email@example.com"
            />

            @if ($signup)
                <details @if ($errors->has('password')) open @endif>
                    <summary class="cursor-pointer text-sm font-semibold text-sky-800">Add a backup password (optional)</summary>
                    <div class="mt-3 space-y-4">
            @endif
            <flux:input
                name="password"
                :label="__('Password')"
                type="password"
                :required="! $signup"
                autocomplete="new-password"
                :placeholder="__('Password')"
                viewable
            />

            <flux:input
                name="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                :required="! $signup"
                autocomplete="new-password"
                :placeholder="__('Confirm password')"
                viewable
            />

            @if ($signup)
                    </div>
                </details>
            @endif

            @if (\App\Services\Newsletter::showSignup())
                <label class="flex items-start gap-2.5 text-sm leading-5 text-slate-700">
                    <input type="checkbox" name="newsletter" value="1" class="mt-0.5 size-4 shrink-0 accent-[#0676d7]"
                        @checked(old('newsletter') === '1') @disabled(! \App\Services\Newsletter::configured())>
                    <span>Send me the Car Business Jobs newsletter with career tips, hiring events and industry news.
                        <span class="block text-xs text-slate-500">Optional. Unsubscribe anytime.</span>
                    </span>
                </label>
            @endif

            <div class="flex items-center justify-end">
                <flux:button type="submit" variant="primary" class="w-full" data-test="register-user-button">
                    {{ $signup ? 'Create account with '.$signup['provider'] : __('Create account') }}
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
