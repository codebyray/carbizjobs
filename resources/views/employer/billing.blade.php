@if ($billing)
    <section class="em-card em-fields">
        <div class="em-row">
            <flux:icon.credit-card class="size-5"/>
            <h2>{{ $billing->subscription_id ? 'Subscription billing' : 'Stripe checkout' }}</h2>
            @unless ($billing->live)
                <span class="plan-pill">Test mode</span>
            @endunless
        </div>
        @if (! $billing->subscription_id)
            <p>Checkout for {{ $billing->plan_name }} at {{ $billing->rate() }} is pending. It expires {{ $billing->checkout_expires_at->format('M j, Y · H:i T') }}. Check the status if you already paid.</p>
        @elseif ($billing->cancel_at)
            <p>Renewal is off. Your subscription ends {{ $billing->cancel_at->format('M j, Y · H:i T') }}.</p>
        @elseif ($billing->entitled())
            <p>Renews automatically on {{ $billing->paid_until->format('M j, Y') }} at {{ $billing->rate() }}. Cancel before renewal to move to Free at the end of the paid period.</p>
        @else
            <p>We haven’t confirmed payment for the current period. Review your payment method and invoices in Stripe. Your plan will update after payment is confirmed.</p>
        @endif
        @if ($manage)
            @php($url = fn ($action) => route('employer.billing.manage', [$company, $billing->reference, $action]))
            <div class="em-row">
                @if ($billing->subscription_id)
                    <form action="{{ $url('portal') }}" method="post">
                        @csrf
                        <button class="em-btn primary"><flux:icon.arrow-top-right-on-square class="size-4"/> Payment methods and invoices</button>
                    </form>
                    @if (! $billing->cancel_at)
                        <form action="{{ $url('cancel') }}" method="post" data-confirm="Stop automatic renewal for {{ $company->name }}? Access continues through the paid period.">
                            @csrf
                            <input type="hidden" name="revision" value="{{ $billing->revision }}">
                            <button class="em-btn danger">Cancel subscription</button>
                        </form>
                    @elseif ($selling && $billing->entitled())
                        <form action="{{ $url('resume') }}" method="post" data-confirm="Restart automatic renewal for {{ $company->name }} at {{ $billing->rate() }}?">
                            @csrf
                            <input type="hidden" name="revision" value="{{ $billing->revision }}">
                            <button class="em-btn success">Resume renewal</button>
                        </form>
                    @endif
                @else
                    @if ($selling && $billing->checkout_expires_at->isFuture())
                        <form action="{{ $url('continue') }}" method="post">
                            @csrf
                            <button class="em-btn primary">Continue checkout</button>
                        </form>
                    @endif
                    <form action="{{ $url('discard') }}" method="post" data-confirm="Close this unpaid checkout so you can choose another plan?">
                        @csrf
                        <button class="em-btn danger">Cancel checkout</button>
                    </form>
                @endif
                <form action="{{ $url('refresh') }}" method="post">
                    @csrf
                    <button class="em-btn"><flux:icon.arrow-path class="size-4"/> Check status</button>
                </form>
            </div>
        @else
            <p>Billing controls are unavailable. Contact support for help with this subscription.</p>
        @endif
    </section>
@elseif ($selling && ! $access->subscription)
    <div class="em-card plan-row">
        @unless (\App\Services\StripeCheckout::live())
            <span class="plan-pill">Stripe test mode</span>
        @endunless
        <p>Paid plans renew automatically until canceled. Review the price and billing period on Stripe Checkout before paying.</p>
    </div>
@elseif (! $access->subscription)
    <p class="mb-5">New subscriptions are currently unavailable for this company.</p>
@endif
@if ($history)
    <form method="post" class="mb-5" action="{{ route('employer.billing.manage', [$company, $history->reference, 'portal']) }}">
        @csrf
        <button class="em-btn"><flux:icon.document-text class="size-4"/> Previous invoices</button>
    </form>
@endif
