<x-employer.layout title="Connected accounts">
    <div class="em-editor">
        <a class="em-link" href="{{ route('security.edit') }}">← Back to security settings</a>
        <div class="em-heading">
            <div>
                <h1>Connected accounts</h1>
                <p>Connect an account you own to sign in to {{ auth()->user()->email }}. @if (auth()->user()->hasPassword()) You can still use your password. @else Keep at least one enabled provider or <a class="em-link" href="{{ route('security.edit') }}">add a password</a>. @endif</p>
            </div>
        </div>
        @if ($staff)
            <p>Staff sign-in requires a password on file and a CarBizJobs two-factor check each time. Only accounts connected as staff work for staff sign-in.</p>
        @endif
        @if ($pending)
            @php($name = \App\Enums\SocialProvider::from($pending['provider'])->label())
            <section class="em-card em-fields" aria-labelledby="connection-review">
                <h2 id="connection-review">Connect this {{ $name }} account?</h2>
                @if ($pending['hint'])
                    <strong class="wrap-anywhere">{{ $pending['hint'] }}</strong>
                @endif
                <p>This account will let you sign in with {{ $name }}. Confirm only if you recognize it. Your password and two-factor settings will stay the same.</p>
                <form method="post" action="{{ route('security.connections.confirm') }}" class="em-row">
                    @csrf
                    <input type="hidden" name="nonce" value="{{ $pending['nonce'] }}">
                    <button class="em-btn primary" name="action" value="connect"><flux:icon.check class="size-4"/> Confirm connection</button>
                    <button class="em-btn" name="action" value="cancel">Cancel</button>
                </form>
            </section>
        @endif
        <section class="em-card em-fields" aria-label="Account connections">
            @forelse ($providers as $provider)
                @php($account = $connections->get($provider->value))
                @if (!$loop->first) <div class="border-t border-[var(--line)]"></div> @endif
                <div class="em-row justify-between">
                    <div class="min-w-0 space-y-1.5">
                        <div class="em-row">
                            <h2>{{ $provider->label() }}</h2>
                            @if ($account)
                                <span class="em-badge active">Connected</span>
                            @elseif ($pending && $pending['provider'] === $provider->value)
                                <span class="em-badge pending">Awaiting confirmation</span>
                            @endif
                        </div>
                        @if ($account)
                            <p class="wrap-anywhere">{{ $account->display_hint ? $account->display_hint.' · ' : '' }}Connected {{ $account->created_at->format('M j, Y') }}</p>
                            @if ($account->staff !== $staff)
                                <p>Your access changed. Disconnect and reconnect this provider to use it with your current role.</p>
                            @elseif (!$provider->available('login', $staff))
                                <p>Provider currently unavailable.</p>
                            @endif
                        @endif
                    </div>
                    @if ($account && $account->id === $protected)
                        <span class="em-badge pending">Only sign-in method</span>
                    @elseif ($account)
                        <form method="post" action="{{ route('security.connections.destroy', $account) }}"
                              data-confirm="Remove the {{ $provider->label() }} connection from your Car Business Jobs account? You won’t be able to sign in with {{ $provider->label() }}. Your other sign-in methods and interview calendars will stay the same.">
                            @csrf @method('DELETE')
                            <button class="em-btn danger compact" aria-label="Disconnect {{ $provider->label() }}"><flux:icon.x-mark class="size-4"/> Disconnect</button>
                        </form>
                    @elseif (!$pending)
                        <form method="post" action="{{ route('security.connections.start', $provider) }}">
                            @csrf
                            <button class="em-btn primary compact" aria-label="Connect {{ $provider->label() }}"><flux:icon.link class="size-4"/> Connect</button>
                        </form>
                    @endif
                </div>
            @empty
                <div class="em-row"><flux:icon.link class="size-5"/><h2>No providers available yet</h2></div>
                <p>Google, LinkedIn and Facebook will appear here when enabled.@if ($staff && auth()->user()->can('settings.manage')) <a class="em-link" href="{{ route('admin.platform.social') }}#staff-policies">Manage staff providers →</a>@endif</p>
            @endforelse
        </section>
        <p>These connections do not grant calendar access. @if (auth()->user()->can(['use-interviews', 'applications.own.update']))
            Manage interview calendars under <a class="em-link" href="{{ route('interviews.availability') }}">Interviews → Availability</a>.
        @endif</p>
    </div>
    <x-admin.confirm-action/>
</x-employer.layout>
