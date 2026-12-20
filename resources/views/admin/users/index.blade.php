<x-employer.layout title="Users">
    <div class="em-heading">
        <div>
            <h1>Users</h1>
            <p>Find an account, check access and help with sign-in.</p>
        </div>
        @can('users.security')
            <a class="em-btn" href="{{ route('admin.users.history') }}"><flux:icon.clock class="size-4"/> Sign-in history</a>
        @endcan
    </div>

    <div class="portal-metrics user-counts">
        <x-portal.metric icon="users" label="All users" :value="$total" :href="route('admin.users.index')"/>
        @foreach (['candidate' => ['Candidates', 'user-circle', 'purple'], 'employer' => ['Employers', 'building-office', 'green']] as $role => [$label, $icon, $tone])
            @if ($roleCounts->has($role))
                <x-portal.metric :icon="$icon" :tone="$tone" :label="$label" :value="$roleCounts[$role]" :href="route('admin.users.index', ['role' => $role])"/>
            @endif
        @endforeach
        <x-portal.metric icon="envelope" tone="amber" label="Unverified email" :value="$unverified"
            :href="route('admin.users.index', ['verification' => 'unverified'])"/>
    </div>

    <section class="portal-section user-directory">
        <header class="portal-section-title">
            <h2><flux:icon.identification class="size-5"/> User directory</h2>
            <span class="platform-context">{{ number_format($users->total()) }} {{ Str::plural('result', $users->total()) }}</span>
        </header>
        <form class="portal-filter" method="GET" role="search" action="{{ route('admin.users.index') }}">
            <label>
                <flux:icon.magnifying-glass class="size-5"/>
                <input type="search" aria-label="Name, email or user ID" name="q" placeholder="Name, email or user ID" maxlength="255" value="{{ $filters['q'] ?? '' }}">
            </label>
            <select name="role" aria-label="Filter by role">
                <option value="">All roles</option>
                @foreach ($roles as $role)
                    <option value="{{ $role }}" @selected(($filters['role'] ?? '') === $role)>{{ Str::headline($role) }}</option>
                @endforeach
            </select>
            <select name="status" aria-label="Filter by account status">
                <option value="">All statuses</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ $status->name }}</option>
                @endforeach
            </select>
            <select name="verification" aria-label="Filter by email verification">
                <option value="">Any verification</option>
                <option value="verified" @selected(($filters['verification'] ?? '') === 'verified')>Verified</option>
                <option value="unverified" @selected(($filters['verification'] ?? '') === 'unverified')>Unverified</option>
            </select>
            <select name="sort" aria-label="Sort users">
                @foreach (['newest' => 'Newest first', 'name' => 'Name A–Z', 'login' => 'Last login'] as $key => $label)
                    <option value="{{ $key }}" @selected(($filters['sort'] ?? 'newest') === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <button type="submit" class="em-btn primary">Filter</button>
            @if (array_filter($filters, fn ($value) => filled($value)))
                <a class="em-link" href="{{ route('admin.users.index') }}">Reset</a>
            @endif
        </form>

        @if ($users->count())
            <div class="user-row user-labels" aria-hidden="true">
                <span>Account</span><span>Role</span><span>Status</span><span>Verification</span><span>Registered</span><span>Last login</span>
            </div>
        @endif
        @forelse ($users as $account)
            <a href="{{ route('admin.users.show', ['user' => $account] + $filters) }}" class="user-row user-record">
                <div class="user-identity">
                    <span class="user-avatar" aria-hidden="true">{{ $account->initials() }}</span>
                    <div>
                        <strong>{{ $account->name }}</strong>
                        <p>{{ $account->email }}</p>
                    </div>
                </div>
                <span class="user-roles">{{ $account->roles->pluck('name')->map(fn ($role) => Str::headline($role))->join(', ') ?: 'No role' }}</span>
                <span class="em-badge {{ $account->status->value }}">{{ $account->status->name }}</span>
                <span @class(['user-verification', 'pending' => ! $account->hasVerifiedEmail()])>
                    @if ($account->hasVerifiedEmail())
                        <flux:icon.check-badge class="size-4"/> Verified
                    @else
                        <flux:icon.clock class="size-4"/> Unverified
                    @endif
                </span>
                <span class="user-date"><small>Registered</small> {{ $account->created_at?->format('M j, Y') ?? 'Unknown' }}</span>
                <span class="user-date" title="{{ $account->last_login_at?->format('M j, Y · H:i T') }}"><small>Last login</small> {{ $account->last_login_at?->diffForHumans() ?? 'Not recorded' }}</span>
                <flux:icon.chevron-right class="size-4"/>
            </a>
        @empty
            <div class="em-empty">
                <flux:icon.magnifying-glass/>
                <h2>No users found</h2>
                <p>Try another email address or clear the filters.</p>
                <a class="em-link" href="{{ route('admin.users.index') }}">Show all users →</a>
            </div>
        @endforelse
    </section>
    <div class="mt-5">{{ $users->links() }}</div>
</x-employer.layout>
