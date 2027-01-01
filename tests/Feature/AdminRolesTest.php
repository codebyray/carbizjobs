<?php

use App\Enums\UserStatus;
use App\Models\AdminAuditEvent;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Password;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->directory = route('admin.roles.index');
    $this->access = route('admin.users.roles', $this->candidate);
    $this->role = ['name' => 'Account support', 'permissions' => ['users.view', 'users.update'], 'reason' => 'Sign-in assistance'];
    $this->version = fn ($url) => $this->get($url)->assertOk()->viewData('version');
    $this->change = fn ($url, $roles) => ['roles' => $roles, 'reason' => 'Changed responsibilities', 'version' => ($this->version)($url)];
});

test('only verified staff with the matching access capabilities see the directory, editor and user access', function () {
    $this->get($this->directory)->assertRedirect(route('login'));
    foreach ([$this->candidate, User::factory()->create()->assignRole('employer'), User::factory()->create()->givePermissionTo(['admin.access', 'users.view'])] as $user) {
        $this->actingAs($user)->get($this->directory)->assertForbidden();
        $this->get($this->access)->assertForbidden();
        $this->post($this->directory, $this->role)->assertForbidden();
    }
    $this->actingAs(User::factory()->unverified()->create()->assignRole('admin'))->get($this->directory)->assertRedirect();
    $manager = User::factory()->create()->givePermissionTo(['admin.access', 'roles.manage']);
    $this->actingAs($manager)->get($this->directory)->assertOk()->assertDontSee('Create role')->assertDontSee('Find a user');
    $this->get($this->access)->assertForbidden();
    $this->post($this->directory, $this->role)->assertForbidden();
    $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertSee($this->directory);
    $this->get($this->directory)->assertOk()->assertSee('Role directory')->assertSee('Job reviewer');
    $this->get(route('admin.users.show', $this->candidate))->assertSee($this->access)->assertSee('Manage roles');
    $this->get(route('admin.roles.create', ['preset' => 'Account support']))->assertOk()->assertSee('Account support')
        ->assertSee('data-grant=', false)->assertSee('admin-confirm-title');
});

test('staff roles can be created, renamed, revised and deleted with encrypted audit history', function () {
    $this->actingAs($this->admin)->post($this->directory, $this->role)->assertSessionHas('notice');
    $role = Role::findByName('account support');
    $url = route('admin.roles.show', $role);
    expect($role->getPermissionNames()->sort()->values()->all())->toBe(['admin.access', 'users.update', 'users.view']);
    $this->get($url)->assertOk()->assertSee('portal-toast')->assertSee('Save changes');
    $update = ['version' => ($this->version)($url), 'name' => 'Analytics', 'permissions' => ['reports.view']] + $this->role;
    $this->put($url, $update)->assertSessionHas('notice');
    expect($role->refresh()->name)->toBe('analytics')
        ->and($role->getPermissionNames()->sort()->values()->all())->toBe(['admin.access', 'reports.view']);
    $this->put($url, $update)->assertSessionHasErrors('version');
    $this->delete($url, ['version' => ($this->version)($url), 'reason' => 'Merged responsibilities'])->assertRedirect($this->directory);
    $this->assertDatabaseMissing('roles', ['id' => $role->id]);
    $changes = AdminAuditEvent::orderBy('id')->get();
    expect($changes->pluck('action')->all())->toBe(['role-created', 'role-updated', 'role-deleted'])
        ->and($changes[1]->comment)->toContain('reports.view', 'users.update', 'Sign-in assistance')
        ->and($changes[1]->getRawOriginal('comment'))->not->toContain('Sign-in assistance');
    $this->get($this->directory)->assertSee('Merged responsibilities');
});

