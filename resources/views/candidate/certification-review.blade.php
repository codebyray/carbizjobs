@php
    use App\Models\CertificationReview;
    $decided = $review?->reviewed_at && ! $review->superseded_at;
    $approved = $decided && $review->status === 'approved';
    $shareable = $approved && ! $expired && $item->shared_label && $item->kind === 'ase' && $item->path;
    $corrected = $review?->superseded_at && in_array($review->status, ['declined', 'needs_info']);
    $dialog = 'certification-review-'.$item->id;
@endphp
<div class="cert-review" x-show="!editing">
    <div class="min-w-0">
        @if ($expired)
            <span class="em-badge rejected"><flux:icon.clock class="size-4"/> Certification expired</span>
            <small>Review access has ended. Any badge is hidden until your renewed credential is approved and you choose to share it.</small>
        @elseif ($pending)
            <span class="em-badge pending">
                <flux:icon.clock class="size-4"/> Pending review
            </span>
            <small>Request #{{ $review->id }} · Requested {{ $review->consented_at->format('M j, Y') }}. {{ CertificationReview::TYPES[$review->request_type] }} · Your certification is still self-reported.</small>
        @elseif ($decided)
            <span class="em-badge {{ $review->status === 'approved' ? 'active' : ($review->status === 'declined' ? 'rejected' : 'pending') }}">
                {{ CertificationReview::DECISIONS[$review->status] }}
            </span>
            <small>{{ CertificationReview::TYPES[$review->request_type] }} #{{ $review->id }} · {{ $review->reviewed_at->format('M j, Y') }}</small>
            @if ($review->feedback)<p class="mt-2 whitespace-pre-line">{{ $review->feedback }}</p>@endif
            @if ($review->status === 'approved')
                <small>Staff compared your document with your entry. This is not issuer verification.</small>
                @if ($shareable)
                    <small><strong>{{ $review->badge_visible ? 'Badge enabled' : 'Badge hidden' }}</strong> · Your profile and certification settings control who can see it.</small>
                @elseif (! $expired)
                    <small>To share a badge, edit this certification and choose an audience under “Show on profile”.</small>
                @endif
            @else
                <small>Edit the certification or replace its document, then submit a new request with your consent.</small>
            @endif
        @else
            <strong>{{ $item->kind === 'ase' ? 'ASE document review' : 'Previous ASE review' }}</strong>
            @if ($review?->superseded_at)
                <small>{{ $corrected ? 'Your corrections are saved. Review and resubmit the updated evidence.' : 'Your previous review applies only to the old details.' }}</small>
            @elseif ($review?->status === 'withdrawn')
                <small>Request withdrawn {{ $review->updated_at->format('M j, Y') }}.</small>
            @elseif ($review?->status === 'superseded')
                <small>Request closed {{ $review->updated_at->format('M j, Y') }} because the certification changed.</small>
            @endif
            @if ($item->has_current_decision)
                <small>To request another review, correct the details or replace the document first.</small>
            @elseif ($item->kind === 'ase')
                <small>{{ $item->path ? 'Optional review by Car Business Jobs staff.' : 'Save a supporting document to request a review.' }}</small>
            @endif
        @endif
    </div>
    @if ($canEdit && $item->kind === 'ase' && ($expired || $approved || ($due && $review && ! $pending)))
        @include('candidate.certification-followup', ['appeal' => false])
    @endif
    @if ($canEdit && ! $expired && $review?->appealable())
        @include('candidate.certification-followup', ['appeal' => true])
    @elseif ($canEdit && $pending && ! $expired)
        <form method="POST" action="{{ route('candidate.certifications.reviews.destroy', [$item, $review]) }}"
            data-confirm="Withdraw the review request for {{ $item->label() }}? This ends staff permission to inspect the document. Your saved certification and file will stay in your library.">
            @csrf @method('DELETE')
            <button class="em-btn compact"><flux:icon.x-circle class="size-4"/> Withdraw request</button>
        </form>
    @elseif ($canEdit && $shareable)
        <form method="POST" action="{{ route('candidate.certifications.badge', [$item, $review]) }}"
            data-confirm="{{ $review->badge_visible
                ? 'Hide the badge for '.$item->label().' everywhere? The certification name will stay shared with your selected audience.'
                : 'Show the Document reviewed badge for '.$item->label().' to '.($item->visibility === 'employers' ? 'approved employers with profile access' : 'everyone with profile access, including public visitors if your profile is public').'? It can also appear in search, shortlists and existing or future applications. Your document and dates stay private.' }}">
            @csrf @method('PATCH')
            <input type="hidden" name="revision" value="{{ $item->revision }}">
            <input type="hidden" name="visible" value="{{ $review->badge_visible ? 0 : 1 }}">
            @if ($review->badge_visible)
                <button class="em-btn compact"><flux:icon.eye-slash class="size-4"/> Hide badge</button>
            @else
                <button class="em-btn compact primary"><flux:icon.eye class="size-4"/> Show badge</button>
            @endif
        </form>
    @elseif ($canEdit && ! $item->has_current_decision && ! $expired && $item->kind === 'ase')
        @if ($item->path)
            <button type="button" class="em-btn compact primary" aria-haspopup="dialog" aria-controls="{{ $dialog }}"
                @click="document.getElementById('{{ $dialog }}').showModal()">
                <flux:icon.document-text class="size-4"/> {{ $corrected ? 'Resubmit for review' : 'Request review' }}
            </button>
            <dialog id="{{ $dialog }}" class="account-dialog" aria-labelledby="{{ $dialog }}-title"
                x-data="{ consent: false }" @close="consent = false">
                <form method="POST" action="{{ route('candidate.certifications.reviews.store', $item) }}">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $item->revision }}">
                    <input type="hidden" name="consent_version" value="{{ CertificationReview::CONSENT_VERSION }}">
                    <header>
                        <h2 id="{{ $dialog }}-title">{{ $corrected ? 'Submit corrected evidence' : 'Request document review' }}</h2>
                        <button type="button" aria-label="Close" @click="$root.close()"><flux:icon.x-mark class="size-5"/></button>
                    </header>
                    <div class="dialog-content em-fields">
                        <div class="dialog-account">
                            <strong>{{ $item->label() }}</strong>
                            <p>{{ $item->filename }} · {{ Number::fileSize($item->size) }}</p>
                            @if ($item->issued_on)<p>Issued {{ $item->issued_on->format('M j, Y') }}</p>@endif
                            @if ($item->expires_on)<p>Expires {{ $item->expires_on->format('M j, Y') }}</p>@endif
                        </div>
                        <p>Staff will compare the document with your saved details. This does not verify the credential directly with ASE.</p>
                        <p>Employers cannot see this file or its dates. Your profile settings stay the same. You can withdraw while the request is pending.</p>
                        <label class="em-check">
                            <input type="checkbox" name="consent" value="1" x-model="consent" required autocomplete="off">
                            {{ CertificationReview::CONSENT }}
                        </label>
                    </div>
                    <footer>
                        <button type="button" class="em-btn" autofocus @click="$root.close()">Cancel</button>
                        <button class="em-btn primary" type="submit" :disabled="!consent">Submit request</button>
                    </footer>
                </form>
            </dialog>
        @else
            <button type="button" class="em-btn compact" aria-controls="edit-certification-{{ $item->id }}"
                @click="editing = true; $nextTick(() => document.querySelector('#edit-certification-{{ $item->id }} input[type=file]').focus())">
                <flux:icon.document-arrow-up class="size-4"/> Add document
            </button>
        @endif
    @endif
</div>
