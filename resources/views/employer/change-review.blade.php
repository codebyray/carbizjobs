<section id="change-review" class="em-card em-fields scroll-mt-24" aria-labelledby="review-heading">
    <div class="em-row">
        <flux:icon.arrows-right-left class="size-5"/>
        <h2 id="review-heading">Review plan change for {{ $company->name }}</h2>
        @unless ($billing->live)
            <span class="plan-pill">Test mode</span>
        @endunless
    </div>
    <dl class="grid gap-4 sm:grid-cols-3">
        <div>
            <dt>Current plan</dt>
            <dd class="font-bold">{{ $billing->plan_name }} · {{ $billing->rate() }}</dd>
        </div>
        <div>
            <dt>New plan</dt>
            <dd class="font-bold">{{ $quote['name'] }} · {{ \App\Models\SubscriptionPlan::usd($quote['cents']) }} / {{ $quote['interval'] }}</dd>
        </div>
        <div>
            <dt>Due today</dt>
            <dd class="text-xl font-bold">{{ \App\Models\SubscriptionPlan::usd($quote['due']) }} USD</dd>
        </div>
    </dl>
    @if ($quote['deferred'])
        <p>Your current benefits continue until {{ $billing->paid_until->format('M j, Y · H:i T') }}. The new rate and limits start at renewal. You can undo this change before then.</p>
    @else
        <p>Stripe’s preview includes credit for unused time. Your new benefits start after payment.
            @if ($quote['interval'] === $billing->interval)
                Your next renewal is {{ $billing->paid_until->format('M j, Y') }}.
            @else
                Your annual term begins with this switch.
            @endif
        </p>
    @endif
    <p>Plans renew automatically until canceled. Usage already counted this month carries over. This preview expires in five minutes.</p>
    <form class="em-row" action="{{ route('employer.billing.manage', [$company, $billing->reference, 'change']) }}" method="post"
          data-confirm="{{ $quote['deferred'] ? 'Schedule this change for renewal?' : 'Change plans and authorize Stripe to charge '.\App\Models\SubscriptionPlan::usd($quote['due']).' today?' }}">
        @csrf
        <input type="hidden" name="revision" value="{{ $quote['revision'] }}">
        <input type="hidden" name="quote" value="{{ $quote['id'] }}">
        <button class="em-btn primary">{{ $quote['deferred'] ? 'Schedule plan change' : 'Confirm and switch' }}</button>
        <a class="em-btn" href="{{ route('employer.plan', ['company' => $company->id]) }}">Keep current plan</a>
    </form>
</section>
