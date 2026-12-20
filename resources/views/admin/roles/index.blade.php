<x-employer.layout title="Roles & permissions">
    <div class="em-heading">
        <div>
            <h1>Roles &amp; permissions</h1>
            <p>Choose what staff can do. Assign roles from a user’s profile.</p>
        </div>
        @can('permissions.manage')
            <a class="em-btn primary" href="{{ route('admin.roles.create') }}"><flux:icon.plus class="size-5"/> Create role</a>
        @endcan
    </div>
    <div class="portal-review-body access-layout">
        <div>
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.shield-check class="size-5"/> Role directory</h2>
                    <span class="platform-context">{{ $roles->count() }} {{ Str::plural('role', $roles->count()) }}</span>
                </header>
                @foreach ($roles as $role)
                    @php($system = in_array($role->name, \App\Support\StaffAccess::SYSTEM, true))
                    <div class="role-record">
                        <a href="{{ route('admin.roles.show', $role) }}" class="user-identity">
                            <span class="user-avatar">
                                <flux:icon :icon="match ($role->name) {
                                    'admin' => 'shield-check', 'employer' => 'building-office',
                                    'candidate' => 'user-circle', default => 'identification',
                                }" class="size-5"/>
                            </span>
                            <div>
                                <strong>{{ Str::headline($role->name) }}</strong>
                                <p>{{ $role->permissions_count }} {{ Str::plural('permission', $role->permissions_count) }}</p>
                            </div>
                        </a>
                        <span @class(['em-badge', 'draft' => ! $system])>{{ $system ? 'Built-in' : 'Staff' }}</span>
                        @can('users.view')
                            <a class="em-link" href="{{ route('admin.users.index', ['role' => $role->name]) }}">
                                {{ number_format($role->users_count) }} {{ Str::plural('user', $role->users_count) }}
                            </a>
                        @else
                            <span>{{ number_format($role->users_count) }} {{ Str::plural('user', $role->users_count) }}</span>
                        @endcan
                        <a href="{{ route('admin.roles.show', $role) }}" aria-label="Open {{ $role->name }}"><flux:icon.chevron-right class="size-4"/></a>
                    </div>
                @endforeach
                <p class="access-footnote"><flux:icon.lock-closed class="size-4"/> Built-in roles control registration and dashboard access. Their permissions are read-only.</p>
            </section>
            <x-admin.access-history :history="$history" title="Recent role changes"/>
        </div>
        <aside>
            @can('permissions.manage')
                @if ($presets)
                    <section class="portal-section">
                        <header class="portal-section-title"><h2><flux:icon.squares-2x2 class="size-5"/> Start from a template</h2></header>
                        @foreach ($presets as $name => $keys)
                            <a class="access-template" href="{{ route('admin.roles.create', ['preset' => $name]) }}">
                                <div>
                                    <strong>{{ $name }}</strong>
                                    <p>{{ match ($name) {
                                        'Account support' => 'Look up users and send sign-in links.',
                                        'Job reviewer' => 'Review, publish and close listings.',
                                        'Analyst' => 'View analytics and weekly reports.',
                                    } }}</p>
                                </div>
                                <flux:icon.plus class="size-5"/>
                            </a>
                        @endforeach
                    </section>
                @endif
            @endcan
            @can('users.view')
                <section class="portal-section access-card">
                    <h2>Assign staff access</h2>
                    <p>Open an active, verified account and select Manage roles under Account details.</p>
                    <a class="em-link" href="{{ route('admin.users.index') }}">Find a user →</a>
                </section>
            @endcan
        </aside>
    </div>
</x-employer.layout>
