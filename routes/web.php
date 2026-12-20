<?php

use App\Http\Controllers\Admin\FeedController;
use App\Http\Controllers\Admin\ModerationController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\ProviderController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Employer\CompanyController;
use App\Http\Controllers\Employer\ListingController;
use App\Http\Controllers\Employer\OrderController;
use App\Http\Controllers\JobOutboundController;
use App\Http\Controllers\LiveJobOutboundController;
use App\Http\Controllers\StripeWebhookController;
use App\Models\Department;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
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
    Route::post('/jobs/live/{slug}/out', LiveJobOutboundController::class)->middleware('throttle:30,1')->name('jobs.live.out');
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

    Route::post('stripe/webhook', StripeWebhookController::class)
        ->withoutMiddleware(PreventRequestForgery::class)->name('stripe.webhook');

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

        Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('orders/{order:reference}', [OrderController::class, 'show'])->middleware('throttle:30,1')->name('orders.show');
        Route::post('orders/{order:reference}/cancel', [OrderController::class, 'cancel'])->middleware('throttle:10,1')->name('orders.cancel');
        Route::post('jobs/{listing}/upgrades/{type}', [OrderController::class, 'checkout'])->middleware('throttle:10,1')->name('orders.checkout');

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

Route::domain($domain ? 'admin.'.$domain : null)->prefix($domain ? '' : 'admin')->name('admin.')
    ->middleware(['auth', 'verified', 'can:admin.access'])->controller(ModerationController::class)->group(function () {
        Route::middleware(['can:settings.manage', 'can:jobs.moderate'])->group(function () {
            Route::get('feeds', [FeedController::class, 'index'])->name('feeds.index');
            Route::get('feeds/{slug}', [ProviderController::class, 'show'])->name('feeds.show');
            Route::put('feeds/{slug}', [ProviderController::class, 'settings'])->name('feeds.settings');
            Route::put('feeds/{slug}/jobs/{job}', [ProviderController::class, 'visibility'])->whereNumber('job')->name('feeds.visibility');
            Route::put('feeds/{slug}/revenue', [ProviderController::class, 'revenue'])->middleware('can:subscriptions.manage')->name('feeds.revenue');
            Route::post('feeds/{slug}', [FeedController::class, 'update'])->middleware('throttle:10,1')->name('feeds.update');
        });

        Route::get('orders', AdminOrderController::class)->middleware('can:subscriptions.manage')->name('orders.index');
        Route::get('/', 'dashboard')->name('dashboard');
        Route::get('login', fn () => to_route('admin.dashboard'));

        Route::middleware('can:employers.view')->group(function () {
            Route::get('companies', 'companies')->name('companies.index');
            Route::get('companies/{company}', 'company')->name('companies.show');
            Route::post('companies/{company}/review', 'reviewCompany')->middleware('can:employers.update')->name('companies.review');

            Route::middleware(['can:jobs.view', 'can:jobs.moderate'])->group(function () {
                Route::get('jobs', 'listings')->name('listings.index');
                Route::get('jobs/{listing}', 'listing')->name('listings.show');
                Route::post('jobs/{listing}/review', 'reviewListing')->name('listings.review');
            });
        });
    });
