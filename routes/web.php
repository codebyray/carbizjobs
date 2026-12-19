<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Employer\CompanyController;
use App\Http\Controllers\Employer\ListingController;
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
    Route::middleware(['auth', 'verified', 'can:employer-portal'])->name('employer.')->group(function () {
        Route::get('locations/{zip}', [CompanyController::class, 'location'])->where('zip', '[0-9]{5}')->name('location');
        Route::get('companies', [CompanyController::class, 'index'])->middleware('can:company.own.view')->name('companies.index');
        Route::middleware('can:company.own.update')->name('companies.')->group(function () {
            Route::get('companies/create', [CompanyController::class, 'form'])->name('create');
            Route::post('companies', [CompanyController::class, 'save'])->name('store');
            Route::get('companies/{company}/edit', [CompanyController::class, 'form'])->name('edit');
            Route::put('companies/{company}', [CompanyController::class, 'save'])->name('update');
        });

        Route::prefix('jobs')->name('listings.')->group(function () {
            Route::get('create', [ListingController::class, 'create'])->middleware('can:jobs.own.create')->name('create');
            Route::post('create', [ListingController::class, 'save'])->name('store');
            Route::get('{listing}', [ListingController::class, 'show'])->name('show');
            Route::get('{listing}/edit', [ListingController::class, 'edit'])->name('edit');
            Route::put('{listing}', [ListingController::class, 'save'])->name('update');
            Route::post('{listing}/submit', [ListingController::class, 'submit'])->name('submit');
            Route::post('{listing}/unpublish', [ListingController::class, 'unpublish'])->name('unpublish');
            Route::delete('{listing}', [ListingController::class, 'destroy'])->name('destroy');
        });
    });
    require __DIR__.'/settings.php';
});

if ($domain) {
    Route::domain('admin.'.$domain)->group(function () {
        Route::get('/', DashboardController::class)
            ->middleware(['auth', 'verified', 'can:admin.access'])->name('admin.dashboard');
        Route::get('login', fn () => to_route('admin.dashboard'));
    });
}
