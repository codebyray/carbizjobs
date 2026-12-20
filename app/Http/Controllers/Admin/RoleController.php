<?php

namespace App\Http\Controllers\Admin;

use App\Actions\ManageStaffAccess;
use App\Models\AdminAuditEvent;
use App\Models\User;
use App\Support\StaffAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

final class RoleController
{
    public function index(Request $request): View
    {
        $roles = Role::where('guard_name', 'web')->withCount(['users', 'permissions'])->orderBy('name')->get();
        $history = AdminAuditEvent::whereIn('action', ['role-created', 'role-updated', 'role-deleted'])
            ->with('actor:id,name')->latest('id')->limit(6)->get();

        $presets = $this->presets(StaffAccess::options($request->user()));

        return view('admin.roles.index', compact('roles', 'history', 'presets'));
    }

    private function presets(array $options): array
    {
        return array_filter(StaffAccess::PRESETS, fn ($keys) => ! array_diff($keys, array_keys($options)));
    }

    public function create(Request $request): View
    {
        return $this->editor($request, null);
    }

    public function show(Request $request, Role $role): View
    {
        abort_unless($role->guard_name === 'web', 404);

        return $this->editor($request, $role->load('permissions')->loadCount('users'));
    }

    private function editor(Request $request, ?Role $role): View
    {
        $actor = $request->user();
        $editable = ! $role || StaffAccess::canEdit($actor, $role);
        $options = StaffAccess::options($actor);
        $presets = $this->presets($options);
        $template = $request->query('preset');
        $preset = ! $role && is_string($template) && isset($presets[$template]) ? $template : null;
        $version = $role ? StaffAccess::version($role) : null;
        $grants = $role?->permissions->pluck('name')->sort()->values()->all() ?? [];
        $groups = StaffAccess::GROUPS;

        return view('admin.roles.editor', compact('role', 'editable', 'options', 'presets', 'preset', 'version', 'grants', 'groups'));
    }

    public function store(Request $request, ManageStaffAccess $access): RedirectResponse
    {
        $role = $access->save($request->user(), null, $this->validateRole($request));

        return to_route('admin.roles.show', $role)->with('notice', 'Staff role created. Assign it from a user’s profile.');
    }

    public function update(Request $request, Role $role, ManageStaffAccess $access): RedirectResponse
    {
        $access->save($request->user(), $role, $this->validateRole($request, $role));

        return to_route('admin.roles.show', $role)->with('notice', 'Role updated for all assigned users.');
    }

    private function validateRole(Request $request, ?Role $role = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:50', 'regex:/^[a-zA-Z][a-zA-Z0-9]*(?:[ -][a-zA-Z0-9]+)*$/D'],
            'version' => [Rule::requiredIf((bool) $role), 'string', 'size:64'],
            'permissions' => ['required', 'array', 'list', 'min:1'],
            'permissions.*' => ['required', 'string', 'distinct', Rule::in(array_keys(StaffAccess::options($request->user())))],
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'name.regex' => 'Start with a letter and use letters, numbers, single spaces or hyphens.',
            'permissions.required' => 'Select at least one permission for the staff role.',
        ]);
    }

    public function destroy(Request $request, Role $role, ManageStaffAccess $access): RedirectResponse
    {
        $access->delete($request->user(), $role, $request->validate([
            'version' => ['required', 'string', 'size:64'],
            'reason' => ['required', 'string', 'max:500'],
        ]));

        return to_route('admin.roles.index')->with('notice', 'Staff role deleted.');
    }

    public function assignments(Request $request, User $user): View
    {
        $actor = $request->user();
        $user->load(['roles', 'permissions']);
        $roles = Role::where('guard_name', 'web')->orderBy('id')->with('permissions')->get();
        $canAssign = StaffAccess::canAssign($actor, $user);
        $choices = $roles->filter(fn (Role $role) => StaffAccess::canDelegate($actor, $role))->sortBy('name');
        $history = AdminAuditEvent::whereMorphedTo('subject', $user)->where('action', 'roles-assigned')
            ->with('actor:id,name')->latest('id')->limit(6)->get();

        return view('admin.roles.assignments', [
            'account' => $user, 'choices' => $choices, 'canAssign' => $canAssign, 'history' => $history,
            'version' => StaffAccess::assignmentVersion($user, $roles),
            'effective' => $user->getAllPermissions()->where('guard_name', 'web')->pluck('name')->unique()->sort()->values(),
        ]);
    }

    public function assign(Request $request, User $user, ManageStaffAccess $access): RedirectResponse
    {
        $access->assign($request->user(), $user, $request->validate([
            'version' => ['required', 'string', 'size:64'],
            'roles' => ['sometimes', 'array', 'list'],
            'roles.*' => ['required', 'string', 'distinct'],
            'reason' => ['required', 'string', 'max:500'],
        ]));

        return to_route('admin.users.roles', $user)->with('notice', 'Staff roles updated. The user will need to sign in again.');
    }
}
