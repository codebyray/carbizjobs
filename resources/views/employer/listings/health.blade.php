<x-employer.layout title="Listing health">
    <div class="em-heading">
        <div>
            <h1>Listing health</h1>
            <p>Check application links, confirm openings and manage free renewals.</p>
        </div>
        <a class="em-btn" href="{{ route('employer.listings.index') }}">All jobs</a>
    </div>
    @if (!empty($input['import']))
        <a class="em-link" href="{{ route('employer.listings.health') }}">Showing import #{{ $input['import'] }} · Clear import filter</a>
    @endif
    <div class="portal-metrics">
        @foreach (['broken' => ['link-slash', 'amber'], 'stale' => ['clipboard-document-check', 'purple'], 'expiring' => ['clock', 'blue'], 'automatic' => ['arrow-path', 'green']] as $key => [$icon, $tone])
            <x-portal.metric :icon="$icon" :tone="$tone" :label="$filters[$key]" :value="$counts[$key]"
                :href="route('employer.listings.health', ['filter' => $key] + $input)"/>
        @endforeach
    </div>
    <section class="portal-section">
        <header class="portal-section-title">
            <h2><flux:icon.briefcase class="size-5"/> {{ $filters[$filter] }}</h2>
            <span>{{ number_format($listings->total()) }} {{ Str::plural('listing', $listings->total()) }}</span>
        </header>
        <form method="GET" class="portal-filter flex-wrap [&_select]:max-w-full max-md:[&_select]:basis-full" role="search">
            @if (!empty($input['import']))<input type="hidden" name="import" value="{{ $input['import'] }}">@endif
            <label>
                <flux:icon.magnifying-glass class="size-5"/>
                <input type="search" name="q" aria-label="Job title, city or state" placeholder="Job title, city or state" maxlength="100" value="{{ $input['q'] ?? '' }}">
            </label>
            <select name="company" aria-label="Company">
                <option value="">All companies</option>
                @foreach ($companies as $id => $name)
                    <option value="{{ $id }}" @selected(($input['company'] ?? '') == $id)>{{ $name }}</option>
                @endforeach
            </select>
            <select name="filter" aria-label="Listing filter">
                @foreach ($filters as $key => $name)
                    <option value="{{ $key }}" @selected($filter === $key)>{{ $name }}</option>
                @endforeach
            </select>
            <button class="em-btn primary">Filter</button>
            @if ($input)<a class="em-link" href="{{ route('employer.listings.health') }}">Reset</a>@endif
        </form>
        <form method="POST" action="{{ route('employer.listings.maintain') }}" data-listings
              x-data="listingSelection(@js($choices), @js($actions), @js(\App\Actions\BulkListings::HELP))"
              :data-confirm="summary">
            @csrf
            @if ($actions)
                <div class="grid gap-3 border-y border-[var(--stroke)] bg-[var(--surface)] p-5">
                    <div class="em-row">
                        <select aria-label="Bulk action" name="operation" class="max-w-full" x-model="operation" @change="picked = []" required>
                            <option value="">Choose action</option>
                            @foreach ($actions as $key => $name)
                                <option value="{{ $key }}">{{ $name }}</option>
                            @endforeach
                        </select>
                        <label class="flex cursor-pointer items-center gap-2 text-sm">
                            <input id="select-eligible" type="checkbox" class="size-4" :disabled="!operation" :checked="picked.length && picked.length === eligible.length"
                                x-effect="$el.indeterminate = picked.length > 0 && picked.length < eligible.length"
                                @change="picked = $event.target.checked ? eligible : []">
                            <span x-text="operation ? 'Select all eligible (' + eligible.length + ')' : 'Select eligible on page'"></span>
                        </label>
                        <button x-cloak class="em-btn disabled:opacity-50" :class="['close', 'withdraw'].includes(operation) ? 'danger' : 'primary'"
                            :disabled="!picked.length" x-text="label"></button>
                    </div>
                    <p class="text-sm" x-text="summary"></p>
                </div>
            @endif
            @forelse ($listings as $job)
                @php($status = $job->effectiveStatus())
                <div class="listing-line flex-wrap">
                    @if ($actions)
                        <input type="hidden" name="versions[{{ $job->id }}]" value="{{ \App\Actions\BulkListings::version($job) }}">
                        <input type="checkbox" class="size-4 shrink-0 disabled:opacity-40" name="picked[]" value="{{ $job->id }}"
                            data-listing="{{ $job->title }} · {{ $job->employer->name }} · {{ $job->city ?? 'Remote' }} {{ $job->state_code }} (#{{ $job->id }})"
                            aria-label="Select {{ $job->title }} #{{ $job->id }}" x-model="picked" :disabled="!eligible.includes('{{ $job->id }}')">
                    @endif
                    <div class="em-main">
                        <a class="em-link" href="{{ route('employer.listings.show', $job) }}">{{ $job->title }}</a>
                        <p>{{ $job->employer->name }} · {{ $job->city ? $job->city.', '.$job->state_code : 'Remote' }}</p>
                        <div class="quality-badges">
                            <span class="em-badge {{ $status->value }}">{{ $status->label() }}</span>
                            @if ($job->employer_feed_id)<span class="em-badge draft">Feed</span>@endif
                            @if ($job->auto_renew)<span class="em-badge published">Auto-renewal</span>@endif
                            @if (\App\Services\ListingMaintenance::stale($job))<span class="em-badge pending">Confirm opening</span>@endif
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-sm max-md:w-full md:justify-end {{ $actions ? 'max-md:ps-7' : '' }}">
                        @include('employer.listings.link-health', ['listing' => $job])
                        @if ($job->expires_at && in_array($status->value, ['published','expired']))
                            <p>{{ $status->value === 'expired' ? 'Expired' : 'Expires' }} {{ $job->expires_at->format('M j, Y') }}</p>
                        @endif
                    </div>
                </div>
            @empty
                <p class="p-6">No listings match these filters.</p>
            @endforelse
        </form>
    </section>
    {{ $listings->links() }}
    <section class="em-card mt-6 grid gap-2 p-5 text-sm">
        <h2>How maintenance works</h2>
        <p>We ask you to confirm direct openings after {{ \App\Services\ListingMaintenance::REMIND_DAYS }} days. Free auto-renewal requires confirmation within {{ \App\Services\ListingMaintenance::CONFIRM_DAYS }} days and a successful external link check in the last 48 hours. Normal review rules apply. Paid upgrades never renew automatically.</p>
        <p>We flag missing pages (404 or 410). Unverified sites may block automated checks. Check those links yourself. Quick Apply and sample jobs skip link checks. Manage feed positions at their source.</p>
    </section>
</x-employer.layout>
