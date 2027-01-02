@php
    use App\Models\EmployerVerification;
    $prefix = 'employer.companies.verification.';
    $stale = $checking && $checking->created_at->lte(now()->subDays(EmployerVerification::PROOF_DAYS));
@endphp
<header class="business-title" data-notice="{{ session('notice') }}" data-verify-state="{{ $pending ? 'Verification pending' : ($current ? ($canStart ? 'Renew verification' : 'Business verified') : 'Verify business') }}">
    <x-employer.logo :company="$company"/>
    <div class="min-w-0 flex-1">
        <h2 id="business-title">{{ $company->name }}</h2>
        <p>Business verification · Free on every plan</p>
    </div>
    <button type="button" aria-label="Close verification" data-close-verification><flux:icon.x-mark class="size-5"/></button>
</header>
<div class="business-body wrap-anywhere">
    @if ($current)<span class="em-badge active">Verified until {{ $current->expires_at->format('M j, Y') }}</span>@endif
    <section class="em-fields">
        <h2>{{ $pending ? 'Awaiting review' : ($current ? ($canStart ? 'Renew your verification' : 'Business verified') : 'Verify your business') }}</h2>
        @if ($pending)
            <p>Request #{{ $pending->id }} was submitted on {{ $pending->submitted_at->format('M j, Y') }}. We’ll notify you when the review is complete.</p>
            <form method="post" action="{{ route($prefix.'withdraw', [$company, $pending]) }}" data-confirm="Withdraw this request and delete its supporting evidence?">
                @csrf @method('DELETE')
                <button class="em-btn danger compact">Withdraw request</button>
            </form>
        @elseif ($current && ! $canStart)
            <p>You can renew starting {{ $current->expires_at->subDays(EmployerVerification::RENEW_DAYS)->format('M j, Y') }}. We’ll remind you when it’s time.</p>
        @else
            <p>Our team reviews every request. Verification lasts one year and is separate from company approval and billing.</p>
            @if ($current)<p>Renewing early keeps your remaining days. Your current verification stays active until its expiration date.</p>@endif
        @endif
        <small>Changing the company name, website or owner requires a new review.</small>
    </section>
    @if ($canStart)
        @if ($domain)
            <section class="em-fields">
                <h2>Business email and domain</h2>
                <p>Use this option if you manage email and DNS for <strong>{{ $domain }}</strong>. Complete both checks within seven days. Otherwise, choose manual review below.</p>
                @if ($stale)<p>These checks expired. Request a fresh code to start again.</p>@endif
                @if ($checking?->email_verified_at && ! $stale)
                    <p><span class="em-badge active">Email confirmed</span> {{ $checking->email }}</p>
                    @if ($checking->domain_verified_at)
                        <p><span class="em-badge active">Domain confirmed</span> {{ $domain }}</p>
                        @include('employer.companies.verification-form', ['method' => 'domain'])
                    @else
                        <h3>Confirm your domain</h3>
                        <p>Add a TXT record with your DNS provider. If it adds your domain automatically, enter just <code>_carbizjobs</code> as the name.</p>
                        <label>Record name<input readonly value="_carbizjobs.{{ $domain }}"></label>
                        <label>TXT value<textarea readonly rows="3">{{ $checking->dns_token }}</textarea></label>
                        <form method="post" action="{{ route($prefix.'dns', [$company, $checking]) }}">
                            @csrf
                            <button class="em-btn primary">Check DNS record</button>
                        </form>
                    @endif
                @else
                    <form class="em-fields" method="post" action="{{ route($prefix.'email', $company) }}" data-confirm="Send a new verification code? Any previous code will expire.">
                        @csrf
                        <label>Business email<input type="email" name="email" required maxlength="254" value="{{ old('email', $checking?->email) }}" placeholder="{{ 'name@'.$domain }}"></label>
                        <div><button class="em-btn {{ $checking && ! $stale ? 'compact' : 'primary' }}">{{ $checking && ! $stale ? 'Resend code' : 'Send verification code' }}</button></div>
                    </form>
                    @if ($checking && ! $stale)
                        <form class="em-fields" method="post" action="{{ route($prefix.'confirm', [$company, $checking]) }}">
                            @csrf
                            <label>8-digit code sent to {{ $checking->email }}<input name="code" inputmode="numeric" autocomplete="one-time-code" required pattern="[0-9]{8}" maxlength="8"></label>
                            <small>Codes expire after 15 minutes.</small>
                            <div><button class="em-btn primary">Confirm email</button></div>
                        </form>
                    @endif
                @endif
            </section>
        @endif
        <details class="manual-review" @if (! $domain || old('method') === 'manual') open @endif>
            <summary class="cursor-pointer font-bold">Manual review · No company domain required</summary>
            <p class="my-4">Independent shop or no DNS access? Tell us how to confirm your connection to the business using public information.</p>
            @include('employer.companies.verification-form', ['method' => 'manual'])
        </details>
    @endif
    @if ($history->isNotEmpty())
        <section class="portal-section">
            <header class="portal-section-title"><h2>Verification history</h2></header>
            @foreach ($history as $case)
                <article class="pm-review-row">
                    <div>
                        <strong>#{{ $case->id }} · {{ $case->renewal ? 'Renewal' : 'Verification' }} · {{ $case->method === 'manual' ? 'Manual' : 'Email and domain' }}</strong>
                        <p>Submitted {{ $case->submitted_at->format('M j, Y') }} @if ($case->reviewed_at) · Reviewed {{ $case->reviewed_at->format('M j, Y') }} @endif</p>
                        @if (in_array($case->status, ['declined', 'revoked'], true))
                            <a class="em-link" href="{{ route('support.create', ['category' => 'dispute', 'company' => $company->id]) }}">Dispute verification decision →</a>
                        @endif
                        @if ($case->feedback)<p class="whitespace-pre-line">{{ $case->feedback }}</p>@endif
                        @if ($case->revoked_at)<p>Revoked {{ $case->revoked_at->format('M j, Y') }} · {{ $case->revocation_reason }}</p>@endif
                    </div>
                    <span class="em-badge">{{ $case->label() }}</span>
                </article>
            @endforeach
        </section>
        {{ $history->links() }}
    @endif
</div>
