<x-employer.layout :title="$account ? 'Security & sessions' : 'Sign-in history'">
    <a class="em-link" href="{{ $personal ? route('security.edit') : ($account ? route('admin.users.show', $account) : route('admin.users.index')) }}">
        ← Back to {{ $personal ? 'security settings' : ($account ? 'user details' : 'users') }}
    </a>
    <div class="em-heading">
        <div>
            <h1>{{ $account ? 'Security & sessions' : 'Sign-in history' }}</h1>
            <p>{{ $account ? $account->name.' · '.$account->email : 'Review successful and failed sign-ins across all accounts for the last 90 days.' }}</p>
        </div>
        @if ($account && ! $personal)
            @if ($canManage)
                <x-security-action :account="$account" action="sessions-revoked"/>
            @elseif ($account->is(auth()->user()))
                <a class="em-btn" href="{{ route('security.sessions') }}">Manage my sessions →</a>
            @endif
        @endif
    </div>

    @if ($account)
        @unless ($personal)
            <section class="portal-section security-policy">
                <div class="user-identity">
                    <span class="user-avatar"><flux:icon.shield-check class="size-5"/></span>
                    <div>
                        <h2>Two-factor authentication</h2>
                        <p>{{ $account->hasEnabledTwoFactorAuthentication() ? 'Enabled' : 'Not set up' }}
                            @if ($account->can('admin.access'))
                                · {{ $account->staff_two_factor_required ? 'Required for administration' : 'Optional for administration' }}
                            @endif
                        </p>
                    </div>
                </div>
                @if ($canManage && $account->hasVerifiedEmail() && $account->can('admin.access'))
                    <x-security-action :account="$account" :action="$account->staff_two_factor_required ? 'two-factor-optional' : 'two-factor-required'"/>
                @endif
            </section>
        @endunless
        <section class="portal-section security-sessions">
            <header class="portal-section-title">
                <h2><flux:icon.computer-desktop class="size-5"/> Active sessions</h2>
                <span class="platform-context">{{ $sessions->count() }} active</span>
            </header>
            @forelse ($sessions as $activity)
                <div class="security-row">
                    <div class="user-identity">
                        <span class="user-avatar"><flux:icon.computer-desktop class="size-5"/></span>
                        <div><strong>{{ $activity->device }}</strong><p>First IP · {{ $activity->ip ?? 'IP unavailable' }}</p></div>
                    </div>
                    <div><small>First seen</small>{{ $activity->created_at->format('M j, Y · H:i T') }}</div>
                    <div><small>Last active</small>{{ $activity->last_active_at->diffForHumans() }}</div>
                    @if ($activity->id === session('security_session'))
                        <span class="em-badge active">This session</span>
                    @elseif ($canManage)
                        <x-security-action :account="$account" action="session-revoked" :activity="$activity" :personal="$personal"/>
                    @endif
                </div>
            @empty
                <p class="security-empty">No active sessions recorded.</p>
            @endforelse
        </section>
    @endif

    <section class="portal-section">
        <header class="portal-section-title">
            <h2><flux:icon.clock class="size-5"/> {{ $account ? 'Sign-in history · 90 days' : 'Sign-in attempts' }}</h2>
            <nav aria-label="Filter sign-in history" class="security-filter">
                @foreach (['' => 'All', 'success' => 'Successful', 'failed' => 'Failed'] as $result => $label)
                    <a href="{{ request()->url().($result ? '?result='.$result : '') }}"
                        @if ((string) $filter === $result) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        </header>
        @forelse ($history as $entry)
            <div class="security-row">
                <div>
                    @if ($account)
                        <strong>{{ $entry->device }}</strong>
                    @elseif ($entry->user)
                        <a class="em-link" href="{{ route('admin.users.security', $entry->user) }}">{{ $entry->user->name }}</a>
                    @else
                        <strong>Unmatched account</strong>
                    @endif
                    <small>{{ $entry->created_at->format('M j, Y · H:i T') }}</small>
                </div>
                <div>
                    <small>{{ $account ? 'IP address' : $entry->device }}</small>
                    {{ $entry->ip ?? 'Unavailable' }}
                </div>
                <div>
                    <span class="em-badge {{ $entry->last_active_at ? 'active' : 'rejected' }}">{{ \App\Models\LoginActivity::OUTCOMES[$entry->outcome] }}</span>
                    @if ($entry->alerted)<small>Security alert queued</small>@endif
                </div>
                @if ($entry->ended_at)
                    <div><small>{{ $entry->end_reason }}</small>{{ $entry->ended_at->format('M j, H:i T') }}</div>
                @endif
            </div>
        @empty
            <p class="security-empty">No matching sign-ins in the past 90 days.</p>
        @endforelse
    </section>
    <div class="mt-5">{{ $history->links() }}</div>
</x-employer.layout>
