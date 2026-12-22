<form class="em-card em-fields" method="POST" action="{{ route('offers.hire', $letter) }}"
    x-data="{ closeListing: false, notify: false }"
    data-person="{{ $letter->terms['candidate'] }}" data-position="{{ $letter->terms['title'] }}"
    x-bind:data-confirm="'Confirm ' + $el.dataset.person + ' as hired for ' + $el.dataset.position + '? The candidate can see your confirmation. '
        + (closeListing ? 'Close the listing. ' : 'Leave the listing unchanged. ')
        + (notify ? 'Mark {{ $review['count'] }} other {{ Str::plural('application', $review['count']) }} not selected and send updates.' : 'Leave other applications unchanged.')">
    @csrf
    <input type="hidden" name="review" value="{{ $review['signature'] }}">
    <input type="hidden" name="audience" value="{{ $review['audience'] }}">
    <input type="hidden" name="confirm" value="1">
    <h2><flux:icon.user-plus class="size-5"/> Complete hiring</h2>
    <p>Move {{ $letter->terms['candidate'] }} to Hired and send a private confirmation. Their proposed start date is {{ \Carbon\CarbonImmutable::parse($letter->terms['fields']['start'])->format('M j, Y') }}.</p>
    @if ($letter->listing->effectiveStatus() === \App\Enums\ListingStatus::Published && auth()->user()->can('unpublish', $letter->listing))
        <label class="em-check flex items-start">
            <input type="checkbox" name="close" value="1" x-model="closeListing">
            Close this listing on the public job board
        </label>
    @endif
    @if ($review['count'])
        <label class="em-check flex items-start">
            <input type="checkbox" name="notify" value="1" x-model="notify">
            Notify {{ $review['count'] }} other {{ Str::plural('applicant', $review['count']) }} they weren’t selected
        </label>
        <div x-show="notify" x-cloak class="iv-callout">
            <strong>Message preview</strong>
            <p>{{ \App\Enums\ApplicationTemplate::Rejection->message() }}</p>
            <p>These Quick Apply applications will be marked Not selected. Their open pipeline cards will move to Rejected.</p>
        </div>
    @else
        <small>No other applicants are eligible for an update.</small>
    @endif
    <small>Updates respect notification preferences. Applicants with active interviews, open or accepted offers, existing hires and closed applications are excluded.</small>
    <button type="submit" class="em-btn primary"><flux:icon.check-circle class="size-4"/> Confirm hire</button>
</form>
