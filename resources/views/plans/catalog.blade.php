<section x-data="{ annual: false }">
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
            <article @class(['em-card', 'is-current' => $current])>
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
                @endif
            </article>
        @endforeach
    </div>
    <p class="mt-4 text-sm">Prices are in USD. Subscription checkout, monthly promotion credits and advanced tools are coming soon.</p>
</section>
