<?php

use App\Http\Controllers\AccountSecurityController;
use App\Http\Controllers\ConfirmAccountAccessController;
use App\Http\Controllers\ConnectedAccountController;
use App\Http\Controllers\SocialAuthController;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

Route::post('auth/{provider}/{intent}', [SocialAuthController::class, 'start'])
    ->whereIn('intent', ['login', 'register'])->middleware(['guest', 'throttle:10,1,social-auth-'])->name('social.start');

// Resolve the signed-in session inside the callback to avoid storing a code as the post-login destination.
Route::get('auth/{provider}/callback', [SocialAuthController::class, 'callback'])
    ->middleware('throttle:15,1,social-callback-')->name('social.callback');

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Route::livewire('settings/profile', 'pages::settings.profile')->name('profile.edit');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('settings/appearance', 'pages::settings.appearance')->name('appearance.edit');

    Route::middleware('can:manage-connected-accounts')->controller(ConfirmAccountAccessController::class)->group(function () {
        Route::post('settings/confirm-email/send', 'send')->block()->middleware('throttle:3,10,confirmation-send-')->name('security.code.send');
        Route::post('settings/confirm-email/verify', 'verify')->block()->middleware('throttle:10,10,confirmation-verify-')->name('security.code.verify');
    });

    Route::prefix('settings/connected-accounts')->name('security.connections.')
        ->middleware(['can:manage-connected-accounts', 'password.confirm'])->controller(ConnectedAccountController::class)
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('confirm', 'confirm')->middleware('throttle:10,1,social-confirm-')->name('confirm');
            Route::post('{provider}/connect', 'start')->middleware('throttle:10,1,social-start-')->name('start');
            Route::delete('{connection}', 'destroy')->whereNumber('connection')->middleware('throttle:10,1,social-remove-')->name('destroy');
        });

    Route::middleware('password.confirm')->controller(AccountSecurityController::class)->group(function () {
        Route::get('settings/sessions', 'mine')->name('security.sessions');
        Route::post('settings/sessions', 'revoke')->middleware('throttle:20,1,revoke-session-')->name('security.revoke');
    });

    Route::livewire('settings/security', 'pages::settings.security')
        ->middleware(
            when(
                Features::canManageTwoFactorAuthentication()
                    && Features::optionEnabled(Features::twoFactorAuthentication(), 'confirmPassword'),
                ['password.confirm'],
                [],
            ),
        )
        ->name('security.edit');
});
