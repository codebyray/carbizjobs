<x-employer.layout title="Upgrade orders">
    <div class="em-heading"><div>
        <div class="em-kicker">Employer dashboard</div>
        <h1>Upgrade orders</h1>
        <p>View one-time purchases and check pending payments.</p>
    </div></div>
    <section class="em-card em-list">
        @forelse ($orders as $order)
            <a href="{{ route('employer.orders.show', $order->reference) }}" class="listing-line">
                <div class="em-main">
                    <strong>{{ $order->type->label() }} · {{ $order->jobListing?->title ?? 'Removed listing' }}</strong>
                    <p>{{ $order->created_at->format('M j, Y') }} · Order #{{ $order->id }}</p>
                </div>
                <span class="em-badge">{{ $order->statusLabel() }}</span>
                <strong>{{ $order->amount() }}</strong>
                <flux:icon.chevron-right class="size-4"/>
            </a>
        @empty
            <div class="em-empty">
                <flux:icon.credit-card class="size-8"/>
                <h2>No orders yet</h2>
                <p>Open a published job to highlight it, feature it or give it a one-time bump.</p>
                <a class="em-link" href="{{ route('dashboard') }}">View job listings →</a>
            </div>
        @endforelse
    </section>
    {{ $orders->links() }}
</x-employer.layout>
