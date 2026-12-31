@php($closed = in_array($card->stage, \App\Models\PipelineEntry::CLOSED, true))
<section class="em-card">
    <h2><flux:icon.forward/> Automatic stage updates</h2>
    <div class="record-content">
        <div><span class="em-badge {{ $card->auto_advance ? 'active' : 'draft' }}">{{ $card->auto_advance ? 'Enabled' : 'Off' }}</span></div>
        <p>Move this card forward when a linked application gets an update or the applicant expresses interest, an interview is confirmed or an offer is sent.</p>
        @if (!$card->application_submission_id && $entry)
            <p>Link this application from Applicants to include its updates.</p>
        @endif
        <p>Your hiring team sees the new stage. Hiring and rejection always require a decision.</p>
        @if ($closed)
            <p>Automatic updates pause while this card is closed.</p>
        @endif
        @if (!$closed || $card->auto_advance)
            <form method="POST" action="{{ route('employer.pipeline.advancement', $card) }}"
                data-confirm="{{ $card->auto_advance ? 'Stop automatic updates for this position? The current stage will stay the same.' : 'Advance this card for future recruiting events? The stage is visible to your hiring team. No message will be sent to the candidate.' }}">
                @csrf @method('PATCH')
                <input type="hidden" name="revision" value="{{ $card->revision }}">
                <input type="hidden" name="enabled" value="{{ (int) !$card->auto_advance }}">
                <button class="em-btn compact"><flux:icon.adjustments-horizontal class="size-4"/> {{ $card->auto_advance ? 'Disable stage updates' : 'Enable stage updates' }}</button>
            </form>
        @endif
    </div>
</section>
