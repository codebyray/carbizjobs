<?php

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('employers can submit their own jobs but cannot approve, feature or manage other listings', function () {
    $user = User::factory()->create()->assignRole('employer');

    expect($user->can(['jobs.own.create', 'jobs.own.update', 'jobs.own.submit', 'jobs.own.unpublish']))->toBeTrue()
        ->and($user->canAny(['jobs.create', 'jobs.update', 'jobs.delete', 'jobs.own.publish', 'jobs.publish',
            'jobs.feature', 'jobs.moderate', 'admin.access', 'roles.manage', 'candidate.dashboard.view']))->toBeFalse();
});

test('candidates can save listings but cannot manage jobs or employers', function () {
    $user = User::factory()->create()->assignRole('candidate');

    expect($user->can(['jobs.view', 'jobs.saved.create', 'job-alerts.own.create']))->toBeTrue()
        ->and($user->canAny(['jobs.create', 'jobs.own.create', 'jobs.own.submit', 'jobs.publish',
            'company.own.update', 'employer.dashboard.view', 'admin.access', 'roles.manage']))->toBeFalse();
});

test('reseeding restores the role defaults and preserves account assignments', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $employer = User::factory()->create()->assignRole('employer');
    Role::findByName('employer')->givePermissionTo('admin.access');

    $this->seed(RolesAndPermissionsSeeder::class);

    expect(Role::count())->toBe(3)
        ->and($admin->fresh()->can(['admin.access', 'jobs.moderate', 'jobs.publish', 'jobs.feature']))->toBeTrue()
        ->and($employer->fresh()->can('admin.access'))->toBeFalse()
        ->and($employer->fresh()->can('jobs.own.submit'))->toBeTrue();
});
