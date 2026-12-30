<?php

use App\Http\Controllers\AccountSecurityController;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Route::livewire('settings/profile', 'pages::settings.profile')->name('profile.edit');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('settings/appearance', 'pages::settings.appearance')->name('appearance.edit');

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
