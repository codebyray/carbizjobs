<x-employer.layout title="User details">
    <a class="em-link" href="{{ route('admin.users.index', $filters) }}">← Back to users</a>
    <div class="em-heading">
        <div class="user-identity">
            <span class="user-avatar large" aria-hidden="true">{{ $account->initials() }}</span>
            <div>
                <h1>{{ $account->name }}</h1>
                <p>{{ $account->email }}</p>
            </div>
        </div>
        <div class="em-row">
            <span class="platform-context">User #{{ $account->id }}</span>
            <span class="em-badge {{ $account->status->value }}">{{ $account->status->name }}</span>
        </div>
    </div>

    <div class="portal-columns user-details">
        <div>
            <section class="portal-section">
                <header class="portal-section-title"><h2><flux:icon.identification class="size-5"/> Account details</h2></header>
                <dl class="user-facts">
                    <div>
                        <dt>Roles</dt>
                        <dd>{{ $account->roles->pluck('name')->map(fn ($role) => Str::headline($role))->join(', ') ?: 'No role assigned' }}</dd>
                    </div>
                    <div>
                        <dt>Email verification</dt>
                        <dd @class(['user-verification', 'pending' => ! $account->hasVerifiedEmail()])>
                            {{ $account->email_verified_at?->format('M j, Y · H:i T') ?? 'Unverified' }}
                        </dd>
                    </div>
                    <div><dt>Registered</dt><dd>{{ $account->created_at?->format('M j, Y · H:i T') ?? 'Unknown' }}</dd></div>
                    <div><dt>Last login</dt><dd>{{ $account->last_login_at?->format('M j, Y · H:i T') ?? 'Not recorded' }}</dd></div>
                    <div><dt>Two-factor authentication</dt><dd>{{ $account->hasEnabledTwoFactorAuthentication() ? 'Enabled' : 'Off' }}</dd></div>
                </dl>
            </section>

            @isset($activity)
                <section class="portal-section">
                    <header class="portal-section-title"><h2><flux:icon.bookmark class="size-5"/> Candidate activity</h2></header>
                    <dl class="user-facts">
                        @foreach ($activity as $label => $count)
                            <div><dt>{{ $label }}</dt><dd>{{ number_format($count) }}</dd></div>
                        @endforeach
                    </dl>
                </section>
            @endisset
            @isset($companies)
                <section class="portal-section" id="companies">
                    <header class="portal-section-title">
                        <h2><flux:icon.building-office class="size-5"/> Companies</h2>
                        <span class="platform-context">{{ number_format($companies->total()) }}</span>
                    </header>
                    <x-admin.companies :companies="$companies" empty="No companies yet."/>
                    @if ($companies->hasPages())
                        <div class="p-4">{{ $companies->fragment('companies')->links() }}</div>
                    @endif
                </section>
            @endisset
            @isset($jobs)
                <section class="portal-section" id="jobs">
                    <header class="portal-section-title">
                        <h2><flux:icon.briefcase class="size-5"/> Job listings</h2>
                        <span class="platform-context">{{ number_format($jobs->total()) }}</span>
                    </header>
                    <x-admin.listings :jobs="$jobs" empty="No submitted jobs yet."/>
                    @if ($jobs->hasPages())
                        <div class="p-4">{{ $jobs->fragment('jobs')->links() }}</div>
                    @endif
                </section>
            @endisset
        </div>
        @isset($history)
            <div>
                <section class="portal-section">
                    <header class="portal-section-title"><h2><flux:icon.shield-check class="size-5"/> Sign-in support</h2></header>
                    <div class="user-support">
                        @if ($account->status === \App\Enums\UserStatus::Active)
                            <p>Send a link to the account email so the user can complete the request.</p>
                            @foreach (['verification' => 'Resend verification email', 'password-reset' => 'Send password reset link'] as $action => $label)
                                @continue($action === 'verification' && $account->hasVerifiedEmail())
                                <details name="support-action">
                                    <summary>
                                        <flux:icon :icon="$action === 'verification' ? 'envelope' : 'key'" class="size-5"/>
                                        {{ $label }}
                                        <flux:icon.chevron-down class="ms-auto size-4"/>
                                    </summary>
                                    <form method="POST" action="{{ route('admin.users.support', ['user' => $account, 'action' => $action] + $filters) }}">
                                        @csrf
                                        <p>Send {{ $action === 'verification' ? 'a verification email' : 'a password reset link' }} to <strong>{{ $account->email }}</strong>?</p>
                                        <button type="submit" class="em-btn primary">Confirm and send</button>
                                    </form>
                                </details>
                            @endforeach
                        @else
                            <p>Support emails are available only for active accounts.</p>
                        @endif
                    </div>
                </section>
                <section class="portal-section">
                    <header class="portal-section-title"><h2><flux:icon.clock class="size-5"/> Recent support requests</h2></header>
                    @forelse ($history as $event)
                        <div class="user-event">
                            <div>
                                <strong>{{ $event->action === 'verification' ? 'Verification email' : 'Password reset link' }}</strong>
                                <p>{{ $event->actor?->name ?? 'Former administrator' }} · {{ $event->created_at->format('M j, Y · H:i T') }}</p>
                            </div>
                            <span @class(['em-badge', 'active' => $event->outcome === 'sent', 'rejected' => $event->outcome === 'failed'])>
                                {{ match ($event->outcome) {
                                    'verified' => 'Already verified', 'throttled' => 'Rate limited', 'inactive' => 'Inactive',
                                    default => ucfirst($event->outcome),
                                } }}
                            </span>
                        </div>
                    @empty
                        <p class="user-event">No support emails requested yet.</p>
                    @endforelse
                </section>
            </div>
        @endisset
    </div>
</x-employer.layout>
