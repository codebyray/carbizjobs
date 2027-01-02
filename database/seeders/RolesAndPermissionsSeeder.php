<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $admin = [
            'admin.access',
            'users.view',
            'users.create',
            'users.update',
            'users.moderate',
            'users.security',
            'users.delete',

            'prospects.manage',
            'employers.view',
            'employers.verify',
            'employers.create',
            'employers.update',
            'employers.delete',

            'certifications.review',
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

            'support.manage',
            'messages.moderate',
            'help.manage',
            'audit.view',
            'roles.manage',
            'permissions.manage',
            'settings.manage',
            'reports.view',
            'subscriptions.manage',
        ];

        $employer = [
            'jobs.view',
            'employer.dashboard.view',
            'company.own.view',
            'company.own.update',

            'jobs.own.view',
            'jobs.own.create',
            'jobs.own.update',
            'jobs.own.delete',
            'jobs.own.submit',
            'jobs.own.unpublish',

            'applications.own.view',
            'applications.own.update',

            'subscription.own.view',
            'subscription.own.update',
        ];

        $candidate = [
            'jobs.view',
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
            'applications.own.update',
            'applications.own.withdraw',

            'job-alerts.own.view',
            'job-alerts.own.create',
            'job-alerts.own.update',
            'job-alerts.own.delete',
        ];

        $permissions = array_unique([...$admin, ...$employer, ...$candidate]);

        DB::transaction(function () use ($permissions, $employer, $candidate): void {
            foreach ($permissions as $permission) {
                Permission::findOrCreate($permission, 'web');
            }

            Role::findOrCreate('admin', 'web')->syncPermissions($permissions);
            Role::findOrCreate('employer', 'web')->syncPermissions($employer);
            Role::findOrCreate('candidate', 'web')->syncPermissions($candidate);
        });

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
