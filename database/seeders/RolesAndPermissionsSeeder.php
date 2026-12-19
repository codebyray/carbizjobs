<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            // Admin / platform
            'admin.access',
            'users.view',
            'users.create',
            'users.update',
            'users.delete',

            'employers.view',
            'employers.create',
            'employers.update',
            'employers.delete',

            'candidates.view',
            'candidates.update',
            'candidates.delete',

            'jobs.view',
            'jobs.create',
            'jobs.update',
            'jobs.delete',
            'jobs.moderate',
            'jobs.publish',
            'jobs.feature',

            'applications.view',
            'applications.update',
            'applications.delete',

            'roles.manage',
            'permissions.manage',
            'settings.manage',
            'reports.view',
            'subscriptions.manage',

            // Employer
            'employer.dashboard.view',
            'company.own.view',
            'company.own.update',

            'jobs.own.view',
            'jobs.own.create',
            'jobs.own.update',
            'jobs.own.delete',
            'jobs.own.publish',
            'jobs.own.unpublish',

            'applications.own.view',
            'applications.own.update',

            'subscription.own.view',
            'subscription.own.update',

            // Candidate
            'candidate.dashboard.view',
            'profile.own.view',
            'profile.own.update',
            'resume.own.upload',
            'resume.own.delete',

            'jobs.saved.view',
            'jobs.saved.create',
            'jobs.saved.delete',

            'applications.own.create',
            'applications.own.view',
            'applications.own.withdraw',

            'job-alerts.own.view',
            'job-alerts.own.create',
            'job-alerts.own.update',
            'job-alerts.own.delete',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        $admin = Role::firstOrCreate([
            'name' => 'admin',
            'guard_name' => 'web',
        ]);

        $employer = Role::firstOrCreate([
            'name' => 'employer',
            'guard_name' => 'web',
        ]);

        $candidate = Role::firstOrCreate([
            'name' => 'candidate',
            'guard_name' => 'web',
        ]);

        // Admin gets everything
        $admin->syncPermissions(Permission::all());

        // Employer permissions
        $employer->syncPermissions([
            'employer.dashboard.view',
            'company.own.view',
            'company.own.update',

            'jobs.view',
            'jobs.create',
            'jobs.own.view',
            'jobs.own.create',
            'jobs.own.update',
            'jobs.own.delete',
            'jobs.own.publish',
            'jobs.own.unpublish',

            'applications.own.view',
            'applications.own.update',

            'subscription.own.view',
            'subscription.own.update',
        ]);

        // Candidate permissions
        $candidate->syncPermissions([
            'candidate.dashboard.view',
            'profile.own.view',
            'profile.own.update',
            'resume.own.upload',
            'resume.own.delete',

            'jobs.view',
            'jobs.saved.view',
            'jobs.saved.create',
            'jobs.saved.delete',

            'applications.own.create',
            'applications.own.view',
            'applications.own.withdraw',

            'job-alerts.own.view',
            'job-alerts.own.create',
            'job-alerts.own.update',
            'job-alerts.own.delete',
        ]);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
