@php
    use App\Enums\PromotionType;
    use App\Models\JobListing;
    use App\Models\PlatformSetting;
    use App\Models\SubscriptionPlan;
    use App\Services\StripeBilling;
    use App\Services\StripeCheckout;

    $days = JobListing::termDays();
    $founding = PlatformSetting::option('founding_applications') ? \App\Services\FoundingProgram::overview() : null;
    $waitlist = auth()->guest() && PlatformSetting::registrationMode('employer') === 'invite';
    $registrationPaused = auth()->guest() && ! PlatformSetting::option('employer_registration');
    $paused = ! PlatformSetting::option('posting') || $registrationPaused;
    $postingUrl = auth()->guest()
        ? route($waitlist ? 'early-access' : 'register', ['role' => 'employer'])
        : (auth()->user()->can(['employer-portal', 'jobs.own.create']) ? route('employer.listings.create') : null);
    $upgrades = PlatformSetting::option('paid_upgrades');
    $paidPlan = StripeBilling::selling() ? SubscriptionPlan::catalog()->where('is_free', false)->first() : null;
@endphp
<x-board.layout>
    <x-slot:head>
        <x-board.meta title="Post an automotive job for free" :canonical="route('employers')"
            :description="'Hire technicians, service advisors and sales staff across the US. Post free for '.$days.' days, review Quick Apply applications and schedule interviews.'"/>
        <link rel="preload" href="{{ asset('images/automotive.webp') }}" as="image">
    </x-slot:head>

    <main class="hiring account-landing">
        <section class="board-hero" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
            <div class="board-wrap">
                <div class="overview-label"><flux:icon.briefcase class="size-5"/> Free employer account</div>
                <h1>Hire for your dealership <span>or repair shop.</span></h1>
                <p>Post as many standard jobs as you need, free for {{ $days }} days each. Collect resumes with Quick Apply or link to your application or job details page.</p>
                <div class="hiring-actions">
                    @if ($paused)
                        <p>{{ $registrationPaused ? 'Employer registration is temporarily paused.' : 'New job postings are temporarily paused.' }}</p>
                    @elseif ($postingUrl)
                        <a class="board-button" href="{{ $postingUrl }}">{{ $waitlist ? 'Join employer waitlist' : 'Post a Job Free' }} <flux:icon.arrow-right class="size-5"/></a>
                    @else
                        <a class="board-button" href="#account">How to post <flux:icon.arrow-down class="size-4"/></a>
                    @endif
                    <a class="board-button hiring-secondary" href="{{ route('pricing') }}">Compare plans</a>
                </div>
                <ul class="hiring-benefits">
                    <li><flux:icon.check-circle class="size-4"/> No subscription required</li>
                    <li><flux:icon.check-circle class="size-4"/> No credit card required</li>
                </ul>
            </div>
        </section>

        @if (($founding['open'] ?? false) && (! auth()->check() || auth()->user()->can(['employer-portal', 'company.own.view'])))
            <section class="hiring-team">
                <div class="board-wrap">
                    <div>
                        <x-founding-badge/>
                        <h2 class="mt-3">Help launch Car Business Jobs</h2>
                        <p>Approved employers on Free can apply for 90 days of Pro with monthly promotion credits. Keep your badge when you return to Free. No automatic billing.</p>
                    </div>
                    <div>
                        <p><strong>{{ $founding['remaining'] }} of {{ $founding['limit'] }} places available</strong></p>
                        @auth
                            <a class="board-button" href="{{ route('employer.companies.index') }}">Apply from Companies <flux:icon.arrow-right class="size-4"/></a>
                        @else
                            <a class="board-button" href="{{ route('login') }}">Sign in to apply <flux:icon.arrow-right class="size-4"/></a>
                        @endauth
                    </div>
                </div>
            </section>
        @endif

        <x-board.hiring-tour :directory="PlatformSetting::option('candidate_directory')"/>

        <section class="board-wrap hiring-section">
            <h2>From your first job post to day one</h2>
            <p>Free accounts include job posting, Quick Apply, applicant tracking, interview scheduling and hiring events.</p>
            <ul class="overview-tools">
                <li><flux:icon.document-duplicate/><h3>Post across locations</h3><p>Save a job template, reuse screening questions and post to multiple locations. Import openings by CSV or keep them current with an approved feed.</p></li>
                <li><flux:icon.building-storefront/><h3>Build a career page</h3><p>Show candidates your shop, team and benefits. Embed live openings on your website and accept general applications between openings.</p><a class="hiring-help" href="{{ route('companies.index') }}">See companies hiring →</a></li>
                <li><flux:icon.megaphone/><h3>Promote a hiring event</h3><p>Create flyers and QR codes for an open house. Manage RSVPs, interview slots, walk-ins and follow-ups from the event desk.</p><a class="hiring-help" href="{{ route('events.index') }}">Browse hiring events →</a></li>
                <li><flux:icon.user-group/><h3>Build a talent pool</h3><p>Keep in touch with people who opt in to your talent community.@if (PlatformSetting::option('candidate_directory')) Find candidates by specialty and invite them to apply for a specific opening.@endif</p></li>
                <li><flux:icon.scale/><h3>Compare finalists</h3><p>Compare up to four applicants for the same job. Review qualifications, screening answers and interview scorecards before making an offer.</p></li>
                <li><flux:icon.clipboard-document-check/><h3>Get ready for day one</h3><p>Send an offer, share arrival instructions and assign onboarding tasks. Confirm the start with your new hire.</p></li>
            </ul>
        </section>

        <section class="hiring-team">
            <div class="board-wrap">
                <div>
                    <h2><flux:icon.user-group class="size-6"/> Hire as a team</h2>
                    <p>Invite a service manager to review your pipeline or let a recruiter add team notes. Compare plans for hiring team seats, monthly candidate contacts and advanced analytics that show which channels lead to hires.</p>
                </div>
                <div>
                    @if ($paidPlan)
                        <p>Paid plans start at <strong>{{ $paidPlan->price() }} per month</strong> per company.</p>
                    @endif
                    <a class="board-button" href="{{ route('pricing') }}">Compare plans <flux:icon.arrow-right class="size-4"/></a>
                </div>
            </div>
        </section>

        @if ($upgrades)
        <section class="board-wrap hiring-section" id="pricing">
            <h2>Give your job more visibility</h2>
            <p>Compare upgrades for a live listing. Select an option to preview how it appears in search results.</p>
            <fieldset class="hiring-compare">
                <legend class="sr-only">Preview a listing option</legend>
                <div class="hiring-options">
                    <label>
                        <input type="radio" name="placement" value="standard" checked>
                        <flux:icon.briefcase class="size-5"/>
                        <span>Standard <small>{{ $days }} days</small></span>
                        <strong>Free</strong>
                    </label>
                    @foreach (PromotionType::cases() as $type)
                        <label>
                            <input type="radio" name="placement" value="{{ $type->value }}">
                            <flux:icon :icon="match ($type) {
                                PromotionType::Highlighted => 'sun',
                                PromotionType::Featured => 'star',
                                PromotionType::Bump => 'arrow-up',
                            }" class="size-5"/>
                            <span>{{ $type->label() }} <small>{{ $type->days() ? $type->days().' days' : 'Newest first' }}</small></span>
                            <strong>{{ $type->cents() >= 50 ? $type->price() : 'Unavailable' }}</strong>
                        </label>
                    @endforeach
                </div>

                <div class="hiring-preview">
                    <div class="hiring-preview-label">Example listing</div>
                    <div class="hiring-preview-board" aria-hidden="true">
                        <div class="hiring-feature-title"><flux:icon.star class="size-4" variant="solid"/> Featured jobs</div>
                        <div class="hiring-results-title">Direct listings <span>Newest first</span></div>
                        <div class="hiring-neighbor">Service Advisor <span>Denver, CO</span></div>
                        <div class="job-card hiring-example">
                            <img src="{{ asset('images/demo/cbj-example-summit-motor-group.svg') }}" alt="" height="46" width="46">
                            <div>
                                <strong>Automotive Technician</strong>
                                <div class="company-name">Summit Motor Group <span class="paid-label">Promoted</span></div>
                            </div>
                            <div class="job-place"><flux:icon.map-pin/> Denver, CO</div>
                            <div class="job-meta"><span>Full Time</span><span class="job-pay">$32 – $48 / hr</span></div>
                        </div>
                    </div>
                    <div class="hiring-caption" aria-live="polite" aria-atomic="true">
                        <p class="sample-standard">Your job appears in matching direct listings, above jobs from partner sites.</p>
                        @foreach (PromotionType::cases() as $type)
                            <p class="sample-{{ $type->value }}">{{ $type->description() }}</p>
                        @endforeach
                    </div>
                </div>
            </fieldset>
            <div class="hiring-terms">
                <p>Use a matching plan credit or pay once in USD. Promotions don’t extend your {{ $days }}-day listing or renew automatically.</p>
                @if (! StripeCheckout::enabled())
                    <p>Paid upgrades are currently unavailable.</p>
                @elseif (! StripeCheckout::live())
                    <p>Checkout is in test mode. No real charges will be made.</p>
                @endif
            </div>
        </section>

        @endif
        <section class="hiring-steps">
            <div class="board-wrap hiring-section">
                <h2>How to post a job</h2>
                <ol>
                    <li>
                        <flux:icon.building-office class="size-6"/>
                        <h3>Set up your company</h3>
                        <p>Verify your employer email and add your dealership or shop. You can start drafting a job while we review your company.</p>
                    </li>
                    <li>
                        <flux:icon.link class="size-6"/>
                        <h3>Add your opening</h3>
                        <p>Enter the role, location and pay. Choose Quick Apply or add your application link, then preview and submit the listing.</p>
                    </li>
                    <li>
                        <flux:icon.chart-bar class="size-6"/>
                        <h3>Review your applicants</h3>
                        <p>Track interest from your dashboard. For Quick Apply listings, review resumes and invite candidates to interview.</p>
                    </li>
                </ol>
            </div>
        </section>

        <section class="board-wrap hiring-section hiring-faq" id="faq">
            <div>
                <h2>Frequently asked questions</h2>
                <a class="hiring-help" href="{{ route('help.index') }}">Visit the Help Center <flux:icon.arrow-right class="size-4"/></a>
            </div>
            <div>
                <details>
                    <summary>Do I need a credit card to post?</summary>
                    <p>No. A standard listing is free for {{ $days }} days. You can hire without a subscription.@if ($upgrades) Paid placements are optional.@endif</p>
                </details>
                <details>
                    <summary>Can I post an apprenticeship for free?</summary>
                    <p>Yes. Choose Apprenticeship or Trainee under Training program when posting a job. Include starting pay, program length and advancement opportunities. In Automotive details, enter zero years if no experience is required and select the training benefits you offer.</p>
                    <a class="hiring-help" href="{{ route('apprenticeships.index') }}">Browse training jobs →</a>
                </details>
                <details>
                    <summary>When does my listing go live?</summary>
                    <p>{{ PlatformSetting::option('review_jobs') ? 'We review your company first, then each job individually.' : 'Approved companies can publish new jobs immediately.' }} Your {{ $days }} days start on publication. If we request changes, you can edit and resubmit from your dashboard.</p>
                </details>
                <details>
                    <summary>Where do candidates apply?</summary>
                    <p>Choose a public link to your application or job details page, or accept applications on Car Business Jobs. With Quick Apply, you can ask up to three job-related questions and review answers and resumes in your dashboard.</p>
                </details>
                <details>
                    <summary>Can I keep my company name confidential?</summary>
                    <p>Yes. Select the confidential option to hide your name and logo on the board and exclude the job from your public company profile. Check the listing text and destination link for identifying details.</p>
                </details>
                @if ($upgrades)
                <details>
                    <summary>How do upgrades work?</summary>
                    <p>Open a published listing in your employer dashboard to see available upgrades. If your company has a matching promotion credit, you can use it at no extra charge. Credits reset on the first of each month at 00:00 UTC. Timed placements need enough time left to run in full. A highlighted job can be bumped. A featured job can’t be highlighted or bumped. You can bump the same job once every 24 hours.</p>
                </details>
                @endif
                <details>
                    <summary>Can I close or renew my job?</summary>
                    <p>Close a filled job anytime. After a listing expires, you can resubmit it for another free {{ $days }} days. @if ($upgrades) Paid upgrades don’t carry over. @endif</p>
                </details>
            </div>
        </section>
        <section class="hiring-start" id="account">
            <div class="board-wrap">
                @if ($paused)
                    <div>
                        <h2>{{ $registrationPaused ? 'Employer registration is paused' : 'Job posting is paused' }}</h2>
                        @guest
                            <p>Already have an employer account? <a href="{{ route('login') }}">Sign in</a></p>
                        @endguest
                    </div>
                    <a class="board-button" href="{{ route('info.contact') }}">Contact support</a>
                @elseif ($postingUrl)
                    <div>
                        <h2>Ready to start hiring for free?</h2>
                        @guest
                            <p>Already have an employer account? <a href="{{ route('login') }}">Sign in</a></p>
                        @else
                            <p><a href="{{ route('employer.listings.index') }}">Manage your listings</a> or start a new one.</p>
                        @endguest
                    </div>
                    <a class="board-button" href="{{ $postingUrl }}">{{ $waitlist ? 'Join employer waitlist' : 'Post a Job Free' }} <flux:icon.arrow-right class="size-5"/></a>
                @else
                    <div>
                        <h2>Posting requires an employer account</h2>
                        <p>Your current account can’t post jobs. Sign out, then sign in or register as an employer.</p>
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="board-button">Sign out</button>
                    </form>
                @endif
            </div>
        </section>
    </main>
</x-board.layout>