test('system roles are read only and cannot be renamed, repurposed or deleted', function (string $name) {
    $role = Role::findByName($name);
    $url = route('admin.roles.show', $role);
    $version = $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('Read-only')->assertDontSee('name="permissions[]"', false)->assertDontSee('name="version"', false)->viewData('version');
    $this->put($url, $this->role + compact('version'))->assertForbidden();
    $this->delete($url, ['version' => $version, 'reason' => 'Attempted deletion'])->assertForbidden();
    $this->post($this->directory, ['name' => strtoupper($name)] + $this->role)->assertSessionHasErrors('name');
    expect($role->refresh()->name)->toBe($name);
    $this->assertDatabaseCount('admin_audit_events', 0);
})->with(['admin', 'candidate', 'employer']);

test('only approved capabilities can be delegated and prerequisites cannot be bypassed', function () {
    $this->actingAs($this->admin);
    foreach (['roles.manage', 'permissions.manage', 'admin.access', 'profile.own.update', 'invented'] as $key) {
        $this->post($this->directory, ['permissions' => [$key]] + $this->role)->assertSessionHasErrors('permissions.0');
    }
    foreach (['users.update', 'jobs.publish', 'settings.manage'] as $key) {
        $this->post($this->directory, ['permissions' => [$key]] + $this->role)->assertSessionHasErrors('permissions');
    }
    $this->post($this->directory, ['name' => 'bad|role', 'reason' => ' ', 'permissions' => []])->assertSessionHasErrors(['reason', 'permissions', 'name']);
    $other = Role::create(['name' => 'other', 'guard_name' => 'api']);
    $this->get(route('admin.roles.show', $other))->assertNotFound();
    $this->get($this->directory)->assertDontSee('>Other<', false);
    $manager = User::factory()->create()->givePermissionTo(['admin.access', 'users.view', 'roles.manage', 'permissions.manage']);
    $this->actingAs($manager)->post($this->directory, $this->role)->assertSessionHasErrors('permissions.1');
    $this->put($this->access, ($this->change)($this->access, ['admin']))->assertForbidden();
    $this->assertDatabaseCount('admin_audit_events', 0);
});

test('a member needs a password before staff access can disable social login', function () {
    $this->candidate->forceFill(['password' => null])->save();
    $this->actingAs($this->admin)->post($this->directory, $this->role)->assertSessionHas('notice');
    $this->put($this->access, ($this->change)($this->access, ['account support']))->assertSessionHasErrors('roles');
    expect($this->candidate->fresh()->can('admin.access'))->toBeFalse();
});

test('staff assignments preserve public roles and direct grants, invalidate credentials and update authorization', function () {
    $this->candidate->givePermissionTo('users.create');
    $token = Password::createToken($this->candidate);
    $this->actingAs($this->admin)->post($this->directory, $this->role);
    $role = Role::findByName('account support');
    $url = route('admin.roles.show', $role);
    $this->get($this->access)->assertSee('Effective permissions')->assertSee('users.create');
    $assign = ($this->change)($this->access, ['account support']);
    $this->put($this->access, $assign)->assertSessionHas('notice');
    $this->put($this->access, $assign)->assertSessionHasErrors('version');
    $this->get($this->access)->assertSee('Changed responsibilities')->assertSee('users.update');
    expect($this->candidate->refresh()->hasRole('candidate'))->toBeTrue()
        ->and($this->candidate->can(['admin.access', 'users.update']))->toBeTrue()
        ->and(Password::tokenExists($this->candidate, $token))->toBeFalse()
        ->and($this->candidate->moderation_version)->toBe(1);
    $this->actingAs($this->candidate)->get(route('admin.dashboard'))->assertOk()->assertSee('Staff dashboard')->assertSee('Find a user')->assertDontSee('Review queue');
    $this->get(route('admin.users.index'))->assertOk();
    $this->get($this->directory)->assertForbidden();
    $this->get(route('admin.analytics'))->assertForbidden();
    $this->actingAs($this->admin)->delete($url, ['version' => ($this->version)($url), 'reason' => 'Unused'])->assertSessionHasErrors('role');
    $this->put($url, ['version' => ($this->version)($url), 'permissions' => ['reports.view']] + $this->role)->assertSessionHas('notice');
    expect($this->candidate->fresh()->can('users.update'))->toBeFalse();
    $this->actingAs($this->candidate->fresh())->get(route('admin.users.index'))->assertForbidden();
    $this->get(route('admin.analytics'))->assertOk();
    $this->actingAs($this->admin)->put($this->access, ($this->change)($this->access, []))->assertSessionHas('notice');
    expect($this->candidate->refresh()->can('admin.access'))->toBeFalse()
        ->and($this->candidate->hasRole('candidate'))->toBeTrue()
        ->and($this->candidate->hasDirectPermission('users.create'))->toBeTrue();
});

