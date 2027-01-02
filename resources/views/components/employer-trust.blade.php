@props(['trust', 'reportSlug' => null])
@if ($trust && ($trust->memberSince || $trust->expiresOn || $trust->responseWindow))
    <div class="employer-trust">
        <details class="board-wrap">
            <summary>
                @if ($trust->expiresOn)
                    <x-business-badge/>
                @endif
                @if ($trust->memberSince)
                    <span><flux:icon.building-office class="size-4"/> Member since {{ $trust->memberSince }}</span>
                @endif
                @if ($trust->responseWindow)
                    <span><flux:icon.clock class="size-4"/> Usually responds within {{ $trust->responseWindow }}</span>
                @endif
                <span class="trust-toggle">Employer details <flux:icon.chevron-down class="size-4"/></span>
            </summary>
            <div class="trust-facts">
                @if ($trust->expiresOn)
                    <section>
                        <h2>Business verification</h2>
                        <p>Car Business Jobs reviewed the business and the account owner’s authority to represent it. Always check individual job offers.</p>
                        <p class="font-semibold">@if ($trust->verifiedOn)Reviewed {{ $trust->verifiedOn }} · @endif Valid until {{ $trust->expiresOn }} UTC</p>
                    </section>
                @endif
                @if ($trust->memberSince)
                    <section>
                        <h2>Company membership</h2>
                        <p>This company profile joined Car Business Jobs in {{ $trust->memberSince }}. The business may have been operating longer.</p>
                        <a href="{{ route('safety') }}#employer-indicators">How employer indicators work →</a>
                        @if ($reportSlug)
                            <a class="mt-2 block" rel="nofollow" href="{{ route('guest.support.create', ['category' => 'impersonation', 'reported_company' => $reportSlug]) }}">Report company impersonation →</a>
                        @endif
                    </section>
                @endif
                @if ($trust->responseWindow)
                    <section>
                        <h2>Quick Apply responses</h2>
                        <p>This employer responded to at least 80% of eligible Quick Apply submissions within {{ $trust->responseWindow }} over a 90-day period ending a week ago. Response times can vary.</p>
                    </section>
                @endif
            </div>
        </details>
    </div>
@endif
