<x-employer.layout :title="$role ? 'Role details' : 'Create role'">
    <a class="em-link" href="{{ route('admin.roles.index') }}">← Roles &amp; permissions</a>
    <div class="em-heading">
        <div>
            <h1>{{ $role ? Str::headline($role->name) : 'Create staff role' }}</h1>
            <p>{{ $editable ? 'Choose only the permissions needed for this role.' : 'Review the permissions granted by this role.' }}</p>
        </div>
        @if ($role && auth()->user()->can('users.view'))
            <a class="em-btn" href="{{ route('admin.users.index', ['role' => $role->name]) }}">
                <flux:icon.users class="size-5"/> {{ $role->users_count }} assigned {{ Str::plural('user', $role->users_count) }}
            </a>
        @endif
    </div>
    @if (! $editable)
        <section class="portal-section access-layout">
            <header class="portal-section-title">
                <h2><flux:icon.lock-closed class="size-5"/> {{ count($grants) }} permissions</h2>
                <span class="em-badge">Read-only</span>
            </header>
            <x-admin.permission-list :permissions="$grants"/>
        </section>
    @else
        @php
            $retry = $errors->any() && old('version') === $version && ! $errors->has('version') && old('_method') !== 'DELETE';
            $selected = $retry ? old('permissions', []) : ($preset ? $presets[$preset] : array_values(array_diff($grants, ['admin.access'])));
            $initialName = $retry ? old('name') : ($role?->name ?? $preset);
        @endphp
        <form class="portal-review-body access-layout" action="{{ $role ? route('admin.roles.update', $role) : route('admin.roles.store') }}"
            method="POST" x-data="{ roleName: @js($initialName ?? ''), selection: @js($selected), needs: @js(\App\Support\StaffAccess::REQUIRES),
                include(key) {
                    for (const dependency of this.needs[key] || []) {
                        if (!this.selection.includes(dependency)) this.selection.push(dependency)
                        this.include(dependency)
                    }
                },
                removeDependents(key) {
                    for (const [permission, required] of Object.entries(this.needs)) {
                        if (required.includes(key)) {
                            this.selection = this.selection.filter(value => value !== permission)
                            this.removeDependents(permission)
                        }
                    }
                }
            }"
            data-confirm="Staff permissions"
            x-bind:data-confirm="roleName + ' · {{ $role ? 'Changes apply immediately to '.$role->users_count.' assigned '.Str::plural('user', $role->users_count).'.' : 'The new role will include admin dashboard access.' }}'">
            @csrf
            @if ($role)
                @method('PUT')
                <input type="hidden" name="version" value="{{ $version }}">
            @endif
            <div>
                <section class="portal-section">
                    <header class="portal-section-title">
                        <h2><flux:icon.shield-check class="size-5"/> Permissions</h2>
                        <span class="em-badge draft" x-text="(selection.length + 1) + ' selected'"></span>
                    </header>
                    <p class="access-footnote"><flux:icon.lock-closed class="size-4"/> Includes admin dashboard access. Required permissions are selected together. Removing one clears permissions that depend on it.</p>
                    @foreach ($groups as $group => $permissions)
                        @continue(! array_intersect_key($permissions, $options))
                        <fieldset class="access-group">
                            <legend>{{ $group }}</legend>
                            @foreach (array_intersect_key($permissions, $options) as $key => $label)
                                <label class="access-choice">
                                    <input type="checkbox" name="permissions[]" value="{{ $key }}" x-model="selection"
                                        @change="$el.checked ? include($el.value) : removeDependents($el.value)"
                                        data-grant="{{ $label }}" data-original="{{ in_array($key, $grants) ? 'yes' : 'no' }}">
                                    <span>{{ $label }}<code>{{ $key }}</code></span>
                                </label>
                            @endforeach
                        </fieldset>
                    @endforeach
                    <p class="access-footnote">Partner feeds require settings and job moderation. Platform health requires settings and analytics.</p>
                </section>
            </div>
            <aside>
                <section class="portal-section access-card">
                    <h2>Role details</h2>
                    <label>Role name
                        <input type="text" name="name" value="{{ $initialName }}" required maxlength="50" placeholder="e.g. Customer support" x-model="roleName">
                    </label>
                    <label>Reason for change
                        <textarea required rows="3" name="reason" maxlength="500" placeholder="Why is this access needed?">{{ $retry ? old('reason') : '' }}</textarea>
                    </label>
                    @if ($role)
                        <p>Changes affect all {{ $role->users_count }} assigned {{ Str::plural('user', $role->users_count) }} immediately.</p>
                    @endif
                    <div class="em-row">
                        <button type="submit" class="em-btn primary">{{ $role ? 'Save changes' : 'Create role' }}</button>
                        <a class="em-link" href="{{ route('admin.roles.index') }}">Cancel</a>
                    </div>
                </section>
            </aside>
        </form>
        @if ($role)
            <section class="portal-section access-card mt-5">
                <h2>Delete role</h2>
                @if ($role->users_count)
                    <p>Remove all assignments before deleting this role.</p>
                @else
                    <form method="POST" action="{{ route('admin.roles.destroy', $role) }}" class="access-delete" data-confirm="Permanently delete {{ Str::headline($role->name) }}?">
                        @csrf @method('DELETE')
                        <input type="hidden" name="version" value="{{ $version }}">
                        <label>Reason for deletion
                            <input type="text" name="reason" required maxlength="500">
                        </label>
                        <button type="submit" class="em-btn danger">Delete role</button>
                    </form>
                @endif
            </section>
        @endif
    @endif
</x-employer.layout>
