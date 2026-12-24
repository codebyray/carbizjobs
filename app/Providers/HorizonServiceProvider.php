<?php

namespace App\Providers;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Horizon\Horizon;

final class HorizonServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Horizon exposes job payloads and retry actions. Enforce the same gate locally.
        Gate::define('viewHorizon', fn (User $user) => $user->status === UserStatus::Active
            && $user->hasVerifiedEmail()
            && $user->can(['admin.access', 'reports.view', 'settings.manage']));

        Horizon::auth(fn () => Gate::allows('viewHorizon'));
    }
}
