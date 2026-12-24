@php
    use App\Enums\PromotionType;
    use App\Models\JobListing;
    use App\Services\StripeCheckout;

    $days = JobListing::termDays();
    $postingUrl = auth()->guest()
        ? route('register', ['role' => 'employer'])
        : (auth()->user()->can(['employer-portal', 'jobs.own.create']) ? route('employer.listings.create') : null);
    $paused = ! \App\Models\PlatformSetting::option('posting') || (auth()->guest() && ! \App\Models\PlatformSetting::option('employer_registration'));
    $upgrades = \App\Models\PlatformSetting::option('paid_upgrades');
@endphp
<x-board.layout>
    <x-slot:head>
        <x-board.meta title="Post an automotive job for free" :canonical="route('employers')"
            :description="'Hire technicians, service advisors, sales staff and more across the US. Post for '.$days.' days free and link directly to your application or job details page.'"/>
        <link rel="preload" href="{{ asset('images/automotive.webp') }}" as="image">
    </x-slot:head>

    <main class="hiring">
        <section class="board-hero" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
            <div class="board-wrap">
                <h1>Hire automotive talent.<span>Post for free.</span></h1>
                <p>Reach technicians, service advisors and sales teams across the US. List your job for {{ $days }} days and accept applications here or link to your application or job details page.</p>
                <div class="hiring-actions">
                    @if ($paused)
                        <p>New postings or registrations are temporarily paused.</p>
                    @elseif ($postingUrl)
                        <a class="board-button" href="{{ $postingUrl }}">Post a Job Free <flux:icon.arrow-right class="size-5"/></a>
                    @else
                        <a class="board-button" href="#account">How to post <flux:icon.arrow-down class="size-5"/></a>
                    @endif
                    <a href="{{ route('pricing') }}">Compare plans <flux:icon.arrow-right class="size-4"/></a>
                    @if ($upgrades) <a href="#pricing">Compare upgrades <flux:icon.arrow-down class="size-4"/></a> @endif
                </div>
            </div>
        </section>

        @if ($upgrades)
        <section class="board-wrap hiring-section" id="pricing">
            <h2>Listing options</h2>
            <p>Preview each option below. You can upgrade a free listing once it goes live.</p>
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
                <p>Upgrades are one-time payments in USD. They don’t extend your {{ $days }}-day listing or renew automatically.</p>
                @if (! StripeCheckout::enabled())
                    <p>Paid upgrades are currently unavailable. You can still post for free.</p>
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
                        <p>Enter the role, location and pay. Link to the specific job on your site, preview the listing and submit it.</p>
                    </li>
                    <li>
                        <flux:icon.chart-bar class="size-6"/>
                        <h3>Track candidate interest</h3>
                        <p>Once published, check your dashboard for unique viewers, saves and clicks. Applications go through your own hiring process.</p>
                    </li>
                </ol>
            </div>
        </section>

        <section class="board-wrap hiring-section hiring-faq" id="faq">
            <h2>Frequently asked questions</h2>
            <div>
                <details>
                    <summary>Do I need a credit card to post?</summary>
                    <p>No. A standard listing is free for {{ $days }} days. @if ($upgrades) One-time upgrades and recruiting plans are optional. @endif</p>
                </details>
                <details>
                    <summary>When does my listing go live?</summary>
                    <p>{{ \App\Models\PlatformSetting::option('review_jobs') ? 'We review your company first, then each job individually.' : 'Approved companies can publish new jobs immediately.' }} Your {{ $days }} days start on publication. If we request changes, you can edit and resubmit from your dashboard.</p>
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
                    <p>Close a filled job anytime to end the listing and its upgrades. After a listing expires, you can resubmit it for another free {{ $days }} days. Paid upgrades don’t carry over.</p>
                </details>
            </div>
        </section>
        <section class="hiring-start" id="account">
            <div class="board-wrap">
                @if ($paused)
                        <p>New postings or registrations are temporarily paused.</p>
                    @elseif ($postingUrl)
                    <div>
                        <h2>Ready to hire?</h2>
                        @guest
                            <p>Already have an employer account? <a href="{{ route('login') }}">Sign in</a></p>
                        @else
                            <p><a href="{{ route('dashboard') }}">Manage your listings</a> or start a new one.</p>
                        @endguest
                    </div>
                    <a class="board-button" href="{{ $postingUrl }}">Post a Job Free <flux:icon.arrow-right class="size-5"/></a>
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
