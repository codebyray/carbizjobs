@props(['intent'])
@php($providers = array_filter(\App\Enums\SocialProvider::cases(), fn ($provider) => $provider->canStart($intent)))
@if ($providers)
    <div class="space-y-3">
        <p class="text-sm font-semibold text-slate-700" id="social-heading">{{ $intent === 'register' ? 'Sign up with' : 'Sign in with' }}</p>
        <div class="flex flex-wrap gap-2" role="group" aria-labelledby="social-heading">
            @foreach ($providers as $provider)
                <form class="flex-[1_0_105px]" method="post" action="{{ route('social.start', [$provider, $intent]) }}">
                    @csrf
                    @if ($intent === 'register' && in_array(request('role'), ['candidate', 'employer'], true))
                        <input type="hidden" name="role" value="{{ request('role') }}">
                    @endif
                    <button type="submit" @class([
                        'flex min-h-[46px] w-full cursor-pointer items-center justify-center gap-2 rounded-[9px] px-2 text-sm font-semibold transition hover:brightness-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sky-600',
                        'bg-slate-100 text-slate-900' => $provider->value === 'google',
                        'bg-[#0a66c2] text-white' => $provider->value === 'linkedin',
                        'bg-[#1261ce] text-white' => $provider->value === 'facebook',
                    ])>
                        <svg class="size-[18px] shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                            @switch($provider->value)
                                @case('google')
                                    <path fill="#4285f4" d="M22.6 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.93a5.08 5.08 0 0 1-2.2 3.34v2.76h3.56c2.08-1.92 3.31-4.75 3.31-8.11Z"/>
                                    <path fill="#34a853" d="M12 23c2.97 0 5.46-.98 7.29-2.64l-3.56-2.76c-.98.66-2.24 1.05-3.73 1.05a6.61 6.61 0 0 1-6.2-4.56H2.12v2.84A11 11 0 0 0 12 23Z"/>
                                    <path fill="#fbbc05" d="M5.8 14.09a6.6 6.6 0 0 1 0-4.18V7.07H2.12a11 11 0 0 0 0 9.86Z"/>
                                    <path fill="#ea4335" d="M12 5.35c1.62 0 3.07.56 4.21 1.65l3.15-3.15A10.55 10.55 0 0 0 12 1a11 11 0 0 0-9.88 6.07L5.8 9.91A6.61 6.61 0 0 1 12 5.35Z"/>
                                    @break
                                @case('linkedin')
                                    <circle cx="4" cy="4" r="2.35"/>
                                    <path d="M2 8h4v14H2zm7 0h4v2c1-1.5 2.4-2.4 4.3-2.4 3.8 0 5 2.4 5 6.1V22H18v-7.4c0-1.7-.3-3.2-2.25-3.2S13.3 13 13.3 14.6V22H9Z"/>
                                    @break
                                @case('facebook')
                                    <path d="M14 23V13h3.4l.6-4h-4V6.5c0-1.2.5-1.8 2-1.8h2V1.2C17.4 1.1 16.2 1 15 1c-3.3 0-5.4 2-5.4 5.5V9H6v4h3.6v10Z"/>
                            @endswitch
                        </svg>
                        {{ $provider->label() }}@if (!$provider->available($intent)) (staff only)@endif
                    </button>
                </form>
            @endforeach
        </div>
        <div class="flex items-center gap-3 text-xs text-slate-500">
            <span class="h-px flex-1 bg-slate-200"></span>or continue with email<span class="h-px flex-1 bg-slate-200"></span>
        </div>
    </div>
@endif
