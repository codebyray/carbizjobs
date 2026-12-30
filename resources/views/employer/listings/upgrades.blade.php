@if ($pending || $offers || $active->isNotEmpty())
    <section id="upgrades" class="mt-9">
        <div class="em-heading">
            <h2>Promote this job</h2>
            <div class="em-row">
                @if (auth()->user()->can(['company.own.view','subscription.own.view']))
                    <a class="em-link" href="{{ route('employer.plan', ['company' => $listing->employer_id, 'credits' => 1]) }}#promotion-credits">Credit history →</a>
                @endif
                <a class="em-link" href="{{ route('employer.orders.index') }}">Order history →</a>
            </div>
        </div>
        @foreach ($active->unique('order.type.value') as $promotion)
            <div class="message success">
                <flux:icon.check-circle class="size-5 shrink-0"/>
                @if ($promotion->order->type === \App\Enums\PromotionType::Bump)
                    Bumped {{ $promotion->starts_at->diffForHumans() }}
                @else
                    {{ $promotion->order->type->label() }} until {{ $promotion->ends_at->format('M j, Y · g:i A T') }}
                @endif
                @if ($promotion->order->credit_month) · {{ $promotion->order->referral_id ? 'Referral credit' : 'Plan credit' }} @endif
            </div>
        @endforeach
        @if ($pending)
            <div class="em-card em-fields">
                <strong>{{ $pending->type->label() }} · {{ $pending->amount() }}</strong>
                <p>Checkout started. Check your order to confirm payment, resume checkout or cancel.</p>
                <a class="em-btn primary" href="{{ route('employer.orders.show', $pending->reference) }}">Check order →</a>
            </div>
        @elseif ($offers)
            <p>Your listing stays free. Promotions end when you close the job and don’t extend its expiration date.</p>
            @if (\App\Services\StripeCheckout::enabled() && ! \App\Services\StripeCheckout::live())
                <div class="em-kicker mt-4">Stripe test mode · No real charges</div>
            @endif
            @php($rewards = $access?->referralCredits())
            <div class="upgrade-options">
                @foreach ($offers as [$type, $reason, $placementIssue])
                    @php($credit = $credits[$type->value] ?? null)
                    @php($reward = $rewards?->get($type->value)?->first())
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
                        <div class="text-3xl font-bold">
                            @if (($reward || ($credit['remaining'] ?? 0)) && ! $placementIssue)
                                1 credit @unless ($reason)<span class="text-base font-medium">or {{ $type->price() }}</span>@endunless
                            @else
                                {{ $type->price() }}
                            @endif
                        </div>
                        <p>{{ $type->description() }}</p>
                        <div class="grid gap-3">
                            @if ($credit && ($credit['limit'] || $credit['used']))
                                <strong class="text-sm">{{ $credit['remaining'] }} {{ Str::plural('credit', $credit['remaining']) }} left this month</strong>
                            @endif
                            @if ($placementIssue)
                                <small>{{ $placementIssue }}</small>
                            @else
                                @if ($reward)
                                    <small>Referral credit expires {{ $reward->expires_at->format('M j, Y · H:i') }} UTC</small>
                                @endif
                                @foreach (array_filter(['referral' => $reward, 'plan' => $credit['remaining'] ?? 0]) as $source => $available)
                                    <form method="POST" action="{{ route('employer.orders.redeem', [$listing, $type->value]) }}"
                                        data-confirm="Use one {{ $type->label() }} {{ $source }} credit from {{ $listing->employer->name }} for “{{ $listing->title }}”{{ $type->days() ? ' for '.$type->days().' days' : ' now' }}? No charge. Closing the listing won’t restore this credit.">
                                        @csrf
                                        <input type="hidden" name="company" value="{{ $listing->employer_id }}">
                                        <input type="hidden" name="month" value="{{ $access->month->format('Y-m') }}">
                                        @if ($source === 'referral')
                                            <input type="hidden" name="referral" value="{{ $reward->id }}">
                                        @else
                                            <input type="hidden" name="number" value="{{ $credit['used'] + 1 }}">
                                        @endif
                                        <input type="hidden" name="published" value="{{ $listing->published_at->timestamp }}">
                                        <input type="hidden" name="days" value="{{ $type->days() }}">
                                        <button class="em-btn primary" aria-label="Use one {{ $type->label() }} {{ $source }} credit">
                                            <flux:icon.ticket class="size-4"/> {{ $source === 'referral' ? 'Use referral credit' : 'Use 1 credit' }}
                                        </button>
                                    </form>
                                @endforeach
                                @if (! $reason)
                                    <form method="POST" action="{{ route('employer.orders.checkout', [$listing, $type->value]) }}">
                                        @csrf
                                        <button @class(['em-btn', 'primary' => ! $reward && empty($credit['remaining'])]) aria-label="Buy {{ $type->label() }} for {{ $type->price() }}">
                                            Pay {{ $type->price() }} <flux:icon.arrow-right class="size-4"/>
                                        </button>
                                    </form>
                                @elseif (! $reward && empty($credit['remaining']))
                                    <small>{{ $reason }}</small>
                                @endif
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
@endif
