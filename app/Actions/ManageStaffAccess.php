<?php

namespace App\Actions;

use App\Enums\UserStatus;
use App\Models\AdminAuditEvent;
use App\Models\User;
use App\Support\StaffAccess;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final class ManageStaffAccess
{
    public function save(User $actor, ?Role $role, array $data): Role
    {
        return DB::transaction(function () use ($actor, $role, $data) {
            $roles = $this->lockRoles();
            $actor = $this->manager($actor, 'permissions.manage');
            $creating = ! $role;
            $role = $creating ? new Role : $this->editable($actor, $role, $data['version']);
            $name = Str::lower(Str::squish($data['name']));
            if (in_array($name, StaffAccess::SYSTEM, true) || $roles->contains(fn ($item) => ! $item->is($role) && Str::headline($item->name) === Str::headline($name))) {
                throw ValidationException::withMessages(['name' => 'Choose a different role name. This one is already in use.']);
            }

            $before = $creating ? [] : $role->permissions->pluck('name')->all();
            $previous = $role->name;
            $selected = $data['permissions'];
            $options = StaffAccess::options($actor);
            abort_if(array_diff($selected, array_keys($options)), 403);
            foreach ($selected as $key) {
                foreach (StaffAccess::REQUIRES[$key] ?? [] as $required) {
                    if (! in_array($required, $selected, true)) {
                        throw ValidationException::withMessages(['permissions' => "Include {$required} to grant {$key}."]);
                    }
                }
            }
            if (in_array('settings.manage', $selected, true) && ! array_intersect(['reports.view', 'jobs.moderate'], $selected)) {
                throw ValidationException::withMessages(['permissions' => 'Platform settings require analytics or job moderation access.']);
            }

            $after = ['admin.access', ...$selected];
            $change = $this->difference($before, $after);
            if (! $creating && $previous === $name && $change === '') {
                throw ValidationException::withMessages(['name' => 'No changes to save.']);
            }
            $role->name = $name;
            $role->guard_name = 'web';
            $role->saveOrFail();
            $role->syncPermissions($after);
            $title = $previous && $previous !== $name ? "$previous → $name" : $name;
            $this->record($actor, $role, $creating ? 'role-created' : 'role-updated', "$title. $change", $data['reason'],
                $creating ? [] : ['Role name' => $previous, 'Permissions' => $before],
                ['Role name' => $name, 'Permissions' => $after]);

            return $role;
        }, 3);
    }

    public function delete(User $actor, Role $role, array $data): void
    {
        DB::transaction(function () use ($actor, $role, $data) {
            $this->lockRoles();
            $actor = $this->manager($actor, 'permissions.manage');
            $role = $this->editable($actor, $role, $data['version']);
            if ($role->users_count) {
                throw ValidationException::withMessages(['role' => 'Remove all assignments before deleting this role.']);
            }
            $this->record($actor, $role, 'role-deleted', $role->name.'. '.$this->difference($role->permissions->pluck('name')->all(), []), $data['reason'],
                ['Role name' => $role->name, 'Permissions' => $role->permissions->pluck('name')->all()], []);
            $role->delete();
        }, 3);
    }

    public function assign(User $actor, User $account, array $data): void
    {
        DB::transaction(function () use ($actor, $account, $data) {
            $roles = $this->lockRoles();
            $users = User::whereKey([$account->id, $actor->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = $this->manager($actor, 'users.view');
            $account = $users->get($account->id);
            abort_unless($account, 404);
            $account->load(['roles', 'permissions']);
            $roles->load('permissions');
            abort_unless(StaffAccess::canAssign($actor, $account), 403);
            $this->checkVersion(StaffAccess::assignmentVersion($account, $roles), $data['version']);

            $choices = $roles->filter(fn (Role $role) => StaffAccess::canDelegate($actor, $role));
            $selected = $choices->whereInStrict('name', $data['roles'] ?? []);
            abort_unless($selected->count() === count($data['roles'] ?? []), 403);
            $current = $account->roles->intersect($choices);
            $add = $selected->diff($current);
            $remove = $current->diff($selected);

            if ($add->isEmpty() && $remove->isEmpty()) {
                throw ValidationException::withMessages(['roles' => 'Select a different set of staff roles before saving.']);
            }
            if ($add->isNotEmpty() && (! $account->hasVerifiedEmail() || $account->status !== UserStatus::Active)) {
                throw ValidationException::withMessages(['roles' => 'New staff access requires an active account with a verified email.']);
            }
            if ($add->isNotEmpty() && ! $account->hasPassword()) {
                throw ValidationException::withMessages(['roles' => 'Ask this member to set a password in Account security before granting staff access.']);
            }
            if ($add->isEmpty() && $account->roles->where('guard_name', 'web')->diff($remove)->isEmpty()) {
                throw ValidationException::withMessages(['roles' => 'Keep at least one role on the account or suspend access instead.']);
            }

            // Only touch the approved staff roles. Keep public identities and direct grants intact.
            foreach ($remove as $role) {
                $account->removeRole($role);
            }
            foreach ($add as $role) {
                $account->assignRole($role);
            }
            if (! $account->can('admin.access')) {
                $account->staff_two_factor_required = false;
            }
            $account->moderation_version++;
            $account->setRememberToken(null);
            Password::deleteToken($account);
            $account->saveOrFail();

            $this->record($actor, $account, 'roles-assigned',
                $this->difference($current->pluck('name')->all(), $selected->pluck('name')->all()), $data['reason'],
                ['Staff roles' => $current->pluck('name')->all()], ['Staff roles' => $selected->pluck('name')->all()]);
        }, 3);
    }

    private function lockRoles(): Collection
    {
        // Serialize role edits and assignments, including competing administrator changes.
        return Role::where('guard_name', 'web')->orderBy('id')->lockForUpdate()->get();
    }

    private function manager(User $actor, string $permission): User
    {
        $actor = User::lockForUpdate()->findOrFail($actor->id);
        abort_unless($actor->status === UserStatus::Active && $actor->hasVerifiedEmail()
            && $actor->can(['admin.access', 'roles.manage', $permission]), 403);

        return $actor;
    }

    private function editable(User $actor, Role $role, string $version): Role
    {
        $role = Role::with('permissions')->withCount('users')->findOrFail($role->id);
        abort_unless(StaffAccess::canEdit($actor, $role), 403);
        $this->checkVersion(StaffAccess::version($role), $version);

        return $role;
    }

    private function checkVersion(string $actual, string $expected): void
    {
        if ($actual !== $expected) {
            throw ValidationException::withMessages(['version' => 'Access changed while you were editing. Reload and review the latest permissions.']);
        }
    }

    private function difference(array $before, array $after): string
    {
        $add = array_diff($after, $before);
        $remove = array_diff($before, $after);

        return trim(($add ? 'Added '.implode(', ', $add).'. ' : '').($remove ? 'Removed '.implode(', ', $remove).'.' : ''));
    }

    private function record(User $actor, Model $subject, string $action, string $change, string $reason, array $before, array $after): void
    {
        $event = AdminAuditEvent::begin($actor, $subject, $action);
        $event->compare($before, $after);
        $event->comment = trim($change)."\n".$reason;
        $event->finish('completed');
        DB::afterCommit(fn () => app(PermissionRegistrar::class)->forgetCachedPermissions());
    }
}
