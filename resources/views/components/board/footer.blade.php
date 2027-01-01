@props(['boardQuery' => []])
<footer class="board-footer">
    <div class="board-wrap">
        <div class="grid w-full gap-8 sm:grid-cols-2 lg:grid-cols-[1.4fr_1fr_1fr_1fr]">
            <div>
                <a href="{{ route('home') }}"><img src="{{ asset('images/logo_white.png') }}" width="210" height="30" loading="lazy" decoding="async" alt="Car Business Jobs"></a>
                <p class="mt-4 text-slate-400">© {{ now()->year }} Car Business Jobs</p>
            </div>
            <nav class="grid content-start justify-items-start gap-3" aria-label="Explore">
                <strong class="text-white">Explore</strong>
                <a href="{{ App\Support\JobSearch::url($boardQuery) }}">Find jobs</a>
                <a href="{{ route('jobs.locations') }}">Jobs by location</a>
                <a href="{{ route('careers.index') }}">Career paths</a>
                <a href="{{ route('training.index') }}">Training &amp; education</a>
                <a href="{{ route('salaries.index') }}">Salary guide</a>
                <a href="{{ route('companies.index') }}">Companies</a>
                <a href="{{ route('events.index') }}">Hiring events</a>
                @if (\App\Models\PlatformSetting::option('candidate_directory'))
                    <a href="{{ route('candidates.index') }}">Candidates</a>
                @endif
                <a href="{{ route('employers') }}">For employers</a>
                <a href="{{ route('pricing') }}">Employer pricing</a>
                @guest
                    @php($modes = \App\Models\PlatformSetting::registrationModes())
                    @if (in_array('invite', $modes, true))
                        <a href="{{ route('early-access') }}">Join the waitlist</a>
                    @endif
                    @if (in_array('open', $modes, true))
                        <a href="{{ route('register', request()->routeIs('employers', 'pricing') && $modes['employer'] === 'open' ? ['role' => 'employer'] : []) }}">Create account</a>
                    @endif
                @endguest
            </nav>
            <nav class="grid content-start justify-items-start gap-3" aria-label="Support">
                <strong class="text-white">Support</strong>
                <a href="{{ route('info.about') }}">About us</a>
                <a href="{{ route('info.contact') }}">Contact us</a>
                <a href="{{ route('help.index') }}">Help Center</a>
                <a href="{{ route('features.index') }}">Feature requests</a>
                <button type="button" data-feedback-open class="feedback-trigger" aria-haspopup="dialog">
                    <flux:icon.chat-bubble-left-ellipsis class="size-4"/> Feedback
                </button>
                <a href="{{ route('safety') }}">Trust &amp; Safety</a>
                <a href="{{ route('info.accessibility') }}">Accessibility</a>
            </nav>
            <nav class="grid content-start justify-items-start gap-3" aria-label="Policies">
                <strong class="text-white">Policies</strong>
                @foreach (array_keys(\App\Support\PublicInformation::POLICIES) as $slug)
                    <a href="{{ route('info.'.$slug) }}">{{ config('information.'.$slug.'.title') }}</a>
                @endforeach
            </nav>
        </div>
    </div>
</footer>
