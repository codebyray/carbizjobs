<header>
    <span class="user-avatar"><flux:icon.shield-check class="size-5"/></span>
    <h2 id="review-title">Business verification #{{ $case->id }}</h2>
    <button type="button" aria-label="Close" data-cancel><flux:icon.x-mark class="size-5"/></button>
</header>
<div @class(['credential-inspection' => $case->mime])>
    @if ($case->mime)
        <div class="credential-evidence">
            @if ($case->mime === 'application/pdf')
                <iframe title="Private business document" src="{{ route('admin.verifications.document', $case) }}"></iframe>
            @else
                <img alt="Private business document" src="{{ route('admin.verifications.document', $case) }}">
            @endif
        </div>
    @endif
    <form method="post" action="{{ route('admin.verifications.decide', $case) }}" data-confirm="Save this verification decision?">
        @csrf @method('PATCH')
        <div class="dialog-content wrap-anywhere">
            <div class="dialog-account">
                <strong>{{ $case->business_name }}</strong>
                <p>Owner · {{ $company->user->name }} · {{ $company->user->email }}</p>
                <p>{{ collect([$company->address, $company->city, $company->state_code, $company->zip_code, $company->phone])->filter()->join(' · ') }}</p>
                <p>{{ $company->website }}</p>
                @if ($case->method === 'domain')
                    <p>Email confirmed · {{ $case->email }} · {{ $case->email_verified_at->format('M j, Y') }}</p>
                    <p>DNS confirmed · {{ $case->domain }} · {{ $case->domain_verified_at->format('M j, Y') }}</p>
                @else
                    <p>Manual review · No domain proof</p>
                @endif
            </div>
            @if ($case->statement)<p class="whitespace-pre-line">{{ $case->statement }}</p>@endif
            <p>Use an independent source such as a business registry or a publicly listed phone number. Check the owner’s authority before approving. Evidence is deleted after your decision.</p>
            <label class="em-check"><input type="checkbox" name="checked" value="1" data-identity-check> I confirmed the business and the owner’s authority.</label>
            <label>Message to owner (required to decline)
                <textarea name="feedback" rows="3" minlength="5" maxlength="1000" placeholder="Explain what to correct. Omit sensitive details."></textarea>
            </label>
        </div>
        <footer>
            <button type="submit" name="decision" value="declined" class="em-btn danger" data-decision="Decline request #{{ $case->id }} and share your message with the owner?">Decline</button>
            <button type="submit" name="decision" value="approved" class="em-btn primary" data-decision="Verify {{ $case->business_name }} for one year and notify the owner?">Approve</button>
        </footer>
    </form>
</div>
