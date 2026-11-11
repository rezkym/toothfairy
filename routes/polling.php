<?php

use App\Http\Controllers\Polling\MyAppointmentStatusController;
use App\Http\Controllers\Polling\SessionSummaryController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:polling')->prefix('polling')->name('polling.')->group(function () {
    Route::get('sessions/{session}/summary', [SessionSummaryController::class, 'show'])->name('sessions.summary');
    Route::get('my-appointments/{appointment}', [MyAppointmentStatusController::class, 'show'])
        ->middleware('auth')->can('view', 'appointment')->name('my-appointments.show');
});
