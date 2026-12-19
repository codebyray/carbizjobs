<x-layouts::auth :title="__('Register')">
    <div class="flex flex-col gap-6">
        <x-auth-header
            :title="__('Create an account')"
            :description="__('Enter your details below to create your account')"
        />

        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('register.store') }}" class="flex flex-col gap-6">
            @csrf

            <!-- Account Type -->
            <fieldset>
                <legend class="text-sm font-semibold text-zinc-900 dark:text-white">
                    {{ __('I want to register as') }}
                </legend>

                <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <label
                        class="group relative flex cursor-pointer rounded-lg border border-zinc-300 bg-white p-4 shadow-sm transition has-checked:border-sky-500 has-checked:bg-sky-50 has-checked:outline-2 has-checked:-outline-offset-2 has-checked:outline-sky-500 dark:border-zinc-700 dark:bg-zinc-900 dark:has-checked:border-sky-500 dark:has-checked:bg-sky-500/10"
                    >
                        <input
                            type="radio"
                            name="role"
                            value="employer"
                            class="absolute inset-0 appearance-none focus-visible:outline-2 focus-visible:rounded-lg focus-visible:outline-offset-4 focus-visible:outline-sky-500"
                            {{ old('role') === 'employer' ? 'checked' : '' }}
                            required
                        />

                        <div class="flex-1">
                            <span class="block text-sm font-medium text-zinc-900 dark:text-white">
                                {{ __('Employer') }}
                            </span>
                            <span class="mt-1 block text-sm text-zinc-600 dark:text-zinc-400">
                                {{ __('Post jobs for free and link to your application or job details.') }}
                            </span>
                        </div>

                        <svg
                            viewBox="0 0 20 20"
                            fill="currentColor"
                            aria-hidden="true"
                            class="invisible size-5 text-sky-600 group-has-checked:visible dark:text-sky-400"
                        >
                            <path
                                d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z"
                                clip-rule="evenodd"
                                fill-rule="evenodd"
                            />
                        </svg>
                    </label>

                    <label
                        class="group relative flex cursor-pointer rounded-lg border border-zinc-300 bg-white p-4 shadow-sm transition has-checked:border-sky-500 has-checked:bg-sky-50 has-checked:outline has-checked:outline-2 has-checked:-outline-offset-2 has-checked:outline-sky-500 dark:border-zinc-700 dark:bg-zinc-900 dark:has-checked:border-sky-500 dark:has-checked:bg-sky-500/10"
                    >
                        <input
                            type="radio"
                            name="role"
                            value="candidate"
                            class="absolute inset-0 appearance-none focus-visible:outline-2 focus-visible:rounded-lg focus-visible:outline-offset-4 focus-visible:outline-sky-500"
                            {{ old('role') === 'candidate' ? 'checked' : '' }}
                            required
                        />

                        <div class="flex-1">
                            <span class="block text-sm font-medium text-zinc-900 dark:text-white">
                                {{ __('Candidate') }}
                            </span>
                            <span class="mt-1 block text-sm text-zinc-600 dark:text-zinc-400">
                                {{ __('Find automotive jobs and apply on the employer’s site.') }}
                            </span>
                        </div>

                        <svg
                            viewBox="0 0 20 20"
                            fill="currentColor"
                            aria-hidden="true"
                            class="invisible size-5 text-sky-600 group-has-checked:visible dark:text-sky-400"
                        >
                            <path
                                d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z"
                                clip-rule="evenodd"
                                fill-rule="evenodd"
                            />
                        </svg>
                    </label>
                </div>

                @error('role')
                <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </fieldset>

            <flux:input
                name="name"
                :label="__('Name')"
                :value="old('name')"
                type="text"
                required
                autofocus
                autocomplete="name"
                :placeholder="__('Full name')"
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

        <div class="space-x-1 rtl:space-x-reverse text-center text-sm text-zinc-600 dark:text-zinc-400">
            <span>{{ __('Already have an account?') }}</span>
            <flux:link :href="route('login')" wire:navigate>{{ __('Log in') }}</flux:link>
        </div>
    </div>
</x-layouts::auth>
