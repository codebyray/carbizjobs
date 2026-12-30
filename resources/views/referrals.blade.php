<x-employer.layout title="Referrals">
    <div class="em-heading">
        <div>
            <h1>Referrals</h1>
            <p>Invite someone new to Car Business Jobs. Track results here while their identity stays private.</p>
        </div>
    </div>
    @php
        $cards = $companies->mapWithKeys(fn ($company) => [$company->id => $company->name]);
        if (auth()->user()->can('candidate-portal')) {
            $cards->prepend('Invite a job seeker', 'candidate');
        }
    @endphp
    <div class="grid min-w-0 items-start gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(280px,1fr)]">
        <div class="grid min-w-0 gap-5">
            @if (! $enabled)
                <p class="em-card">New referrals are paused. Existing signups and earned credits are preserved.</p>
            @endif
            @foreach ($cards as $key => $label)
                @php
                    $link = $links->get($key);
                    $role = $key === 'candidate' ? 'candidate' : 'employer';
                    $mode = \App\Models\PlatformSetting::registrationMode($role);
                @endphp
                <section class="portal-section min-w-0">
                    <header class="portal-section-title">
                        <h2><flux:icon :icon="$role === 'employer' ? 'building-office' : 'users'" class="size-5"/> {{ $label }}</h2>
                        @if ($role === 'employer' && auth()->user()->can('subscription.own.view'))
                            <a href="{{ route('employer.plan', ['company' => $key]) }}#promotion-credits">View credits <flux:icon.arrow-right class="size-4"/></a>
                        @endif
                    </header>
                    <div class="em-fields p-5">
                        <p>{{ $role === 'employer' ? 'Invite another automotive employer. Any earned credits belong to this company.' : 'Help a friend find automotive jobs. Candidate referrals do not earn rewards.' }}</p>
                        @if ($mode === 'paused')
                            <p>Registration is paused for this account type.</p>
                        @elseif ($enabled)
                            @if ($mode === 'invite')
                                <p>Visitors join the waitlist. They still need an approved invitation.</p>
                            @endif
                            @if ($link)
                                <div class="flex min-w-0 flex-col gap-3 sm:flex-row" x-data="{ result: '' }">
                                    <input class="min-w-0 grow" readonly x-ref="url" @click="$el.select()" aria-label="Referral link for {{ $label }}" value="{{ route('referrals.open', $link->code) }}">
                                    <button type="button" class="em-btn primary shrink-0"
                                        @click="result = ''; $refs.url.select(); $nextTick(async () => { try { await navigator.clipboard.writeText($refs.url.value); result = 'copied' } catch { result = 'manual' } })">
                                        <flux:icon.clipboard class="size-4"/> Copy link
                                    </button>
                                    <template x-if="result === 'copied'"><x-portal-toast message="Referral link copied."/></template>
                                    <template x-if="result === 'manual'"><x-portal-toast :error="true" message="Use your device’s Copy command on the selected link."/></template>
                                </div>
                            @else
                                <form method="POST" action="{{ route('referrals.store') }}">
                                    @csrf
                                    <input type="hidden" name="role" value="{{ $role }}">
                                    @if ($role === 'employer')
                                        <input type="hidden" name="company" value="{{ $key }}">
                                    @endif
                                    <button class="em-btn primary"><flux:icon.link class="size-4"/> Create referral link</button>
                                </form>
                            @endif
                        @endif
                        @if ($link)
                            <dl @class(['grid grid-cols-2 gap-3 border-t border-[var(--line)] pt-4', 'sm:grid-cols-4' => $role === 'employer'])>
                                @foreach (['visits' => 'Link visits', 'signups' => 'Signups'] + ($role === 'employer' ? ['earned' => 'Credits earned', 'available' => 'Available credits'] : []) as $field => $title)
                                    <div><dt class="text-sm">{{ $title }}</dt><dd class="mt-1 text-2xl font-bold">{{ number_format($link->{$field}) }}</dd></div>
                                @endforeach
                            </dl>
                            @if ($link->pending)
                                <p class="text-sm">{{ $link->pending }} awaiting first publication.</p>
                            @endif
                        @endif
                    </div>
                </section>
            @endforeach
            @if (auth()->user()->can(['employer-portal', 'company.own.view']) && $companies->isEmpty())
                <section class="em-card em-fields">
                    <h2>Invite an employer</h2>
                    <p>You can create a referral link once a company you own is approved.</p>
                    <a class="em-link" href="{{ route('employer.companies.index') }}">View companies →</a>
                </section>
            @endif
        </div>
        <aside class="em-card em-fields">
            @if (auth()->user()->can('employer-portal'))
                <h2>How rewards work</h2>
                <p>Earn <strong>one {{ $type->label() }} credit</strong> when a new employer you refer publishes their first job with an approved company.</p>
                <p>Each referring company can earn up to {{ $limit }} {{ Str::plural('credit', $limit) }} per calendar month (UTC). Credits expire after {{ $days }} {{ Str::plural('day', $days) }}.</p>
                <p>Terms at publication apply. Self-referrals, renewals and additional listings don’t qualify.</p>
                <p>On a live job, choose <strong>Promote this job → Use referral credit</strong>.</p>
            @else
                <h2>Sharing your link</h2>
                <p>Send the link directly or share it on social media. Friends can use it to create a candidate account.</p>
                <p>Your profile visibility stays the same. The link contains no name or contact details.</p>
            @endif
        </aside>
    </div>
</x-employer.layout>
