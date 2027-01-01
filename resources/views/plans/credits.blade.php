@php
    $balances = $access->promotionCredits();
    $rewards = $access->referralCredits();
    $uses = $access->creditHistory();
    $owner = request()->routeIs('employer.plan');
    $seeJobs = auth()->user()->can($owner ? 'jobs.own.view' : 'jobs.view');
@endphp
<section id="promotion-credits" class="em-card em-fields">
    <div class="em-row justify-between">
        <h2>Monthly promotion credits</h2>
        <span class="plan-pill">{{ $access->month->format('F Y') }}</span>
    </div>
    <div class="credit-balances">
        @foreach (\App\Enums\PromotionType::cases() as $type)
            @php($balance = $balances[$type->value])
            <div>
                <div class="plan-measure">
                    <strong class="em-row">
                        <flux:icon :icon="match($type->value) { 'highlighted' => 'sun', 'featured' => 'star', default => 'arrow-up' }" class="size-4"/>
                        {{ $type->label() }}
                    </strong>
                    <strong>{{ $balance['remaining'] }} left</strong>
                </div>
                <div class="plan-meter" aria-hidden="true">
                    <span style="width: {{ 100 * $balance['remaining'] / max(1, $balance['limit']) }}%"></span>
                </div>
                <small>{{ $balance['used'] }} used · {{ $balance['limit'] }} per month</small>
            </div>
        @endforeach
    </div>
    <p class="text-sm">Resets {{ $access->month->addMonth()->format('M j, Y') }} at 00:00 UTC. Unused credits expire. Changing plans keeps this month’s usage.</p>
    @if ($rewards->isNotEmpty())
        <h3>Referral credits</h3>
        @foreach ($rewards as $items)
            <p>{{ $items->count() }} {{ $items->first()->reward_type->label() }} · Next expiry {{ $items->first()->expires_at->format('M j, Y · H:i') }} UTC</p>
        @endforeach
        <p class="text-sm">These are separate from your monthly allowance. Choose “Use referral credit” on a live listing.</p>
    @endif
    @if (! \App\Models\PlatformSetting::option('paid_upgrades'))
        <p class="text-sm">Listing promotions are currently paused.</p>
    @elseif ($owner && $seeJobs && $company->status === \App\Enums\EmployerStatus::Active && auth()->user()->can(['subscription.own.update', 'jobs.own.update']))
        @if ($rewards->isNotEmpty() || array_sum(array_column($balances, 'remaining')))
            <div class="em-row justify-between">
                <p class="text-sm">Open a live listing and choose a credit under Promote this job.</p>
                <a class="em-btn compact primary" href="{{ route('employer.listings.index', ['status' => 'live', 'q' => $company->name]) }}">View listings <flux:icon.arrow-right class="size-4"/></a>
            </div>
        @elseif (! array_sum(array_column($balances, 'limit')))
            <p class="text-sm">This plan has no included credits. One-time upgrades are available separately.</p>
        @endif
    @endif
    @if ($uses->total())
        <details class="credit-history" @if (request()->has('credits')) open @endif>
            <summary>Credit history ({{ $uses->total() }})</summary>
            @foreach ($uses as $use)
                <div class="plan-row">
                    <div class="grow min-w-0">
                        @if ($owner && $seeJobs && $use->jobListing?->employer_id === $company->id)
                            <a class="em-link" href="{{ route('employer.listings.show', $use->job_listing_id) }}#upgrades">{{ $use->credit_title }}</a>
                        @elseif ($seeJobs)
                            <strong>{{ $use->credit_title }}</strong>
                        @else
                            <strong>Listing promotion</strong>
                        @endif
                        <small>{{ $use->created_at->utc()->format('M j, Y · H:i') }} UTC · {{ $use->credit_plan }}</small>
                    </div>
                    <span>{{ $use->type->label() }} · 1 credit</span>
                    <span class="plan-pill">
                        @if (! $use->duration_days)
                            Bumped
                        @elseif (! $use->promotion || $use->promotion->revoked_at || $use->promotion->ends_at->isPast())
                            Ended
                        @else
                            Ends {{ $use->promotion->ends_at->format('M j, Y') }}
                        @endif
                    </span>
                </div>
            @endforeach
            {{ $uses->links() }}
        </details>
    @else
        <p class="text-sm">No promotion credits used yet.</p>
    @endif
</section>
