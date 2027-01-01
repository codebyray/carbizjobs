@props(['boardQuery' => []])
<footer class="board-footer">
    <div class="board-wrap">
        @if (\App\Services\Newsletter::showSignup())
            <section class="footer-newsletter" aria-labelledby="newsletter-title" wire:ignore>
                <div class="footer-intro">
                    <div class="footer-envelope"><flux:icon.envelope class="size-6"/></div>
                    <div>
                        <h2 id="newsletter-title">Get the Car Business Jobs newsletter</h2>
                        <p>Career tips, hiring events and automotive news. Unsubscribe anytime.</p>
                    </div>
                </div>
                <form method="POST" action="{{ route('newsletter.store') }}" data-newsletter>
                    @csrf
                    <label for="newsletter-email" class="sr-only">Newsletter email address</label>
                    <input id="newsletter-email" type="email" name="newsletter_email" required maxlength="255"
                        placeholder="Your email address" autocomplete="email" inputmode="email">
                    <button type="submit">Subscribe <flux:icon.arrow-right class="size-4"/></button>
                </form>
            </section>
        @endif
        <div class="footer-links">
            <div class="footer-brand">
                <a href="{{ route('home') }}"><img src="{{ asset('images/logo_white.png') }}" width="210" height="30" loading="lazy" decoding="async" alt="Car Business Jobs"></a>
                <p>Connecting automotive professionals with employers across the U.S.</p>
                @guest
                    <x-board.signup-link class="footer-signup"/>
                @endguest
            </div>
            <nav aria-label="Job search">
                <strong>Job search</strong>
                <a href="{{ App\Support\JobSearch::url($boardQuery) }}">Find jobs</a>
                <a href="{{ route('jobs.locations') }}">Jobs by location</a>
                <a href="{{ route('companies.index') }}">Companies</a>
                <a href="{{ route('events.index') }}">Hiring events</a>
                <a href="{{ route('for-candidates') }}">For Candidates</a>
            </nav>
            <nav aria-label="Career resources">
                <strong>Career resources</strong>
                <a href="{{ route('careers.index') }}">Career paths</a>
                <a href="{{ route('salaries.index') }}">Salary guide</a>
                <a href="{{ route('apprenticeships.index') }}">Apprenticeships &amp; trainee jobs</a>
                <a href="{{ route('training.index') }}">Training &amp; education</a>
                <a href="{{ route('schools.index') }}">School directory</a>
            </nav>
            <nav aria-label="Employers">
                <strong>Employers</strong>
                <a href="{{ route('employers') }}">For Employers</a>
                @if (\App\Models\PlatformSetting::option('candidate_directory'))
                    <a href="{{ route('candidates.index') }}">Candidates</a>
                @endif
                <a href="{{ route('pricing') }}">Employer pricing</a>
                <a href="{{ route('info.posting-guidelines') }}">Job posting guidelines</a>
                <a href="{{ route('info.refund-policy') }}">Refund policy</a>
            </nav>
            <nav aria-label="Support">
                <strong>Support</strong>
                <a href="{{ route('help.index') }}">Help Center</a>
                <a href="{{ route('info.contact') }}">Contact us</a>
                <a href="{{ route('features.index') }}">Feature requests</a>
                <a href="{{ route('safety') }}">Trust &amp; Safety</a>
                <a href="{{ route('info.about') }}">About us</a>
                <button type="button" data-feedback-open class="feedback-trigger" aria-haspopup="dialog">
                    <flux:icon.chat-bubble-left-ellipsis class="size-4"/> Feedback
                </button>
            </nav>
        </div>
        <div class="footer-base">
            <p>© {{ now()->year }} Car Business Jobs</p>
            <nav aria-label="Policies">
                <a href="{{ route('info.privacy') }}">Privacy policy</a>
                <a href="{{ route('info.terms') }}">Terms of service</a>
                <a href="{{ route('info.accessibility') }}">Accessibility</a>
            </nav>
            <p>Developed &amp; maintained by: <a class="footer-credit" href="https://codebyray.com/" target="_blank" rel="noopener noreferrer">CodebyRay</a></p>
        </div>
    </div>
</footer>
