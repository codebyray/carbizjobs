<x-employer.layout title="Upgrade order">
    <div class="em-editor">
        <a class="em-link" href="{{ route('employer.orders.index') }}">← Upgrade orders</a>
        <div class="em-heading">
            <h1>Order #{{ $order->id }}</h1>
            <span class="em-badge">{{ $order->statusLabel() }}</span>
        </div>
        <section class="em-card em-fields">
            <div>
                <h2>{{ $order->type->label() }} · {{ $order->amount() }}</h2>
                <p>{{ $order->jobListing?->title ?? 'Removed listing' }}</p>
                <small>Created {{ $order->created_at->format('M j, Y · g:i A T') }}</small>
            </div>
            @if ($order->refunded_cents)
                <p>Refunded {{ '$'.number_format($order->refunded_cents / 100, 2) }} USD</p>
            @endif
            @if ($order->review_reason)
                <p>Payment received. Your upgrade couldn’t be applied and has been flagged for review. Please don’t pay again.</p>
            @elseif ($order->promotion && ! $order->refunded_at)
                @if ($order->promotion->revoked_at)
                    <p>This promotion ended early.</p>
                @elseif (! $order->duration_days)
                    <p>Bumped {{ $order->promotion->starts_at->format('M j, Y · g:i A T') }}</p>
                @else
                    <p>Promotion period from {{ $order->promotion->starts_at->format('M j, Y · g:i A T') }} to {{ $order->promotion->ends_at->format('M j, Y · g:i A T') }}.</p>
                @endif
            @elseif ($order->statusLabel() === 'Awaiting payment')
                <p>If you’ve paid, refresh to check confirmation. Otherwise you can resume or cancel this checkout before {{ $order->checkout_expires_at->format('g:i A T') }}.</p>
                <div class="em-row">
                    @if ($order->jobListing && auth()->user()->can('promote', $order->jobListing) && $order->listing_published_at->eq($order->jobListing->published_at))
                        <form method="POST" action="{{ route('employer.orders.checkout', [$order->jobListing, $order->type->value]) }}">
                            @csrf
                            <button class="em-btn primary">Resume checkout</button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('employer.orders.cancel', $order->reference) }}">
                        @csrf
                        <button class="em-btn">Cancel checkout</button>
                    </form>
                </div>
            @endif
        </section>
        @if ($report)
            @include('employer.orders.performance', $report)
        @endif
        @if ($order->jobListing && auth()->user()->can('view', $order->jobListing))
            <a class="em-link" href="{{ route('employer.listings.show', $order->jobListing) }}#upgrades">View listing →</a>
        @endif
    </div>
</x-employer.layout>
