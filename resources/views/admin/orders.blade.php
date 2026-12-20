<x-employer.layout title="Upgrade orders">
    <div class="em-heading">
        <div>
            <h1>Upgrade orders</h1>
            <p>Use the payment ID to check or refund payments in Stripe.</p>
        </div>
        @can('reports.view')
            <a class="em-btn" href="{{ route('admin.analytics.revenue') }}"><flux:icon.chart-bar class="size-4"/> Revenue</a>
        @endcan
    </div>
    <nav class="em-tabs" aria-label="Order filters">
        <a href="{{ route('admin.orders.index') }}" @if (! request()->boolean('review')) aria-current="page" @endif>All orders</a>
        <a href="{{ route('admin.orders.index', ['review' => 1]) }}" @if (request()->boolean('review')) aria-current="page" @endif>Needs review</a>
    </nav>
    <section class="em-card em-list">
        @forelse ($orders as $order)
            <div class="listing-line">
                <div class="em-main">
                    <strong>#{{ $order->id }} · {{ $order->type->label() }} · {{ $order->jobListing?->title ?? 'Removed listing' }}</strong>
                    <p>{{ $order->created_at->format('M j, Y · g:i A T') }} · {{ $order->user?->email ?? 'Deleted account' }}</p>
                    @if ($order->payment_id)<small>{{ $order->payment_id }}</small>@endif
                    @if ($order->review_reason)<div class="message error mt-2">{{ $order->review_reason }}</div>@endif
                    @if ($order->refunded_cents)<p>Refunded {{ '$'.number_format($order->refunded_cents / 100, 2) }}</p>@endif
                </div>
                <span class="em-badge">{{ $order->statusLabel() }}</span>
                <strong>{{ $order->amount() }}</strong>
            </div>
        @empty
            <div class="em-empty"><h2>No matching orders</h2></div>
        @endforelse
    </section>
    {{ $orders->links() }}
</x-employer.layout>
