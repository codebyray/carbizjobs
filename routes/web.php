<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\JobOutboundController;
use App\Models\Department;
use Illuminate\Support\Facades\Route;

$domain = config('app.portal_domain');

Route::domain($domain)->group(function () use ($domain) {
    Route::view('/', 'welcome')->name('home');
    Route::view('/jobs', 'welcome')->name('jobs.index');
    Route::get('/jobs/department/{department}', function (string $department) {
        $slug = match ($department) {
            'sales-department' => 'sales',
            'parts-department' => 'parts',
            'service-department' => 'service',
            'admin-office-department' => 'accounting-office',
            'it-tech-department' => 'marketing-technology',
            default => $department,
        };
        $active = Department::where('is_active', true)->whereSlug($slug)->firstOrFail();

        return to_route('jobs.index', ['department' => $active->slug] + request()->query());
    })->name('jobs.department');
    Route::get('/jobs/{kind}/{id}/out', JobOutboundController::class)
        ->whereIn('kind', ['direct', 'partner'])->whereNumber('id')->name('jobs.out');

    if ($domain) {
        // Preserve public links from before the account pages moved.
        foreach (['login' => 'login', 'register' => 'register', 'forgot-password' => 'password.request', 'dashboard' => 'dashboard'] as $path => $route) {
            Route::get($path, fn () => to_route($route, request()->query()));
        }
    }
});

Route::domain(config('fortify.domain'))->group(function () use ($domain) {
    if ($domain) {
        Route::get('/', fn () => to_route('dashboard'));
    }

    Route::get('dashboard', DashboardController::class)->middleware(['auth', 'verified'])->name('dashboard');
    require __DIR__.'/settings.php';
});

if ($domain) {
    Route::domain('admin.'.$domain)->group(function () {
        Route::get('/', DashboardController::class)
            ->middleware(['auth', 'verified', 'can:admin.access'])->name('admin.dashboard');
        Route::get('login', fn () => to_route('admin.dashboard'));
    });
}
