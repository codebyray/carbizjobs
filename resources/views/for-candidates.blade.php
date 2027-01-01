@php
    use App\Models\PlatformSetting;

    $mode = PlatformSetting::registrationMode('candidate');
    [$url, $action] = match (true) {
        auth()->user()?->can('candidate-portal') => [route('dashboard'), 'Open my dashboard'],
        auth()->check() => [null, null],
        $mode === 'open' => [route('register', ['role' => 'candidate']), 'Create free account'],
        $mode === 'invite' => [route('early-access', ['role' => 'candidate']), 'Join candidate waitlist'],
        default => [null, null],
    };
@endphp
<x-board.layout>
    <x-slot:head>
        <x-board.meta title="Free candidate accounts for automotive jobs" :canonical="route('for-candidates')"
            description="Save automotive jobs, get alerts, apply with a resume and track interviews and offers. Create your free Car Business Jobs candidate account."/>
        <link rel="preload" href="{{ asset('images/automotive.webp') }}" as="image">
    </x-slot:head>

    <main class="hiring account-landing">
        <section class="board-hero" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
            <div class="board-wrap">
                <div class="overview-label"><flux:icon.user-circle class="size-5"/> Free candidate account</div>
                <h1>Your automotive <span>job search, organized.</span></h1>
                <p>Save openings at dealerships and repair shops, get alerts when a good match comes up and keep track of every application.</p>
                <div class="hiring-actions">
                    @if ($url)
                        <a class="board-button" href="{{ $url }}">{{ $action }} <flux:icon.arrow-right class="size-4"/></a>
                    @elseif (auth()->guest())
                        <p>Candidate registration is temporarily paused.</p>
                    @endif
                    <a class="board-button hiring-secondary" href="{{ route('jobs.index') }}">Browse jobs</a>
                </div>
                <ul class="hiring-benefits">
                    <li><flux:icon.check-circle class="size-4"/> No credit card required</li>
                    <li><flux:icon.check-circle class="size-4"/> Private profile by default</li>
                </ul>
            </div>
        </section>

        <section class="hiring-tour" aria-labelledby="workspace-title">
            <div class="board-wrap hiring-section">
                <h2 id="workspace-title">See what needs your attention</h2>
                <p>Try this example to see how a free account helps you stay on top of your search.</p>
                @php
                    $preview = [
                        'matches' => ['bell', 'Job alerts', 'Service jobs near Denver', 'Within 25 miles · Weekly alert', [
                            ['Automotive technician', 'Summit Motor Group · Denver, CO', '$28–$36/hr'],
                            ['Service technician', 'Front Range Auto · Aurora, CO', '$30–$38/hr'],
                        ], 'Save a search by role, location and pay. Get new matches by email and follow companies you like.'],
                        'applications' => ['clipboard-document-list', 'Applications', 'My applications', 'Two active applications', [
                            ['Automotive technician', 'Summit Motor Group · Quick Apply', 'In review'],
                            ['Service technician', 'Front Range Auto · Applied on company site', 'Applied'],
                        ], 'See updates from Quick Apply employers. Add jobs you applied to elsewhere and keep your own notes and follow-up dates.'],
                        'interviews' => ['calendar-days', 'Interviews', 'My interviews', 'All times shown in Mountain Time', [
                            ['Shop interview', 'Summit Motor Group · Tuesday at 10 AM', 'Confirmed'],
                            ['Video interview', 'Front Range Auto · Thursday afternoon', 'Pick a time'],
                        ], 'Share your availability, choose from times an employer offers and request a new time if your plans change.'],
                        'offers' => ['scale', 'Job offers', 'Compare offers', 'Private comparison', [
                            ['Summit Motor Group', 'Monday to Friday · 15-minute commute', '$32/hr'],
                            ['Front Range Auto', 'Tuesday to Saturday · 35-minute commute', '$35/hr'],
                        ], 'Compare pay, schedules and commute side by side. Your comparison stays private, and your decision is yours to share.'],
                    ];
                @endphp
                <div class="tour-layout candidate-preview">
                    <fieldset>
                        <legend class="sr-only">Preview a candidate tool</legend>
                        @foreach ($preview as $key => [$icon, $label])
                            <label>
                                <input class="sr-only" type="radio" name="preview" value="{{ $key }}" aria-controls="preview-{{ $key }}" @checked($loop->first)>
                                <flux:icon :icon="$icon" class="size-5"/> {{ $label }} <flux:icon.chevron-right class="size-4"/>
                            </label>
                        @endforeach
                    </fieldset>
                    <div class="tour-window" aria-live="polite" aria-atomic="true">
                        @foreach ($preview as $key => [$icon, $label, $title, $subtitle, $rows, $detail])
                            <section id="preview-{{ $key }}" aria-label="{{ $label }}">
                                <div class="tour-job">
                                    <flux:icon :icon="$icon" class="size-6"/>
                                    <div><strong>{{ $title }}</strong><small>{{ $subtitle }}</small></div>
                                    <span>Example</span>
                                </div>
                                <ul>
                                    @foreach ($rows as [$role, $summary, $status])
                                        <li><div><strong>{{ $role }}</strong><small>{{ $summary }}</small></div><span>{{ $status }}</span></li>
                                    @endforeach
                                </ul>
                                <p>{{ $detail }}</p>
                            </section>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>

        <section class="board-wrap hiring-section">
            <h2>What comes with your free account</h2>
            <ul class="overview-tools">
                <li><flux:icon.document-text/><h3>Apply with a saved resume</h3><p>Choose a resume or write a short experience summary for Quick Apply jobs. Review what you’ll share before sending.</p></li>
                <li><flux:icon.identification/><h3>Build a professional profile</h3><p>Show your specialties, employer endorsements, credentials and before-and-after project photos. Share private references with individual employers you choose. Choose whether your profile stays private, is visible to approved employers or is public.</p></li>
                <li><flux:icon.sparkles/><h3>Find jobs that fit</h3><p>See recommended openings based on your preferences and skills. Compare jobs side by side before you apply.</p><a class="hiring-help" href="{{ route('careers.index') }}">Explore career paths →</a></li>
                <li><flux:icon.academic-cap/><h3>Plan your next certification</h3><p>Track your credentials, check which skills a role calls for and find training to fill the gaps.</p><a class="hiring-help" href="{{ route('training.index') }}">Find training →</a> <a class="hiring-help" href="{{ route('apprenticeships.index') }}">Explore apprenticeships →</a></li>
                <li><flux:icon.calendar-days/><h3>Meet local employers</h3><p>RSVP to hiring events, join a waitlist or reserve an interview slot when the host offers one.</p><a class="hiring-help" href="{{ route('events.index') }}">Explore hiring events →</a></li>
                <li><flux:icon.briefcase/><h3>Prepare for your first day</h3><p>When an employer onboards you here, check your start date, arrival instructions and outstanding tasks in one place.</p></li>
            </ul>
        </section>

        <section class="hiring-steps">
            <div class="board-wrap hiring-section hiring-faq">
                <div>
                    <h2>Before you sign up</h2>
                    <a class="hiring-help" href="{{ route('help.index') }}">Visit the Help Center <flux:icon.arrow-right class="size-4"/></a>
                </div>
                <div>
                    <details open><summary>Does it cost anything to apply?</summary><p>Car Business Jobs is free for candidates. You can browse jobs and <a class="hiring-resource" href="{{ route('salaries.index') }}">explore salaries</a> without an account. A free account lets you save jobs, set alerts and use Quick Apply.</p></details>
                    <details><summary>Can I build a profile without work experience?</summary><p>Yes. Add your training program, practical skills and certifications in progress. Choose internships, apprenticeships or entry-level jobs and share when you can start. You can keep your school name private.</p></details>
                    <details><summary>Can my current employer see my job search?</summary><p>Saved jobs, private notes and offer comparisons stay private. Employers receive the information you submit to them. Your profile starts private, and you decide whether to make it visible to other employers.</p></details>
                    <details><summary>Does creating a profile publish my resume?</summary><p>No. Your resume library is private. You choose which resume, if any, to include with each application. Search engine visibility for a public profile is a separate choice.</p></details>
                    <details><summary>Can I apply on a company’s website?</summary><p>Yes. Some jobs take you to the employer’s site for details or to apply. You can track those applications yourself in your workspace.</p></details>
                </div>
            </div>
        </section>
        <section class="hiring-start">
            <div class="board-wrap">
                <div>
                    <h2>{{ auth()->guest() && $mode !== 'paused' ? 'Candidate registration is free' : 'Explore automotive openings' }}</h2>
                    @guest
                        <p>Already have an account? <a href="{{ route('login') }}">Sign in</a></p>
                    @else
                        <p>Find your next role at a dealership or repair shop.</p>
                    @endguest
                </div>
                <a class="board-button" href="{{ $url ?? route('jobs.index') }}">{{ $action ?? 'Browse jobs' }} <flux:icon.arrow-right class="size-4"/></a>
            </div>
        </section>
    </main>
</x-board.layout>
