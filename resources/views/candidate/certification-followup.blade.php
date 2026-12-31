@php
    use App\Models\CertificationReview;
    $modal = ($appeal ? 'appeal-' : 'renew-').$item->id;
    $action = $appeal ? route('candidate.certifications.appeal', [$item, $review]) : route('candidate.certifications.renew', $item);
@endphp
<button type="button" class="em-btn compact {{ $appeal ? '' : 'primary' }}" aria-haspopup="dialog" aria-controls="{{ $modal }}"
    @click="document.getElementById('{{ $modal }}').showModal()">
    @if ($appeal)
        <flux:icon.chat-bubble-left-ellipsis class="size-4"/> Appeal decision
    @else
        <flux:icon.arrow-path class="size-4"/> Submit renewal
    @endif
</button>
<dialog id="{{ $modal }}" class="account-dialog" aria-labelledby="{{ $modal }}-title"
    x-data="{ consent: false }" @close="consent = false; $refs.fields.reset()">
    <form method="POST" action="{{ $action }}" x-ref="fields" @unless ($appeal) enctype="multipart/form-data" @endunless>
        @csrf
        <input type="hidden" name="revision" value="{{ $item->revision }}">
        <input type="hidden" name="consent_version" value="{{ CertificationReview::CONSENT_VERSION }}">
        <header>
            <h2 id="{{ $modal }}-title">{{ $appeal ? 'Appeal decision' : 'Renew certification' }} · {{ $item->label() }}</h2>
            <button type="button" aria-label="Close" @click="$root.close()"><flux:icon.x-mark class="size-5"/></button>
        </header>
        <div class="dialog-content em-fields">
            @if ($appeal)
                <div class="dialog-account wrap-anywhere">
                    <strong>Declined request #{{ $review->id }}</strong>
                    <p class="whitespace-pre-line">{{ $review->feedback }}</p>
                    <p>Document · {{ $item->filename }}</p>
                </div>
                <p>Ask staff to reconsider the same document once. If you have new proof or corrected details, edit the certification and resubmit instead.</p>
                <label>Why should we reconsider?
                    <textarea name="appeal_reason" rows="4" minlength="10" maxlength="1000" required placeholder="Explain what the reviewer may have missed."></textarea>
                    <small>10–1,000 characters. Leave out personal ID numbers.</small>
                </label>
            @else
                <p>Replace your saved proof and dates, then send the new document to staff. This ends any existing badge immediately. Sharing and matching settings stay the same.</p>
                @if ($item->expires_on)<strong>Current expiration · {{ $item->expires_on->format('M j, Y') }}</strong>@endif
                <div class="em-pair">
                    <label>New issue date (optional)<input type="date" name="issued_on" max="{{ today()->toDateString() }}"></label>
                    <label>New expiration date<input type="date" name="expires_on" required min="{{ ($item->expires_on?->isFuture() ? $item->expires_on : today())->addDay()->toDateString() }}"></label>
                </div>
                <label>New supporting document
                    <input type="file" name="file" accept=".pdf,.png,.jpg,.jpeg" required>
                    <small>PDF, PNG or JPEG · Up to {{ \App\Models\CandidateCertification::MAX_MB }} MB</small>
                </label>
            @endif
            <label class="em-check">
                <input type="checkbox" name="consent" value="1" x-model="consent" autocomplete="off" required>
                {{ CertificationReview::CONSENT }}
            </label>
            <small>You can withdraw while the request is pending. After approval, choose whether to show the badge.</small>
        </div>
        <footer>
            <button type="button" class="em-btn" autofocus @click="$root.close()">Cancel</button>
            <button type="submit" class="em-btn primary" :disabled="!consent">{{ $appeal ? 'Submit appeal' : 'Renew and submit' }}</button>
        </footer>
    </form>
</dialog>
