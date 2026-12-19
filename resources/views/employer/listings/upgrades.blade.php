@if ($pending || $offers || $active->isNotEmpty())
    <section id="upgrades" class="mt-9">
        <div class="em-heading">
            <h2>Promote this job</h2>
            <a class="em-link" href="{{ route('employer.orders.index') }}">Order history →</a>
        </div>
        @foreach ($active->unique('order.type.value') as $promotion)
            <div class="message success">
                <flux:icon.check-circle class="size-5 shrink-0"/>
                @if ($promotion->order->type === \App\Enums\PromotionType::Bump)
                    Bumped {{ $promotion->starts_at->diffForHumans() }}
                @else
                    {{ $promotion->order->type->label() }} until {{ $promotion->ends_at->format('M j, Y · g:i A T') }}
                @endif
            </div>
        @endforeach
        @if ($pending)
            <div class="em-card em-fields">
                <strong>{{ $pending->type->label() }} · {{ $pending->amount() }}</strong>
                <p>Checkout started. Check your order to confirm payment, resume checkout or cancel.</p>
                <a class="em-btn primary" href="{{ route('employer.orders.show', $pending->reference) }}">Check order →</a>
            </div>
        @elseif ($offers)
            <p>Your listing stays free. Optional upgrades are one-time payments in USD and don’t extend the listing. Closing the job ends its upgrades.</p>
            @if (\App\Services\StripeCheckout::enabled() && ! \App\Services\StripeCheckout::live())
                <div class="em-kicker mt-4">Stripe test mode · No real charges</div>
            @endif
            <div class="upgrade-options">
                @foreach ($offers as [$type, $reason])
                    <div class="em-card upgrade-option upgrade-{{ $type->value }}">
                        <div class="em-row">
                            @switch($type)
                                @case(\App\Enums\PromotionType::Highlighted)
                                    <flux:icon.sun class="size-5"/>
                                    @break
                                @case(\App\Enums\PromotionType::Featured)
                                    <flux:icon.star class="size-5"/>
                                    @break
                                @default
                                    <flux:icon.arrow-up class="size-5"/>
                            @endswitch
                            <strong>{{ $type->label() }}</strong>
                        </div>
                        <div class="text-3xl font-bold">{{ '$'.number_format($type->cents() / 100, $type->cents() % 100 ? 2 : 0) }}</div>
                        <p>{{ $type->description() }}</p>
                        @if ($reason)
                            <small>{{ $reason }}</small>
                        @else
                            <form method="POST" action="{{ route('employer.orders.checkout', [$listing, $type->value]) }}">
                                @csrf
                                <button class="em-btn primary" aria-label="Buy {{ $type->label() }} for {{ '$'.($type->cents() / 100) }}">Checkout <flux:icon.arrow-right class="size-4"/></button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </section>
@endif
