@php
    use App\Models\CertificationReview;
    $queue = 'admin.certification-reviews.';
@endphp
<x-employer.layout title="Certification reviews">
    <div class="em-heading">
        <div>
            <h1>Certification reviews</h1>
            <p>Compare ASE documents with the submitted details. Each inspection and decision is logged.</p>
        </div>
        <div class="em-row">
            @can('reports.view')
                <a class="em-btn primary" href="{{ route('admin.analytics.verification') }}"><flux:icon.chart-bar class="size-4"/> Verification analytics</a>
            @endcan
            @can('audit.view')
                <a class="em-btn" href="{{ route('admin.audit.index', ['area' => 'Certification reviews']) }}"><flux:icon.clock class="size-4"/> Audit log</a>
            @endcan
        </div>
    </div>
    <nav class="em-tabs" aria-label="Review status">
        @foreach (CertificationReview::STATUSES + ['all' => 'All requests'] as $key => $label)
            <a href="{{ route($queue.'index', ['status' => $key, 'type' => $filters['type'] ?? null]) }}" @if ($status === $key && empty($filters['review'])) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    <section class="portal-section">
        <header class="portal-section-title">
            <h2><flux:icon.academic-cap class="size-5"/> {{ $status === 'pending' ? 'Awaiting review' : 'Review history' }}</h2>
            <span class="platform-context">{{ $reviews->total() }} {{ Str::plural('request', $reviews->total()) }}</span>
        </header>
        <div class="review-tools">
            <form class="em-fields review-lookup" method="get" action="{{ route($queue.'index') }}">
                <input type="hidden" name="status" value="{{ $status }}">
                <label>Request type
                    <select name="type">
                        <option value="">All types</option>
                        @foreach (CertificationReview::TYPES as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['type'] ?? null) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="em-btn primary"><flux:icon.funnel class="size-4"/> Filter</button>
            </form>
            <form class="em-fields review-lookup" method="get" action="{{ route($queue.'index') }}">
                <label>Request number
                    <input type="number" name="review" min="1" required placeholder="Find by ID" value="{{ $filters['review'] ?? '' }}">
                </label>
                <button class="em-btn primary"><flux:icon.magnifying-glass class="size-4"/> Find request</button>
                @if (isset($filters['review']))<a class="em-link" href="{{ route($queue.'index') }}">Back to queue</a>@endif
            </form>
        </div>
        @forelse ($reviews as $case)
            <article class="pm-review-row">
                <div>
                    <h2>ASE request #{{ $case->id }}</h2>
                    <small>{{ CertificationReview::TYPES[$case->request_type] }} @if ($case->previous_review_id) · Follows #{{ $case->previous_review_id }} @endif</small>
                    <small>Submitted {{ $case->consented_at->format('M j, Y · H:i T') }}</small>
                    @if ($case->superseded_at)<small> · Credential changed since review</small>@endif
                </div>
                <span class="em-badge {{ match ($case->status) { 'approved' => 'active', 'declined' => 'rejected', 'pending', 'needs_info' => 'pending', default => 'draft' } }}">
                    {{ CertificationReview::STATUSES[$case->status] }}
                </span>
                <form method="post" data-inspect-review="credential-dialog" action="{{ route($queue.'history', $case) }}">
                    @csrf
                    <button class="em-btn compact" aria-haspopup="dialog"><flux:icon.clock class="size-4"/> History</button>
                </form>
                @if ($case->status === 'pending')
                    <form method="post" data-inspect-review="credential-dialog" action="{{ route($queue.'inspect', $case) }}">
                        @csrf
                        <button class="em-btn compact primary" aria-haspopup="dialog"><flux:icon.eye class="size-4"/> Review</button>
                    </form>
                @endif
            </article>
        @empty
            <div class="em-empty"><flux:icon.check-circle class="size-7"/><h2>No requests in this view</h2></div>
        @endforelse
    </section>
    {{ $reviews->links() }}
    <dialog class="account-dialog" id="credential-dialog" aria-labelledby="review-title"></dialog>
    <template id="board-error-toast"><x-portal-toast :error="true"><span data-toast-text></span></x-portal-toast></template>
</x-employer.layout>
