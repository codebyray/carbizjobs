<section class="em-card em-fields">
    <div class="em-row">
        <x-employer.logo :company="$company"/>
        <div class="grow">
            <h2>{{ $company->name }}</h2>
            @if ($company->foundingMembership?->status === 'active')<x-founding-badge/>@endif
            <p>
                @if ($access->billing)
                    {{ $access->billing->plan_name }} · {{ $access->billing->rate() }} · {{ $access->billing->label() }}
                @elseif ($access->subscription)
                    @if ($access->subscription->ends_at && ! $access->subscription->ends_at->isStartOfDay())
                        Complimentary access ends {{ $access->subscription->ends_at->utc()->format('M j, Y · H:i') }} UTC. No automatic charges.
                    @else
                        Complimentary access {{ $access->subscription->ends_at ? 'through '.$access->subscription->lastAccessDay().' (UTC)' : 'with no expiration' }}. No automatic charges.
                    @endif
                @else
                    Free access with no recurring charges.
                @endif
            </p>
        </div>
        <span class="plan-pill">{{ $access->plan->name }} plan</span>
    </div>
    <hr>
    <div class="em-pair">
        @foreach (['monthly_contacts' => $access->contacts(), 'team_seats' => $access->seats()] as $key => $used)
            @php($limit = $access->plan->$key)
            <div>
                <div class="plan-measure">
                    <strong>{{ $access->plan::LIMITS[$key] }}</strong>
                    <span class="shrink-0">{{ number_format($used) }} of {{ number_format($limit) }}</span>
                </div>
                <div class="plan-meter" aria-hidden="true">
                    <span @class(['over-limit' => $access->enforced && $used > $limit]) style="width: {{ min(100, $used * 100 / max(1, $limit)) }}%"></span>
                </div>
                @if ($key === 'monthly_contacts')
                    <small>Resets {{ now('UTC')->startOfMonth()->addMonth()->format('M j, Y') }} at 00:00 UTC.</small>
                @else
                    <small>Includes pending invitations. The owner has a separate seat.</small>
                @endif
            </div>
        @endforeach
    </div>
    @unless ($access->enforced)
        <p class="text-sm">Plan limits are off for recruiting tools, contacts and seats. Monthly promotion credits still follow your plan.</p>
    @endunless
</section>
@include('plans.credits')