test('self changes, removing the final role and grants to restricted accounts are blocked', function () {
    $own = route('admin.users.roles', $this->admin);
    $this->actingAs($this->admin)->get($own)->assertDontSee('Save staff roles');
    $this->put($own, ($this->change)($own, []))->assertForbidden();
    $other = User::factory()->create()->assignRole('admin');
    $otherUrl = route('admin.users.roles', $other);
    $this->put($otherUrl, ($this->change)($otherUrl, []))->assertSessionHasErrors('roles');
    foreach (['candidate', 'employer', 'unknown'] as $name) {
        $this->put($this->access, ($this->change)($this->access, [$name]))->assertForbidden();
    }
    foreach ([['status' => UserStatus::Banned], ['status' => UserStatus::Suspended], ['status' => UserStatus::Active, 'email_verified_at' => null]] as $state) {
        $this->candidate->forceFill($state)->save();
        $this->put($this->access, ($this->change)($this->access, ['admin']))->assertSessionHasErrors('roles');
    }
    $this->assertDatabaseCount('admin_audit_events', 0);
});

test('changes in role permissions invalidate open assignment forms and own staff roles cannot be edited', function () {
    $this->actingAs($this->admin)->post($this->directory, $this->role);
    $role = Role::findByName('account support');
    $assign = ($this->change)($this->access, ['account support']);
    $role->givePermissionTo('users.moderate');
    $this->put($this->access, $assign)->assertSessionHasErrors('version');
    $this->admin->assignRole($role);
    $url = route('admin.roles.show', $role);
    $this->actingAs($this->admin->fresh())->put($url, ['version' => ($this->version)($url)] + $this->role)->assertForbidden();
    expect($this->candidate->fresh()->can('admin.access'))->toBeFalse();
});

test('administrator access can be granted and removed by another administrator while keeping the account type', function () {
    $this->actingAs($this->admin);
    $this->put($this->access, ($this->change)($this->access, ['admin']))->assertSessionHas('notice');
    expect($this->candidate->fresh()->can('roles.manage'))->toBeTrue();
    $this->put($this->access, ($this->change)($this->access, []))->assertSessionHas('notice');
    expect($this->candidate->fresh()->can('admin.access'))->toBeFalse()
        ->and($this->candidate->fresh()->hasRole('candidate'))->toBeTrue();
});

test('a role manager can assign only roles within their own permissions', function () {
    $manager = User::factory()->create()->givePermissionTo(['admin.access', 'users.view', 'roles.manage']);
    Role::create(['name' => 'directory reader'])->givePermissionTo(['admin.access', 'users.view']);
    Role::create(['name' => 'analyst'])->givePermissionTo(['admin.access', 'reports.view']);
    $this->actingAs($manager)->get($this->access)->assertSee('Directory Reader')->assertDontSee('value="analyst"', false);
    $this->put($this->access, ($this->change)($this->access, ['analyst']))->assertForbidden();
    $this->put($this->access, ($this->change)($this->access, ['directory reader']))->assertSessionHas('notice');
    expect($this->candidate->fresh()->can('users.view'))->toBeTrue()
        ->and($this->candidate->fresh()->can('reports.view'))->toBeFalse();
});
