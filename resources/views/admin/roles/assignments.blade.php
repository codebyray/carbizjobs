<x-employer.layout title="User access">
    <a class="em-link" href="{{ route('admin.users.show', $account) }}">← User details</a>
    <div class="em-heading">
        <div class="user-identity">
            <span class="user-avatar large">{{ $account->initials() }}</span>
            <div><h1>{{ $account->name }}</h1><p>{{ $account->email }}</p></div>
        </div>
        <a href="{{ route('admin.roles.index') }}" class="em-btn"><flux:icon.shield-check class="size-5"/> Roles &amp; permissions</a>
    </div>
    @php
        $eligible = $account->hasVerifiedEmail() && $account->status === \App\Enums\UserStatus::Active;
        $retry = $errors->any() && ! $errors->has('version') && old('version') === $version;
    @endphp
    <div class="portal-review-body access-layout">
        <div>
            <section class="portal-section">
                <header class="portal-section-title"><h2><flux:icon.identification class="size-5"/> Staff roles</h2></header>
                <div class="access-card">
                    <p>Current roles <strong>{{ $account->roles->pluck('name')->map(fn ($name) => Str::headline($name))->join(', ') ?: 'None' }}</strong></p>
                    @if (! $canAssign)
                        <p>{{ auth()->user()->is($account) ? 'You cannot change your own access.' : 'You cannot change this account’s access.' }}</p>
                    @elseif ($choices->isEmpty())
                        <p>No staff roles are available to assign.</p>
                    @else
                        <form method="POST" action="{{ route('admin.users.roles.update', $account) }}" class="access-assign"
                            data-confirm="{{ $account->name }} · {{ $account->email }}. The user will need to sign in again.">
                            @csrf @method('PUT')
                            <input type="hidden" name="version" value="{{ $version }}">
                            @unless ($eligible)
                                <p>New staff access requires an active account with a verified email. You can still remove roles.</p>
                            @endunless
                            @foreach ($choices as $choice)
                                @php($assigned = $account->hasRole($choice))
                                <div class="role-option">
                                    <label class="access-choice">
                                        <input type="checkbox" name="roles[]" value="{{ $choice->name }}" data-grant="{{ $choice->name === 'admin' ? 'full administrator access' : Str::headline($choice->name) }}"
                                            data-original="{{ $assigned ? 'yes' : 'no' }}"
                                            @checked($retry ? in_array($choice->name, (array) old('roles', [])) : $assigned)
                                            @disabled(! $eligible && ! $assigned)>
                                        <span>{{ Str::headline($choice->name) }}
                                            <small>{{ $choice->name === 'admin' ? 'Full platform access, including role and permission management.' : $choice->permissions->count().' permissions' }}</small>
                                        </span>
                                    </label>
                                    <a href="{{ route('admin.roles.show', $choice) }}" class="em-link">Details</a>
                                </div>
                            @endforeach
                            <p>Candidate and employer roles and direct permissions stay in place. Changes end existing sessions and invalidate reset links.</p>
                            <label>Reason for change
                                <textarea name="reason" maxlength="500" rows="2" required>{{ $retry ? old('reason') : '' }}</textarea>
                            </label>
                            <button class="em-btn primary" type="submit">Save staff roles</button>
                        </form>
                    @endif
                </div>
            </section>
            <x-admin.access-history :history="$history" title="Recent access changes"/>
        </div>
        <aside>
            <section class="portal-section">
                <header class="portal-section-title">
                    <h2><flux:icon.key class="size-5"/> Effective permissions</h2>
                    <span class="em-badge draft">{{ $effective->count() }}</span>
                </header>
                <p class="access-footnote">Current grants from all roles and direct assignments. Account status and ownership rules still apply.</p>
                @if ($account->permissions->isNotEmpty())
                    <p class="access-footnote">Direct grants · {{ $account->permissions->pluck('name')->join(', ') }}</p>
                @endif
                <x-admin.permission-list :permissions="$effective"/>
            </section>
        </aside>
    </div>
</x-employer.layout>
