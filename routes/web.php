<?php

use App\Http\Controllers\Auth\ConsentController;
use App\Http\Controllers\Auth\TemporaryPasswordController;
use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('consent', [ConsentController::class, 'edit'])->name('consent.edit');
    Route::post('consent', [ConsentController::class, 'store'])->name('consent.store');

    Route::get('password/change-temporary', [TemporaryPasswordController::class, 'edit'])->name('temporary-password.edit');
    Route::post('password/change-temporary', [TemporaryPasswordController::class, 'update'])
        ->middleware('throttle:temporary-password')
        ->name('temporary-password.update');

    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
