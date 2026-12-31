<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', ['useAppearance' => false])
    </head>
    <body class="auth-page antialiased">
        <x-environment-banner/>
        <aside class="auth-panel">
            <img class="auth-photo" loading="lazy" decoding="async" src="{{ asset('images/automotive.webp') }}" alt="">
            <a href="{{ route('home') }}" class="relative">
                <img src="{{ asset('images/logo_white.png') }}" alt="Car Business Jobs" width="250" height="36">
            </a>

            <div class="auth-intro">
                @if (request()->routeIs('register'))
                    <h2>Find a job.<br><span>Build a team.</span></h2>
                    <p>Choose Candidate to find automotive jobs or Employer to hire for your dealership or shop.</p>
                @elseif (request()->routeIs('password.request', 'password.reset'))
                    <h2>Get back into<br><span>your account.</span></h2>
                    <p>Use the most recent link in your inbox. Each reset link expires after {{ config('auth.passwords.users.expire') }} minutes.</p>
                @elseif (request()->routeIs('verification.notice'))
                    <h2>Check your<br><span>inbox.</span></h2>
                    <p>Open the link in your verification email to finish setting up your account.</p>
                @elseif (request()->routeIs('two-factor.login', 'password.confirm'))
                    <h2>Protect your<br><span>account.</span></h2>
                    <p>This extra check helps keep your account secure. Keep your password and verification codes private.</p>
                @else
                    <h2>Find your next<br><span>automotive job.</span></h2>
                    <p>Explore openings at dealerships and auto shops across the U.S. and apply directly with employers.</p>
                @endif
            </div>
        </aside>

        <main class="flex min-h-svh flex-col px-6 py-7 sm:px-12 lg:py-10">
            <div class="flex items-center justify-between">
                <a class="w-[min(55%,220px)] lg:hidden" href="{{ route('home') }}">
                    <img src="{{ asset('images/logo.png') }}" alt="Car Business Jobs" width="220" height="32">
                </a>
                <a href="{{ route('home') }}#jobs" class="ml-auto inline-flex items-center gap-2 text-sm font-semibold text-slate-600 hover:text-[#0676d7]">
                    <flux:icon.arrow-left class="size-4" /> {{ __('Back to jobs') }}
                </a>
            </div>
            <div class="auth-form mx-auto my-auto w-full max-w-[410px] py-9 lg:pb-16">
                {{ $slot }}
            </div>
        </main>
        @fluxScripts
    </body>
</html>
