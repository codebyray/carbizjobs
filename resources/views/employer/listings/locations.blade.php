<section class="em-card" aria-label="Job locations">
    <header class="portal-section-title">
        <h2><flux:icon.map-pin class="size-5"/> Job locations</h2>
        <span class="text-sm font-semibold">{{ $locations->count() }} listings</span>
    </header>
    <p class="px-5 pt-4 text-sm">Review each location before submitting individually or in Listing health. Edits, applications and upgrades only affect the selected listing.</p>
    <div class="max-h-80 overflow-y-auto">
        @foreach ($locations as $location)
            <div class="listing-line flex-wrap">
                <div class="em-main">
                    <strong>{{ $location->city }}, {{ $location->state_code }} {{ $location->zip_code }}</strong>
                    @if ($location->title !== $listing->title) <p>{{ $location->title }}</p> @endif
                </div>
                <span class="em-badge {{ $location->effectiveStatus()->value }}">{{ $location->effectiveStatus()->label() }}</span>
                @if ($location->is($listing))
                    <span class="text-sm font-semibold text-[var(--action)]" aria-current="page">Viewing</span>
                @else
                    <a class="em-btn compact" href="{{ route('employer.listings.show', $location) }}"
                       aria-label="View listing in {{ $location->city }}, {{ $location->state_code }}">View <flux:icon.arrow-right class="size-4"/></a>
                @endif
            </div>
        @endforeach
    </div>
</section>
