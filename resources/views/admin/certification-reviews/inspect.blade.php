<header>
    <span class="user-avatar"><flux:icon.academic-cap class="size-5"/></span>
    <h2 id="review-title">Review {{ $item->label() }} · #{{ $case->id }}</h2>
    <button type="button" aria-label="Close" data-cancel><flux:icon.x-mark class="size-5"/></button>
</header>
<div class="credential-inspection">
    <div class="credential-evidence">
        @if ($item->mime === 'application/pdf')
            <iframe title="Private ASE document" src="{{ route('admin.certification-reviews.document', $case) }}"></iframe>
        @else
            <img alt="Private ASE document" src="{{ route('admin.certification-reviews.document', $case) }}">
        @endif
    </div>
    <form method="post" action="{{ route('admin.certification-reviews.decide', $case) }}" data-confirm="Save this review decision?">
        @csrf @method('PATCH')
        <div class="dialog-content">
            <div class="dialog-account">
                <strong>{{ $item->user->name }}</strong>
                <p>{{ $item->issued_on ? 'Issued '.$item->issued_on->format('M j, Y') : 'No issue date supplied' }}</p>
                <p>{{ $item->expires_on ? 'Expires '.$item->expires_on->format('M j, Y') : 'No expiration date supplied' }}</p>
                <p>Consent recorded {{ $case->consented_at->format('M j, Y · H:i T') }}</p>
            </div>
            @if ($case->previousReview)
                <section class="dialog-account space-y-2 wrap-anywhere">
                    <strong>{{ \App\Models\CertificationReview::TYPES[$case->request_type] }} · Previous request #{{ $case->previous_review_id }}</strong>
                    <p>{{ \App\Models\CertificationReview::STATUSES[$case->previousReview->status] }}</p>
                    @if ($case->previousReview->feedback)
                        <p class="whitespace-pre-line"><strong>Previous feedback</strong><br>{{ $case->previousReview->feedback }}</p>
                    @endif
                    @if ($case->appeal_reason)
                        <p class="whitespace-pre-line"><strong>Candidate appeal</strong><br>{{ $case->appeal_reason }}</p>
                        @if ($case->previousReview->reviewer_id === auth()->id())
                            <p>You made the original decision. Ask another reviewer to assess the appeal when possible.</p>
                        @endif
                    @endif
                </section>
            @endif
            <p>Check the name, ASE code and dates against the document. Approval means “Document reviewed” and makes no claim of issuer verification.</p>
            <label>Message to candidate
                <textarea name="feedback" rows="3" minlength="5" maxlength="1000" placeholder="Explain any mismatch or what to submit next"></textarea>
            </label>
            <p class="dialog-help">Required for a decline or a request for information. Leave out ID numbers and other sensitive details.</p>
            <label>Internal note (optional)
                <textarea name="internal_note" rows="2" maxlength="1000" placeholder="Visible only to authorized reviewers"></textarea>
            </label>
        </div>
        <footer>
            <button type="submit" name="decision" value="declined" class="em-btn danger" data-decision="Decline request #{{ $case->id }} and share the candidate message?">Decline</button>
            <button type="submit" name="decision" value="needs_info" class="em-btn" data-decision="Close request #{{ $case->id }} and ask the candidate to submit updated evidence with fresh consent?">Request info</button>
            <button type="submit" name="decision" value="approved" class="em-btn primary" data-decision="Mark request #{{ $case->id }} as document reviewed and share any candidate message?">Approve</button>
        </footer>
    </form>
</div>
