<x-employer.layout title="Social sign-in">
    <div class="em-heading">
        <div>
            <h1>Social sign-in</h1>
            <p>Manage candidate and employer access separately from <a class="em-link" href="#staff-policies">administrator sign-in</a>.</p>
        </div>
        @can('reports.view')
            <a class="em-btn" href="{{ route('admin.analytics.social') }}"><flux:icon.chart-bar class="size-4"/> Adoption analytics</a>
        @endcan
    </div>

    <h2 class="mb-3">Candidates and employers</h2>
    <div class="grid gap-5 xl:grid-cols-3">
        @foreach ($providers as $provider)
            @php
                $policy = \App\Models\PlatformSetting::option($provider->setting());
                $issue = $provider->environmentIssue();
                $dependent = $dependencies[$provider->value] ?? 0;
                $protected = $dependent && $provider->available();
            @endphp
            <form class="em-card em-fields content-start" method="post" action="{{ route('admin.platform.social.update', $provider) }}"
                x-data="{ mode: @js($policy), labels: @js($modes) }"
                data-confirm="Change the {{ $provider->label() }} policy?"
                :data-confirm="'Change {{ $provider->label() }} from {{ $modes[$policy] }} to ' + labels[mode] + '? Existing sessions and connections will stay in place.'">
                @csrf
                @method('PUT')
                <input type="hidden" name="revision" value="{{ $revision }}">
                <div class="em-row justify-between">
                    <h2>{{ $provider->label() }}</h2>
                    <span @class(['em-badge', 'active' => $provider->available(), 'pending' => ! $provider->available()])>
                        {{ $issue ?? $modes[$policy] }}
                    </span>
                </div>
                <dl class="grid gap-2 text-sm">
                    <div class="flex justify-between gap-2"><dt>Connected members</dt><dd class="font-bold">{{ number_format(($connections[$provider->value] ?? 0) - ($staffLinks[$provider->value] ?? 0)) }}</dd></div>
                    <div class="flex justify-between gap-2"><dt>No backup sign-in</dt><dd class="font-bold">{{ number_format($dependent) }}</dd></div>
                </dl>
                <label>{{ $provider->label() }} policy
                    <select name="mode" id="policy-{{ $provider->value }}" x-model="mode" required>
                        @foreach ($modes as $value => $label)
                            <option value="{{ $value }}" @selected($policy === $value) @disabled($protected && $value === 'paused')>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                @if ($protected)
                    <p>Some members rely on {{ $provider->label() }} alone. Use Sign-in only until they add a backup.</p>
                @endif
                <button class="em-btn primary" :disabled="mode === @js($policy)">Save {{ $provider->label() }} policy</button>
                @if ($issue)
                    <p>Saved changes take effect only when the environment enables {{ $provider->label() }} and supplies both credentials.</p>
                @endif
                <div class="min-w-0 border-t border-[var(--line)] pt-3">
                    <strong class="text-sm">Callback URL</strong>
                    <small class="wrap-anywhere select-all">{{ config('services.'.$provider->driver().'.redirect') }}</small>
                </div>
            </form>
        @endforeach
    </div>

    <section class="mt-7 scroll-mt-28" id="staff-policies">
        <h2>Administrators and staff</h2>
        <p class="mt-1 mb-4">Existing staff must verify their email, keep a local password and complete CarBizJobs two-factor authentication. Staff sign-in never creates accounts or grants roles.</p>
        <div class="grid gap-5 xl:grid-cols-3">
            @foreach ($providers as $provider)
                @php
                    $policy = \App\Models\PlatformSetting::option($provider->setting(true));
                    $active = $provider->available('login', true);
                @endphp
                <form class="em-card em-fields content-start" method="post" action="{{ route('admin.platform.social.update', $provider) }}"
                    x-data="{ mode: @js($policy), labels: @js($modes) }"
                    data-confirm="Change the {{ $provider->label() }} staff policy?"
                    :data-confirm="'Change {{ $provider->label() }} staff access from {{ $modes[$policy] }} to ' + labels[mode] + '? Member policies and existing sessions stay unchanged.'">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="audience" value="staff">
                    <input type="hidden" name="revision" value="{{ $revision }}">
                    <div class="em-row justify-between">
                        <h3 class="font-bold">{{ $provider->label() }}</h3>
                        <span class="em-badge {{ $active ? 'active' : 'pending' }}">{{ $provider->environmentIssue() ?? $modes[$policy] }}</span>
                    </div>
                    <p>{{ number_format($staffLinks[$provider->value] ?? 0) }} staff connections</p>
                    <label>{{ $provider->label() }} staff policy
                        <select name="mode" id="staff-policy-{{ $provider->value }}" x-model="mode" required>
                            @foreach ($modes as $value => $label)
                                <option value="{{ $value }}" @selected($policy === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="em-btn primary" :disabled="mode === @js($policy)">Save {{ $provider->label() }} staff policy</button>
                </form>
            @endforeach
        </div>
    </section>

    <section class="em-card em-fields mt-5">
        <h2>How these policies work</h2>
        <div class="grid gap-5 md:grid-cols-3">
            <div><strong>Enabled</strong><p>Members can sign in and connect accounts. New members can register under your <a class="em-link" href="{{ route('admin.platform.edit') }}#registration">registration rules</a>.</p></div>
            <div><strong>Sign-in only</strong><p>Existing connections keep working. New registrations and connections stop.</p></div>
            <div><strong>Paused</strong><p>Stops all new sign-ins, registrations and links through this provider. Existing connections, sessions and interview calendars stay intact.</p></div>
        </div>
        <p>A backup is a password or another available sign-in provider. Environment switches take precedence over saved policies. Keep credentials in the environment.</p>
    </section>
</x-employer.layout>
