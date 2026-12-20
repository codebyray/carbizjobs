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
            @if (auth()->user()->can('messages.moderate') && !auth()->user()->is($account))
                <a class="em-btn" href="{{ route('admin.message-reports.index', ['sender' => $account->id, 'status' => 'all']) }}"><flux:icon.flag class="size-4"/> Message reports</a>
            @endif
            @can('users.security')
                <a class="em-btn" href="{{ route('admin.users.security', $account) }}"><flux:icon.shield-check class="size-4"/> Security &amp; sessions</a>
            @endcan
            @can('audit.view')
                <a class="em-btn" href="{{ route('admin.audit.index', ['subject' => 'user:'.$account->id]) }}"><flux:icon.clock class="size-4"/> Audit history</a>
            @endcan
            @if (isset($history) && $account->status === \App\Enums\UserStatus::Active)
                <x-admin.account-action action="password-reset" :account="$account" :filters="$filters"/>
            @endif
        </div>
    </div>

    <div class="portal-columns user-details">
        <div>
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.identification class="size-5"/> Account details</h2>
                    @can('roles.manage')
                        <a class="em-link" href="{{ route('admin.users.roles', $account) }}">
                            {{ auth()->user()->is($account) ? 'View access' : 'Manage roles' }} <flux:icon.arrow-right class="size-4"/>
                        </a>
                    @endcan
                </header>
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
        @if (isset($history) || isset($moderation))
            <div>
                @isset($moderation)
                    <section class="portal-section">
                        <header class="portal-section-title">
                            <h2><flux:icon.shield-check class="size-5"/> Account moderation</h2>
                        </header>
                        <div class="user-support">
                            @if ($canModerate)
                                <p>{{ match ($account->status) {
                                    \App\Enums\UserStatus::Active => 'Suspend access temporarily or ban the account indefinitely.',
                                    \App\Enums\UserStatus::Suspended => $account->suspended_until
                                        ? 'Suspended until '.$account->suspended_until->format('M j, Y · H:i T').'.'
                                        : 'Suspended until an administrator restores access.',
                                    \App\Enums\UserStatus::Banned => 'This account is banned. Only an administrator can restore access.',
                                } }}</p>
                                <div class="em-row">
                                    @if ($account->status === \App\Enums\UserStatus::Active)
                                        <x-admin.account-action action="suspend" :account="$account" :filters="$filters"/>
                                    @else
                                        <x-admin.account-action action="reinstate" :account="$account" :filters="$filters"/>
                                    @endif
                                    @if ($account->status !== \App\Enums\UserStatus::Banned)
                                        <x-admin.account-action action="ban" :account="$account" :filters="$filters"/>
                                    @endif
                                </div>
                            @else
                                <p>You cannot change the status of this account.</p>
                            @endif
                        </div>
                    </section>
                    <section class="portal-section" id="moderation">
                        <header class="portal-section-title">
                            <h2><flux:icon.lock-closed class="size-5"/> Moderation history</h2>
                            <x-admin.account-action action="note" :account="$account" :filters="$filters"/>
                        </header>
                        @forelse ($moderation as $event)
                            <div class="user-event">
                                <div>
                                    <strong>{{ match ($event->action) {
                                        'note' => 'Private note', 'expired' => 'Suspension expired',
                                        'suspend' => 'Suspended'.($event->suspended_until ? ' until '.$event->suspended_until->format('M j, Y · H:i T') : ''),
                                        'ban' => 'Banned', 'reinstate' => 'Reinstated',
                                    } }}</strong>
                                    <p>{{ $event->action === 'expired' ? 'System' : ($event->actor?->name ?? 'Former administrator') }} · {{ $event->created_at->format('M j, Y · H:i T') }}</p>
                                    <div class="mt-2 whitespace-pre-wrap">{{ $event->comment }}</div>
                                </div>
                            </div>
                        @empty
                            <p class="user-event">No status changes or private notes yet.</p>
                        @endforelse
                        @if ($moderation->hasPages())
                            <div class="p-4">{{ $moderation->fragment('moderation')->links() }}</div>
                        @endif
                    </section>
                @endisset
                @isset($history)
                <section class="portal-section">
                    <header class="portal-section-title"><h2><flux:icon.clock class="size-5"/> Recent support requests</h2></header>
                    @if ($account->status !== \App\Enums\UserStatus::Active)
                        <p class="user-event">Support emails are available only for active accounts.</p>
                    @elseif (! $account->hasVerifiedEmail())
                        <div class="user-event">
                            <x-admin.account-action action="verification" :account="$account" :filters="$filters"/>
                        </div>
                    @endif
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
                @endisset
            </div>
        @endif
    </div>
</x-employer.layout>
