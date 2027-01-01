@php($external = !$listing->acceptsOnSite() || $listing->clicks_count)
<section class="portal-section listing-performance">
    <header class="portal-section-title">
        <h2><flux:icon.chart-bar class="size-5"/> Lifetime performance</h2>
        <div class="em-row">
            <a class="em-link" href="{{ route('employer.orders.index', ['reports' => 1, 'listing' => $listing->id]) }}">Upgrade reports →</a>
            <a class="em-link" href="{{ route('employer.analytics', ['listing' => $listing->id]) }}">View analytics →</a>
        </div>
    </header>
    <dl>
        <div><dt>Unique viewers</dt><dd>{{ number_format($listing->views_count) }}</dd></div>
        <div><dt>Currently saved</dt><dd>{{ number_format($listing->saves_count) }}</dd></div>
        @if ($external)
            <div><dt>Link clicks</dt><dd>{{ number_format($listing->clicks_count) }}</dd></div>
            <div><dt>Click-through</dt><dd>{{ $clickRate === null ? '—' : $clickRate.'%' }}</dd></div>
        @elseif ($submissions && $listing->acceptsOnSite())
            <div><dt>Quick Apply</dt><dd>{{ number_format($submissions->total()) }}</dd></div>
        @endif
    </dl>
    <p>Each browser session counts once per listing.
        @if ($external)
            Click-through measures the share of viewers who followed your external link. On-site applications are separate from external clicks.
        @endif
    </p>
</section>
