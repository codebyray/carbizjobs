@php($waitlist = $register && \App\Models\PlatformSetting::registrationMode('employer') === 'invite')
<x-board.layout>
    <x-slot:head>
        <x-board.meta title="Employer plans and pricing" :canonical="route('pricing')"
            :description="'Post automotive jobs free for '.$days.' days. Compare company plans, candidate contacts and recruiting tools for your dealership or shop.'"/>
        <link rel="preload" href="{{ asset('images/automotive.webp') }}" as="image">
    </x-slot:head>

    <main class="hiring pricing" data-pricing-endpoint="{{ route('pricing.engagement') }}">
        <section class="board-hero" style="--hero-image: url('{{ asset('images/automotive.webp') }}')">
            <div class="board-wrap">
                <a href="{{ route('employers') }}"><flux:icon.arrow-left class="size-4"/> For employers</a>
                <h1>Employer plans &amp; pricing</h1>
                <p>Job listings are free for {{ $days }} days. Every plan includes Quick Apply, applicant tracking and interview scheduling.</p>
                @if ($hasPaid)
                    <fieldset class="pricing-period">
                        <legend class="sr-only">Billing period</legend>
                        <label><input class="sr-only" type="radio" name="interval" value="month" checked>Monthly</label>
                        <label><input class="sr-only" type="radio" name="interval" value="year">Annual</label>
                    </fieldset>
                @endif
            </div>
        </section>

        <section class="board-wrap pricing-options" aria-label="Company plans">
            <div class="pricing-grid">
                @foreach ($plans as $plan)
                    @php($credits = $plan->featured_credits + $plan->highlighted_credits + $plan->bump_credits)
                    <article @class(['pricing-card', 'pricing-free' => $plan->is_free])>
                        <h2>
                            <span><flux:icon :icon="$plan->is_free ? 'briefcase' : ($loop->last ? 'building-office-2' : 'users')" class="size-6"/></span>
                            {{ $plan->name }}
                        </h2>
                        <div class="pricing-rate" aria-live="polite" aria-atomic="true">
                            <div class="pricing-month">
                                <strong>{{ $plan->price() }}</strong> / month
                                <small>{{ $plan->is_free ? 'No credit card required' : 'Billed monthly per company' }}</small>
                            </div>
                            @if ($hasPaid)
                                <div class="pricing-year">
                                    <strong>{{ $plan->price(true) }}</strong> / year
                                    @if ($savings = $plan->annualSavings())
                                        <small class="pricing-savings">Save {{ $savings }} a year vs. monthly</small>
                                    @else
                                        <small>{{ $plan->is_free ? 'No credit card required' : 'Billed annually per company' }}</small>
                                    @endif
                                </div>
                            @endif
                        </div>
                        <ul>
                            <li><flux:icon.user-plus class="size-5"/> {{ number_format($plan->monthly_contacts) }} {{ Str::plural('candidate contact', $plan->monthly_contacts) }} per month</li>
                            <li><flux:icon.users class="size-5"/> {{ number_format($plan->team_seats) }} additional {{ Str::plural('team seat', $plan->team_seats) }}</li>
                            @if ($promotions)
                                <li><flux:icon.ticket class="size-5"/> {{ $credits ? number_format($credits).' monthly '.Str::plural('promotion credit', $credits) : 'No included promotion credits' }}</li>
                            @endif
                        </ul>
                        @if ($plan->is_free && $posting && ($register || $canPost))
                            <a data-pricing-action="free" class="board-button" href="{{ $register ? route($waitlist ? 'early-access' : 'register', ['role' => 'employer']) : route('employer.listings.create') }}">{{ $waitlist ? 'Join employer waitlist' : 'Post a job free' }} <flux:icon.arrow-right class="size-4"/></a>
                        @elseif ($canReview)
                            @foreach (['month', 'year'] as $interval)
                                <a data-pricing-action="{{ $plan->is_free ? 'free' : 'paid' }}" class="board-button pricing-{{ $interval }}" href="{{ route('employer.plan', ['interval' => $interval]) }}#plan-{{ $plan->id }}">Review {{ $plan->name }} <flux:icon.arrow-right class="size-4"/></a>
                            @endforeach
                        @elseif (! $plan->is_free && $selling && $register)
                            <a data-pricing-action="paid" class="board-button" href="{{ route($waitlist ? 'early-access' : 'register', ['role' => 'employer']) }}">{{ $waitlist ? 'Join employer waitlist' : 'Create employer account' }} <flux:icon.arrow-right class="size-4"/></a>
                        @else
                            <a data-pricing-action="compare" class="board-button" href="#compare">Compare features <flux:icon.arrow-down class="size-4"/></a>
                        @endif
                    </article>
                @endforeach
            </div>
            <div class="pricing-notes">
                @if ($hasPaid)
                    <p>Prices are in USD per company. Paid plans renew automatically until canceled.
                        @if (! $selling)
                            <strong>New subscriptions are currently paused.</strong>
                        @elseif ($register)
                            Start free and choose a plan after company approval.
                        @endif
                    </p>
                @endif
                @unless ($enforced)
                    <p>All plans currently have access to recruiting tools. Contact and seat limits are temporarily waived.</p>
                @endunless
                @unless ($posting)
                    <p>New job postings are temporarily paused.</p>
                @endunless
                @guest
                    @unless ($register)
                        <p>Employer registration is temporarily paused. <a href="{{ route('login') }}">Sign in to an existing account</a>.</p>
                    @endunless
                @else
                    @if (! $canReview && ! $canPost)
                        <p>Posting and plan management require an employer account. <a href="{{ route('employers') }}#account">How to get started</a></p>
                    @endif
                @endguest
                @if ($testMode && (($hasPaid && $selling) || $promotions))
                    <p>Checkout is in test mode. No real charges will be made.</p>
                @endif
            </div>
        </section>

        <section class="board-wrap hiring-section pricing-compare" id="compare">
            <h2>Compare {{ $enforced ? 'features' : 'standard plan features' }}</h2>
            <p>Each company gets an owner seat in addition to the team seats below.</p>
            <div class="pricing-scroll" role="region" tabindex="0" aria-label="Plan comparison">
                <table @if ($plans->count() > 3) style="min-width: {{ $plans->count() * 145 }}px" @endif>
                    <thead>
                        <tr>
                            <th scope="col">Recruiting tools</th>
                            @foreach ($plans as $plan)
                                <th scope="col">{{ $plan->name }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (['Job postings', 'Quick Apply', 'Hiring pipeline', 'Interview scheduling'] as $label)
                            <tr>
                                <th scope="row">{{ $label }}</th>
                                @foreach ($plans as $plan)
                                    <td><flux:icon.check class="size-5"/><span class="sr-only">Included</span></td>
                                @endforeach
                            </tr>
                        @endforeach
                        @foreach (['monthly_contacts' => 'Candidate contacts per month', 'team_seats' => 'Additional team seats'] as $key => $label)
                            <tr>
                                <th scope="row">{{ $label }}</th>
                                @foreach ($plans as $plan)
                                    <td>{{ number_format($plan->$key) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                        @foreach ($features as $key => $label)
                            <tr>
                                <th scope="row">{{ $label }}</th>
                                @foreach ($plans as $plan)
                                    <td>
                                        @if ($plan->$key)
                                            <flux:icon.check class="size-5"/><span class="sr-only">Included</span>
                                        @else
                                            <span aria-hidden="true">—</span><span class="sr-only">Not included</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                    @if ($promotions)
                        <tbody>
                            <tr><th class="pricing-group" colspan="{{ $plans->count() + 1 }}" scope="rowgroup">Monthly promotion credits</th></tr>
                            @foreach ($promotions as $type)
                                <tr>
                                    <th scope="row">{{ $type->label() }}</th>
                                    @foreach ($plans as $plan)
                                        <td>{{ number_format($plan->{$type->value.'_credits'}) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    @endif
                </table>
            </div>
        </section>

        @if ($promotions)
            <section class="hiring-steps">
                <div class="board-wrap hiring-section">
                    <h2>Promote a live job</h2>
                    <p>Use one matching credit per placement. @if ($checkout) You can also buy individual upgrades without a subscription. @else One-time purchases are currently paused. @endif</p>
                    <ol>
                        @foreach ($promotions as $type)
                            <li>
                                <flux:icon :icon="match ($type->value) { 'featured' => 'star', 'highlighted' => 'sun', 'bump' => 'arrow-up' }" class="size-6"/>
                                <h3>{{ $type->label() }} @if ($checkout && $type->cents() >= 50) · {{ $type->price() }} @endif</h3>
                                <p>{{ $type->description() }}</p>
                            </li>
                        @endforeach
                    </ol>
                    <a class="pricing-preview" href="{{ route('employers') }}#pricing">Preview listing upgrades <flux:icon.arrow-right class="size-4"/></a>
                </div>
            </section>
        @endif

        <section class="board-wrap hiring-section hiring-faq">
            <div>
                <h2>Pricing questions</h2>
                <a class="pricing-preview" href="{{ route('info.contact') }}">Contact support <flux:icon.arrow-right class="size-4"/></a>
            </div>
            <div>
                <details>
                    <summary>Do I need a subscription to post a job?</summary>
                    <p>No. Standard listings are free for {{ $days }} days from publication. Link to your own application or use Quick Apply to collect resumes here. You can submit the job again for free after it expires.</p>
                </details>
                @if ($hasPaid)
                    <details>
                        <summary>How do I choose a paid plan?</summary>
                        <p>Use an employer account to add your company. After approval, open Plan and usage, select the company and review the monthly or annual price before checkout. Each company has its own subscription.</p>
                    </details>
                    <details>
                        <summary>How does annual billing work?</summary>
                        <p>The annual price is charged once for the full year. Any savings shown compare that price with twelve monthly payments at the current rate. Monthly allowances still reset every month.</p>
                    </details>
                    <details>
                        <summary>Can I switch plans or billing periods?</summary>
                        <p>In Plan and usage, choose monthly or annual and review the new price. Upgrades and switches to annual billing take effect after payment. A lower tier or a move to monthly billing starts at renewal. You can undo a scheduled change before it starts.</p>
                    </details>
                    <details>
                        <summary>Can I cancel a subscription?</summary>
                        <p>Yes. In Plan and usage, select your company and choose Cancel subscription before renewal. Your paid features continue through the end of your paid term, then your company returns to Free.</p>
                    </details>
                @endif
                <details>
                    <summary>What counts as a candidate contact?</summary>
                    <p>Each new introduction you send to a candidate counts once for your company. Replies in the same conversation don’t use more contacts. The monthly count resets on the first day of the month at 00:00 UTC.</p>
                </details>
                @if ($promotions)
                    <details>
                        <summary>Do unused promotion credits roll over?</summary>
                        <p>No. Each type of credit resets on the first day of the month at 00:00 UTC, including on annual plans. Apply a credit to an eligible live job with enough time left for the placement. Promotions don’t extend the listing.</p>
                    </details>
                @endif
            </div>
        </section>
    </main>
</x-board.layout>
