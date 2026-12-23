<?php

use App\Http\Controllers\Polling\MyAppointmentStatusController;
use App\Http\Controllers\Polling\NotificationCountController;
use App\Http\Controllers\Polling\PasswordResetOtpDeliveryController;
use App\Http\Controllers\Polling\SessionSummaryController;
use App\Http\Controllers\Polling\StaffQueueController;
use App\Http\Middleware\KeepFlashDataOnPolling;
use App\Models\Appointment;
use Illuminate\Support\Facades\Route;

Route::middleware([KeepFlashDataOnPolling::class, 'throttle:polling'])->prefix('polling')->name('polling.')->group(function () {
    Route::get('sessions/{session}/summary', [SessionSummaryController::class, 'show'])->name('sessions.summary');
    Route::get('my-appointments/{appointment}', [MyAppointmentStatusController::class, 'show'])
        ->middleware('auth')->can('view', 'appointment')->name('my-appointments.show');
    Route::get('staff/sessions/{session}/queue', [StaffQueueController::class, 'show'])
        ->middleware('auth')->can('viewQueue', Appointment::class)->name('staff.sessions.queue');
    Route::get('notifications/unread-count', [NotificationCountController::class, 'show'])
        ->middleware('auth')->name('notifications.unread-count');
    // Pengecualian kedua polling tanpa login: hanya sesi pemulihan pemanggil sendiri (D-811).
    Route::get('password-reset/otp-delivery', [PasswordResetOtpDeliveryController::class, 'show'])
        ->middleware('guest')->name('password-reset.otp-delivery');
});
