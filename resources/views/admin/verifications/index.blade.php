<x-employer.layout title="Business verification">
    <div class="em-heading">
        <div>
            <h1>Business verification</h1>
            <p>Confirm the business and the owner’s authority. All inspections and decisions are logged.</p>
        </div>
        @can('reports.view')
            <a class="em-btn" href="{{ route('admin.analytics.employer-trust') }}"><flux:icon.chart-bar class="size-4"/> Employer trust</a>
        @endcan
        @can('audit.view')
            <a class="em-btn" href="{{ route('admin.audit.index', ['area' => 'Business verification']) }}"><flux:icon.clock class="size-4"/> Audit log</a>
        @endcan
    </div>
    <nav class="em-tabs" aria-label="Verification status">
        @foreach (['pending' => 'Awaiting review', 'verified' => 'Verified', 'expired' => 'Expired', 'history' => 'All requests'] as $key => $label)
            <a href="{{ route('admin.verifications.index', ['status' => $key, 'q' => $filters['q'] ?? null, 'company' => $filters['company'] ?? null]) }}" @if ($status === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    <section class="portal-section">
        <header class="portal-section-title">
            <h2><flux:icon.shield-check class="size-5"/> {{ $status === 'pending' ? 'Awaiting review' : 'Verification history' }}</h2>
            <span class="platform-context">{{ $cases->total() }} {{ Str::plural('request', $cases->total()) }}</span>
        </header>
        <div class="review-tools">
            <form class="em-fields review-lookup" method="get" action="{{ route('admin.verifications.index') }}">
                <input type="hidden" name="status" value="{{ $status }}">
                <label>Company name<input type="search" name="q" maxlength="150" value="{{ $filters['q'] ?? '' }}"></label>
                <button class="em-btn primary"><flux:icon.magnifying-glass class="size-4"/> Search</button>
                @if (isset($filters['company']) || isset($filters['verification']) || isset($filters['q']))
                    <a class="em-link" href="{{ route('admin.verifications.index') }}">Back to queue</a>
                @endif
            </form>
        </div>
        @forelse ($cases as $case)
            <article class="pm-review-row wrap-anywhere">
                <div>
                    <h2>{{ $case->business_name }}</h2>
                    <small>#{{ $case->id }} · {{ $case->method === 'manual' ? 'Manual review' : 'Email and domain' }} {{ $case->renewal ? '· Renewal' : '' }} · Submitted {{ $case->submitted_at->format('M j, Y') }}</small>
                    @if ($case->reviewed_at)<p>Reviewed {{ $case->reviewed_at->format('M j, Y') }} · {{ $case->reviewer?->name ?? 'Former reviewer' }}</p>@endif
                    @if ($case->status === 'approved')<p>{{ $case->expires_at->isFuture() ? 'Expires' : 'Expired' }} {{ $case->expires_at->format('M j, Y') }}</p>@endif
                </div>
                <span class="em-badge {{ $case->status === 'approved' ? ($case->expires_at->isFuture() ? 'active' : 'draft') : $case->status }}">{{ $case->label() }}</span>
                @if ($case->status === 'pending' && $status === 'pending')
                    <form method="post" data-inspect-review="credential-dialog" action="{{ route('admin.verifications.inspect', $case) }}">
                        @csrf
                        <button class="em-btn compact primary" aria-haspopup="dialog"><flux:icon.eye class="size-4"/> Review</button>
                    </form>
                @elseif ($case->status === 'pending')
                    <a class="em-link" href="{{ route('admin.verifications.index', ['verification' => $case->id]) }}">View in queue →</a>
                @elseif ($status === 'verified')
                    <details>
                        <summary class="em-link cursor-pointer">Revoke verification</summary>
                        <form class="em-fields mt-3" method="post" action="{{ route('admin.verifications.decide', $case) }}" data-confirm="Revoke verification for {{ $case->business_name }} and cancel any pending renewal?">
                            @csrf @method('PATCH')
                            <input type="hidden" name="decision" value="revoked">
                            <label>Reason for the owner<textarea name="feedback" minlength="5" maxlength="1000" required></textarea></label>
                            <button class="em-btn compact danger">Revoke verification</button>
                        </form>
                    </details>
                @endif
            </article>
        @empty
            <div class="em-empty"><flux:icon.check-circle class="size-7"/><h2>No requests in this view</h2></div>
        @endforelse
    </section>
    {{ $cases->links() }}
    <dialog class="account-dialog" id="credential-dialog" aria-labelledby="review-title"></dialog>
    <template id="board-error-toast"><x-portal-toast :error="true"><span data-toast-text></span></x-portal-toast></template>
</x-employer.layout>
