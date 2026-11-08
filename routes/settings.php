<?php

use App\Http\Controllers\Settings\PhoneController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('settings/phone', [PhoneController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('phone.edit');
    Route::patch('settings/phone', [PhoneController::class, 'update'])
        ->middleware(RequirePassword::class)
        ->name('phone.update');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:settings-password')
        ->name('user-password.update');

});
