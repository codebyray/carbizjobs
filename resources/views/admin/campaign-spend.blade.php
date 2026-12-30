<section id="spend" class="portal-section mb-5">
    <header class="portal-section-title">
        <h2><flux:icon.banknotes class="size-5"/> Daily campaign spend</h2>
        <a href="{{ route('admin.analytics.growth', ['days' => $days]) }}">Growth analytics <flux:icon.arrow-right class="size-4"/></a>
    </header>
    @if ($manage)
        <form class="em-fields items-end sm:grid-cols-[1fr_1fr_auto]" method="post" action="{{ route('admin.analytics.campaigns.spend', $campaign) }}"
            data-confirm="Save the total USD spend for this campaign and date? This replaces any previous entry for the day.">
            @csrf @method('PUT')
            <input type="hidden" name="days" value="{{ $days }}">
            <label>Date (UTC)<input type="date" name="day" required min="{{ $start->toDateString() }}" max="{{ $end->toDateString() }}" value="{{ old('day', $end->toDateString()) }}"></label>
            <label>Daily total (USD)<input type="number" name="amount" required min="0" max="9999999.99" step="0.01" placeholder="0.00" value="{{ old('amount') }}"></label>
            <button class="em-btn primary">Save spend</button>
        </form>
        <p class="subscription-note">Enter the full amount across all links for the day. Enter zero for a known free day. Leave unknown dates unrecorded.</p>
    @endif
    @if ($spend->isEmpty())
        <p class="subscription-note">No spend recorded for this period.</p>
    @else
        <details>
            <summary class="cursor-pointer px-5 pb-4 text-sm font-semibold">{{ $spend->count() }} {{ Str::plural('day', $spend->count()) }} recorded · ${{ number_format($spend->sum('amount_cents') / 100, 2) }}</summary>
            @foreach ($spend as $day => $cents)
                <div class="billing-row">
                    <time datetime="{{ $day }}">{{ $day }}</time>
                    <strong class="mr-auto">${{ number_format($cents / 100, 2) }}</strong>
                    @if ($manage)
                        <form method="post" action="{{ route('admin.analytics.campaigns.spend', $campaign) }}"
                            data-confirm="Remove the spend entry for {{ $day }}? Visits on that date will no longer count toward acquisition costs.">
                            @csrf @method('PUT')
                            <input type="hidden" name="days" value="{{ $days }}">
                            <input type="hidden" name="day" value="{{ $day }}">
                            <input type="hidden" name="remove" value="1">
                            <button class="em-btn danger compact">Remove</button>
                        </form>
                    @endif
                </div>
            @endforeach
        </details>
    @endif
</section>
