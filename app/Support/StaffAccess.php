<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;

final class StaffAccess
{
    public const SYSTEM = ['admin', 'employer', 'candidate'];

    // Only capabilities enforced by the existing admin screens are delegable.
    public const GROUPS = [
        'User support' => [
            'users.view' => 'View user accounts',
            'users.update' => 'Send password reset and verification emails',
            'users.security' => 'Review sign-ins and revoke user sessions',
            'users.moderate' => 'Moderate accounts and read private notes',
            'candidates.view' => 'View candidate activity counts',
            'applications.view' => 'View tracked application counts',
        ],
        'Companies and jobs' => [
            'prospects.manage' => 'Manage employer prospects, private notes and follow-ups',
            'employers.view' => 'View companies and submissions',
            'employers.verify' => 'Inspect private business evidence and verify or revoke employer identity',
            'employers.update' => 'Approve, suspend and reinstate companies',
            'jobs.view' => 'View listing details',
            'jobs.moderate' => 'Review and close job listings',
            'jobs.publish' => 'Publish approved jobs',
        ],
        'Operations' => [
            'certifications.review' => 'Inspect consented ASE documents and decide review requests',
            'messages.moderate' => 'Review reported messages and close unsafe conversations',
            'support.manage' => 'Manage support tickets, attachments and private notes',
            'help.manage' => 'Manage Help Center categories and publish articles',
            'audit.view' => 'View audit activity and permitted details',
            'reports.view' => 'View analytics and weekly reports',
            'subscriptions.manage' => 'Manage plans, complimentary access, upgrade orders and revenue reporting',
            'settings.manage' => 'Manage partner feeds, support automations and platform health',
        ],
    ];

    public const REQUIRES = [
        'users.update' => ['users.view'],
        'users.security' => ['users.view'],
        'users.moderate' => ['users.view'],
        'candidates.view' => ['users.view'],
        'applications.view' => ['candidates.view'],
        'employers.update' => ['employers.view'],
        'jobs.view' => ['employers.view'],
        'jobs.moderate' => ['jobs.view'],
        'jobs.publish' => ['jobs.moderate'],
    ];

    public const PRESETS = [
        'Account support' => ['users.view', 'users.update'],
        'Job reviewer' => ['employers.view', 'jobs.view', 'jobs.moderate', 'jobs.publish'],
        'Analyst' => ['reports.view'],
    ];

    private static function catalog(): array
    {
        return array_merge(...array_values(self::GROUPS));
    }

    public static function options(User $actor): array
    {
        return array_filter(self::catalog(), fn ($key) => $actor->can($key), ARRAY_FILTER_USE_KEY);
    }

    public static function canEdit(User $actor, Role $role): bool
    {
        return $actor->can('permissions.manage') && ! $actor->hasRole($role)
            && ! in_array($role->name, self::SYSTEM, true) && self::canDelegate($actor, $role);
    }

    public static function canDelegate(User $actor, Role $role): bool
    {
        if ($role->guard_name !== 'web' || in_array($role->name, ['employer', 'candidate'], true)) {
            return false;
        }

        if ($role->name === 'admin') {
            return $actor->hasRole('admin') && $actor->can('permissions.manage');
        }

        $permissions = $role->permissions->pluck('name');

        return $permissions->contains('admin.access')
            && $permissions->diff(['admin.access', ...array_keys(self::options($actor))])->isEmpty();
    }

    public static function canAssign(User $actor, User $account): bool
    {
        if ($actor->is($account)) {
            return false;
        }

        if ($actor->hasRole('admin') && $actor->can('permissions.manage')) {
            return true;
        }
        if ($account->hasRole('admin') || $account->canAny(['roles.manage', 'permissions.manage'])) {
            return false;
        }

        // Public roles also grant jobs.view. Compare only staff roles and direct grants.
        $access = $account->roles->where('guard_name', 'web')->whereNotIn('name', ['candidate', 'employer'])
            ->flatMap(fn (Role $role) => $role->permissions->pluck('name'))
            ->concat($account->permissions->where('guard_name', 'web')->pluck('name'))
            ->intersect(array_keys(self::catalog()));

        return $access->diff(array_keys(self::options($actor)))->isEmpty();
    }

    public static function version(Role $role): string
    {
        return hash('sha256', serialize([$role->id, $role->name, $role->permissions->pluck('name')->sort()->values()->all(), $role->users_count]));
    }

    public static function assignmentVersion(User $account, Collection $roles): string
    {
        return hash('sha256', serialize([
            $account->id, $account->email, $account->status, $account->hasVerifiedEmail(), $account->moderation_version,
            $account->roles->modelKeys(), $account->permissions->modelKeys(),
            $roles->map(fn (Role $role) => self::version($role))->all(),
        ]));
    }
}
