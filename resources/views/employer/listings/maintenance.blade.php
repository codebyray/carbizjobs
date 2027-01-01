@php($operations = array_intersect(\App\Actions\BulkListings::options($listing, auth()->user()), ['enable', 'disable', 'confirm', 'check']))
@if ($operations || $listing->link_checked_at)
    <section class="portal-section">
        <header class="portal-section-title">
            <h2><flux:icon.heart class="size-5"/> Listing health</h2>
            <a class="em-link" href="{{ route('employer.listings.health') }}">Manage listings →</a>
        </header>
        <div class="grid gap-3 p-5 text-sm">
            <div class="em-row">@include('employer.listings.link-health')</div>
            @if ($listing->link_health === 'broken')
                <p>Check the application page. If it moved, {{ $listing->employer_feed_id ? 'update your feed.' : 'correct the link before resubmitting the listing.' }}</p>
            @elseif ($listing->link_health === 'unverified')
                <p>We couldn’t verify this page. Check it manually. Some sites block automated checks.</p>
            @endif
            @if (in_array('confirm', $operations) || $listing->auto_renew)
                <p>Auto-renewal is <strong>{{ $listing->auto_renew ? 'on' : 'off' }}</strong>. Last confirmed {{ ($listing->confirmed_open_at ?? $listing->published_at)?->format('M j, Y') }}.</p>
                <p>Confirm within {{ \App\Services\ListingMaintenance::CONFIRM_DAYS }} days of expiration to renew for free.
                    @unless ($listing->acceptsOnSite())
                        External links must pass a check in the last 48 hours.
                    @endunless
                    Normal review rules apply. Paid upgrades end with the current term.</p>
            @endif
            @if ($operations)
                <div class="listing-maintenance">
                    @foreach ($operations as $operation)
                        <form method="POST" action="{{ route('employer.listings.maintain') }}" data-confirm="{{ \App\Actions\BulkListings::HELP[$operation] }} {{ $listing->title }}">
                            @csrf
                            <input type="hidden" name="operation" value="{{ $operation }}">
                            <input type="hidden" name="picked[]" value="{{ $listing->id }}">
                            <input type="hidden" name="versions[{{ $listing->id }}]" value="{{ \App\Actions\BulkListings::version($listing) }}">
                            <button class="em-btn {{ $operation === 'confirm' && \App\Services\ListingMaintenance::stale($listing) ? 'primary' : '' }}">
                                <flux:icon :icon="match ($operation) { 'confirm' => 'check-circle', 'check' => 'link', default => 'arrow-path' }" class="size-4"/>
                                {{ $operation === 'check' ? 'Check link' : \App\Actions\BulkListings::LABELS[$operation] }}
                            </button>
                        </form>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endif
