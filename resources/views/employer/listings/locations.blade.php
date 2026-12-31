@php
    $canExpand = $listing->workplace !== \App\Enums\Workplace::Remote &&
        $locations->count() < \App\Services\ListingLocations::LIMIT && auth()->user()->can('duplicate', $listing);
@endphp
@if ($locations->count() > 1 || $canExpand)
    <section class="em-card" aria-label="Job locations">
        @if ($locations->count() > 1)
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
        @endif
        @if ($canExpand)
            <details @class(['p-4', 'border-t border-[var(--line)]' => $locations->count() > 1]) @if (old('additional_zip_codes')) open @endif>
                <summary class="flex flex-wrap items-center justify-between gap-3 list-none cursor-pointer">
                    @if ($locations->count() === 1)
                        <strong>{{ $listing->city }}, {{ $listing->state_code }} {{ $listing->zip_code }}</strong>
                    @endif
                    <span class="em-btn compact"><flux:icon.map-pin class="size-4"/> Add locations</span>
                </summary>
                <form class="em-fields px-0! pb-0!" method="POST" action="{{ route('employer.listings.locations', $listing) }}"
                      data-confirm="Create separate drafts using the details from {{ $listing->title }} in {{ $listing->city }}, {{ $listing->state_code }}? Existing jobs won’t change.">
                    @csrf
                    <p>Copy this job’s details, pay and application method to a draft in each new city. Review links and pay before submitting. Applications and paid upgrades stay with the original job.</p>
                    <x-employer.additional-locations :used="$locations->count()" expanding/>
                </form>
            </details>
        @endif
    </section>
@endif
