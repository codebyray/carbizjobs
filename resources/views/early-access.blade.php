@php
    $waiting = $modes->filter(fn ($mode) => $mode === 'invite')->keys();
    $selected = old('role', request('role'));
@endphp
<x-board.layout>
    <x-slot:head>
        <x-board.meta title="Early access" description="Join the Car Business Jobs waitlist for candidates and employers." :canonical="route('early-access')" :indexable="false"/>
    </x-slot:head>
    <main class="company-directory">
        <section class="board-hero" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
            <div class="board-wrap">
                <h1>Early access</h1>
                <p>Find your next automotive role or hire for your team.</p>
            </div>
        </section>
        <div class="board-wrap company-results grid items-start gap-6 lg:grid-cols-[2fr_1fr]">
            <section class="grid gap-5 rounded-2xl border border-slate-200 bg-white p-6 md:p-9">
                @error('invitation')
                    <p role="alert" class="font-semibold text-red-700">{{ $message }}</p>
                @enderror
                @if ($waiting->isNotEmpty())
                    <h2 class="text-2xl font-bold">Join the waitlist</h2>
                    <p class="text-slate-600">Choose your account type. We’ll review your request and email you an invitation if approved.</p>
                    @if (session(\App\Services\ReferralProgram::SESSION) && \App\Models\PlatformSetting::option('referrals'))
                        <p class="text-sm">We’ll keep your referral with your waitlist request. You can opt out when you register.</p>
                    @endif
                    <form method="POST" action="{{ route('early-access.store') }}" class="grid gap-5">
                        @csrf
                        <fieldset class="flex flex-wrap gap-3">
                            <legend class="sr-only">Account type</legend>
                            @foreach ($waiting as $role)
                                <label class="flex flex-1 basis-52 cursor-pointer items-start gap-3 rounded-xl border border-slate-300 p-4 has-checked:border-blue-600 has-checked:bg-sky-50">
                                    <input type="radio" class="mt-1 size-4 accent-blue-600" name="role" value="{{ $role }}" required @checked($waiting->count() === 1 || $selected === $role)>
                                    <span><strong class="block">{{ ucfirst($role) }}</strong>
                                        <span class="text-sm text-slate-600">{{ $role === 'candidate' ? 'Find jobs and track applications' : 'Post jobs and manage applicants' }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </fieldset>
                        @error('role') <p role="alert" class="text-sm text-red-700">{{ $message }}</p> @enderror
                        <label class="grid gap-2 font-semibold">Email address
                            <input name="email" type="email" class="rounded-lg border border-slate-300 p-3 font-normal" placeholder="name@example.com" autocomplete="email" required maxlength="255" value="{{ old('email') }}">
                        </label>
                        @error('email') <p role="alert" class="text-sm text-red-700">{{ $message }}</p> @enderror
                        <p class="text-sm text-slate-600">We’ll use your email to manage early access. <a class="font-semibold text-blue-700 underline" href="{{ route('info.privacy') }}">Privacy policy</a></p>
                        <button type="submit" class="board-button justify-self-start"><flux:icon.envelope class="size-5"/> Request an invitation</button>
                    </form>
                @else
                    <h2 class="text-2xl font-bold">{{ $modes->contains('open') ? 'Registration is open' : 'Registration is temporarily paused' }}</h2>
                @endif
                @foreach ($modes as $role => $mode)
                    @if ($mode === 'open')
                        <a class="font-semibold text-blue-700" href="{{ route('register', ['role' => $role]) }}">Create {{ $role === 'employer' ? 'an employer' : 'a candidate' }} account →</a>
                    @elseif ($mode === 'paused')
                        <p class="text-slate-600">{{ ucfirst($role) }} registration is paused.</p>
                    @endif
                @endforeach
            </section>
            <aside class="grid gap-3 rounded-2xl bg-[#08182f] p-7 text-white">
                <flux:icon.envelope class="size-7 text-sky-300"/>
                <h2 class="text-xl font-bold">Already invited?</h2>
                <p class="leading-7 text-slate-200">Open your invitation link to create your account. If it came by email, use the address where you received it.</p>
                <a class="font-semibold text-sky-300" href="{{ route('login') }}">Sign in to an existing account →</a>
                <a class="font-semibold text-sky-300" href="{{ route('info.contact') }}">Contact support →</a>
            </aside>
        </div>
    </main>
</x-board.layout>
