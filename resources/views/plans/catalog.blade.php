<section x-data="{ annual: @js(! $admin && request()->query('interval', $billing->interval ?? 'month') === 'year') }">
    <div class="em-heading">
        <div>
            <h2>{{ $admin ? 'Plan catalog' : 'Compare plans' }}</h2>
            <p>All plans include unlimited free job postings, Quick Apply and the recruiting pipeline.</p>
        </div>
        <div class="plan-period" role="group" aria-label="Price period">
            <button type="button" @click="annual = false" :aria-pressed="String(!annual)">Monthly</button>
            <button type="button" @click="annual = true" :aria-pressed="String(annual)">Annual</button>
        </div>
    </div>
    <div class="plan-grid">
        @foreach ($plans as $plan)
            @php($current = ! $admin && $access?->plan->is($plan))
            <article id="plan-{{ $plan->id }}" @class(['em-card', 'is-current' => $current])>
                <div class="em-row justify-between">
                    <h2>{{ $plan->name }}</h2>
                    @if ($current)
                        <span class="plan-pill">Current plan</span>
                    @elseif (! $plan->available)
                        <span class="plan-pill">Hidden</span>
                    @elseif ($admin && $plan->is_free)
                        <span class="plan-pill">Default</span>
                    @endif
                </div>
                <div aria-live="polite">
                    <span x-show="!annual"><strong class="text-3xl">{{ $plan->price() }}</strong> / month</span>
                    <span x-cloak x-show="annual"><strong class="text-3xl">{{ $plan->price(true) }}</strong> / year</span>
                </div>
                <dl>
                    @foreach ($plan::LIMITS as $key => $label)
                        <div><dt>{{ $label }}</dt><dd>{{ number_format($plan->$key) }}</dd></div>
                    @endforeach
                </dl>
                <ul>
                    @foreach ($plan::FEATURES as $key => $label)
                        <li>
                            @if ($plan->$key)
                                <flux:icon.check class="size-4"/><span class="sr-only">Included</span>
                            @else
                                <flux:icon.minus class="size-4"/><span class="sr-only">Excluded</span>
                            @endif
                            {{ $label }}
                        </li>
                    @endforeach
                </ul>
                @if ($admin)
                    <a class="em-btn primary mt-auto" href="{{ route('admin.plans.edit', $plan) }}"><flux:icon.pencil-square class="size-4"/> Edit plan<span class="sr-only"> {{ $plan->name }}</span></a>
                @elseif (! $plan->is_free && $selling && ! $access->subscription && ! $billing)
                    <form class="mt-auto" method="post" action="{{ route('employer.billing.checkout', $company) }}"
                          data-confirm="Review your recurring subscription on Stripe Checkout."
                          :data-confirm="@js($company->name.' · '.$plan->name.' · ') + (annual ? @js($plan->price(true).' per year') : @js($plan->price().' per month')) + '. Renews automatically until canceled. Continue to Stripe Checkout?'">
                        @csrf
                        <input type="hidden" name="plan" value="{{ $plan->id }}">
                        <input type="hidden" name="revision" value="{{ $plan->revision }}">
                        <input type="hidden" name="interval" value="month" :value="annual ? 'year' : 'month'">
                        <button class="em-btn primary">
                            <flux:icon.credit-card class="size-4"/>
                            <span x-text="annual ? 'Subscribe annually' : 'Subscribe monthly'">Subscribe monthly</span>
                            <span class="sr-only"> {{ $plan->name }}</span>
                        </button>
                    </form>
                @elseif (! $plan->is_free && $selling && ! $access->subscription && $billing?->canChange())
                    <form class="mt-auto" method="post" action="{{ route('employer.billing.manage', [$company, $billing->reference, 'preview']) }}"
                          @if ($current) x-cloak x-show="annual !== @js($billing->interval === 'year')" @endif>
                        @csrf
                        <input type="hidden" name="plan" value="{{ $plan->id }}">
                        <input type="hidden" name="plan_revision" value="{{ $plan->revision }}">
                        <input type="hidden" name="revision" value="{{ $billing->revision }}">
                        <input type="hidden" name="interval" value="month" :value="annual ? 'year' : 'month'">
                        <button class="em-btn primary">
                            <flux:icon.arrows-right-left class="size-4"/>
                            Review {{ $current ? ($billing->interval === 'year' ? 'monthly billing' : 'annual billing') : $plan->name }}
                        </button>
                    </form>
                @endif
            </article>
        @endforeach
    </div>
    <p class="mt-4 text-sm">Prices are in USD. Promotion credits renew monthly, including on annual plans. Unused credits don’t roll over.</p>
</section>
