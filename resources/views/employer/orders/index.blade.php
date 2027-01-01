<x-employer.layout title="Upgrade orders">
    <div class="em-heading">
        <div>
            <h1>Upgrade orders</h1>
            <p>{{ $reports ? ($listing?->title ?? $company?->name ?? 'All listings').' · Select a promotion to compare visibility and outbound clicks.' : 'View one-time purchases and check pending payments.' }}</p>
        </div>
        @can('jobs.own.view')
            <nav class="analytics-period" aria-label="Upgrade history">
                <a href="{{ route('employer.orders.index') }}" @if (!$reports) aria-current="page" @endif>All orders</a>
                <a href="{{ route('employer.orders.index', ['reports' => 1]) }}" @if ($reports) aria-current="page" @endif>Upgrade reports</a>
            </nav>
        @endcan
    </div>
    @if ($listing || $company)
        <a class="em-link mb-4 inline-block" href="{{ route('employer.orders.index', ['reports' => 1]) }}">← Reports for all listings</a>
    @endif
    <section class="em-card em-list">
        @forelse ($orders as $order)
            <a href="{{ route('employer.orders.show', $order->reference) }}{{ $reports ? '#performance' : '' }}" class="listing-line">
                <div class="em-main">
                    <strong>{{ $order->type->label() }} · {{ $order->jobListing?->title ?? 'Removed listing' }}</strong>
                    <p>{{ ($order->promotion?->starts_at ?? $order->created_at)->format('M j, Y') }} · Order #{{ $order->id }}</p>
                    @if ($order->paid_at && $order->promotion && $order->jobListing && auth()->user()->can('view', $order->jobListing))
                        <small class="report-link">View performance →</small>
                    @endif
                </div>
                <span class="em-badge">{{ $order->statusLabel() }}</span>
                <strong>{{ $order->amount() }}</strong>
                <flux:icon.chevron-right class="size-4"/>
            </a>
        @empty
            <div class="em-empty">
                <flux:icon.credit-card class="size-8"/>
                <h2>{{ $reports ? 'No upgrade reports yet' : 'No orders yet' }}</h2>
                <p>Open a published job to highlight it, feature it or give it a one-time bump.</p>
                <a class="em-link" href="{{ route('employer.listings.index') }}">View job listings →</a>
            </div>
        @endforelse
    </section>
    {{ $orders->links() }}
</x-employer.layout>
