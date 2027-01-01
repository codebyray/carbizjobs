@php
    $canExpand = $listing->workplace !== \App\Enums\Workplace::Remote &&
        $locations->count() < \App\Services\ListingLocations::LIMIT && auth()->user()->can('duplicate', $listing);
@endphp
<section class="portal-section listing-action-panel" id="listing-actions">
    <header class="portal-section-title">
        <h2><flux:icon.adjustments-horizontal class="size-5"/> Listing actions</h2>
    </header>
    <div class="listing-controls">
        @if ($listing->employer_feed_id)
            @if ($status->value === 'published')
                <p>Expires {{ $listing->expires_at->format('M j, Y') }} or earlier if removed from your feed.</p>
            @elseif ($status->value === 'pending')
                <p>Waiting for review. Withdrawing stops future imports of this job ID.</p>
            @elseif ($status->value === 'rejected')
                <p>Correct the job in your feed. A changed submission will return to review.</p>
            @else
                <p>Sync will leave this job off the board. Use a new ID for a new opening.</p>
            @endif
        @elseif (! \App\Models\PlatformSetting::option('posting') && in_array($status->value, ['expired','draft']))
            <p>New submissions and renewals are temporarily paused.</p>
        @elseif ($status->value === 'expired')
            <p>This job has expired. Renew it free for another {{ \App\Models\JobListing::termDays() }} days{{ \App\Models\PlatformSetting::option('review_renewals') ? ' after review' : '' }}. Previous upgrades won’t carry over.</p>
        @elseif ($status->value === 'draft')
            <p>Submission is free. Your {{ \App\Models\JobListing::termDays() }} days start when this job is published.</p>
        @elseif ($status->value === 'pending')
            <p>Your job is waiting for review. Withdraw it to make changes.</p>
        @elseif ($status->value === 'published')
            @php($remaining = (int) ceil(now()->diffInDays($listing->expires_at)))
            <p>{{ $remaining }} {{ Str::plural('day', $remaining) }} remaining · Expires {{ $listing->expires_at?->format('M j, Y') }}</p>
        @endif
        @can('renew', $listing)
            <form method="POST" action="{{ route('employer.listings.renew',$listing) }}">
                @csrf
                <button class="em-btn primary">Renew free for {{ \App\Models\JobListing::termDays() }} days</button>
            </form>
        @endcan
        @can('submit', $listing)
            <form method="POST" action="{{ route('employer.listings.submit', $listing) }}">
                @csrf
                <button class="em-btn primary"><flux:icon.paper-airplane class="size-4"/> {{ \App\Models\PlatformSetting::option('review_jobs') || $listing->employer->status !== \App\Enums\EmployerStatus::Active ? 'Submit for review' : 'Publish job' }}</button>
            </form>
        @endcan
        @can('update', $listing)
            <a class="em-btn" href="{{ route('employer.listings.edit', $listing) }}"><flux:icon.pencil-square class="size-4"/> {{ in_array($status->value, ['expired', 'archived']) ? 'Edit and relist' : 'Edit job' }}</a>
        @endcan
        @if ($showApplicants)
            <a class="em-btn primary" href="{{ route('employer.applicants.index', ['listing' => $listing->id]) }}">
                <flux:icon.inbox class="size-4"/> Manage applicants ({{ $submissions->total() }})
            </a>
        @endif
        @if ($live)
            <a class="em-btn" href="{{ $listing->publicUrl() }}" target="_blank" rel="noopener">
                <flux:icon.arrow-up-right class="size-4"/> View public listing
            </a>
        @endif
    </div>
    <div class="listing-tools">
        @if ($live && $listing->employer->user_id === auth()->id() && \App\Models\PlatformSetting::option('candidate_directory'))
            <a class="listing-tool" href="{{ route('employer.search.recommendations', ['company' => $listing->employer_id, 'job' => $listing->id]) }}"><flux:icon.sparkles class="size-4"/> Suggested candidates</a>
        @endif
        @if ($submissions)
            <a class="listing-tool" href="{{ route('employer.pipeline.index', ['listing' => $listing->id]) }}"><flux:icon.view-columns class="size-4"/> Recruiting pipeline</a>
        @endif
        @if ($live && !$listing->is_confidential && !$listing->previewOnly())
            <a class="listing-tool" href="{{ route('employer.campaigns.index', ['listing' => $listing->id]) }}"><flux:icon.share class="size-4"/> Share &amp; promote job</a>
        @endif
        @if ($canExpand)
            <details @if (old('additional_zip_codes')) open @endif>
                <summary class="listing-tool list-none cursor-pointer"><flux:icon.map-pin class="size-4"/> Add locations</summary>
                <form class="em-fields px-0! pb-0!" method="POST" action="{{ route('employer.listings.locations', $listing) }}"
                      data-confirm="Create separate drafts using the details from {{ $listing->title }} in {{ $listing->city }}, {{ $listing->state_code }}? Existing jobs won’t change.">
                    @csrf
                    <p>Copy this job’s details, pay and application method to a draft in each new city. Review links and pay before submitting. Applications and paid upgrades stay with the original job.</p>
                    <x-employer.additional-locations :used="$locations->count()" expanding/>
                </form>
            </details>
        @endif
        @can('duplicate', $listing)
            <a class="listing-tool" href="{{ route('employer.templates.create', ['listing' => $listing->id]) }}">
                <flux:icon.bookmark class="size-4"/> Save as template
            </a>
            <form method="POST" action="{{ route('employer.listings.duplicate',$listing) }}">
                @csrf
                <button class="listing-tool"><flux:icon.document-duplicate class="size-4"/> Duplicate as draft</button>
            </form>
        @endcan
    </div>
    @can('unpublish', $listing)
        <form class="listing-retire" method="POST" action="{{ route('employer.listings.unpublish', $listing) }}" data-confirm="{{ $status->value === 'pending' ? 'Withdraw this job from review?' : 'Close this job and remove it from the board?' }}{{ $listing->employer_feed_id ? ' Sync will stop importing this job ID.' : '' }}">
            @csrf
            @if ($status->value === 'published' && !$listing->employer_feed_id)
                <p>Close this listing to edit and resubmit it.</p>
            @endif
            <button class="em-btn compact danger"><flux:icon.x-circle class="size-4"/> {{ $status->value === 'pending' ? 'Withdraw submission' : 'Close listing' }}</button>
        </form>
    @endcan
    @can('delete', $listing)
        <form class="listing-retire" method="POST" action="{{ route('employer.listings.destroy', $listing) }}" data-confirm="Delete this listing?">
            @csrf
            @method('DELETE')
            <button class="em-btn compact danger"><flux:icon.trash class="size-4"/> Delete listing</button>
        </form>
    @endcan
</section>
