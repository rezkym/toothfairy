<?php

use App\Http\Controllers\Auth\ConsentController;
use App\Http\Controllers\Auth\ManualResetCodeController;
use App\Http\Controllers\Auth\OtpPasswordResetController;
use App\Http\Controllers\Auth\TemporaryPasswordController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MedicalFileDownloadController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Patient\AppointmentController;
use App\Http\Controllers\Patient\BookingController;
use App\Http\Controllers\Patient\FamilyMemberController;
use App\Http\Controllers\Patient\FollowUpController;
use App\Http\Controllers\Patient\VisitHistoryController;
use App\Http\Controllers\PublicScheduleController;
use App\Http\Controllers\Staff\DashboardController as StaffDashboardController;
use App\Models\Appointment;
use App\Models\FollowUp;
use App\Models\Visit;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('jadwal', [PublicScheduleController::class, 'index'])->name('public.schedule');

Route::middleware(['guest'])->group(function () {
    Route::get('forgot-password', [OtpPasswordResetController::class, 'create'])->name('password.request');
    Route::post('forgot-password', [OtpPasswordResetController::class, 'store'])
        ->middleware('throttle:otp-request')
        ->name('password.otp.request');
    Route::get('verify-otp', [OtpPasswordResetController::class, 'showVerify'])->name('password.otp.verify');
    Route::post('verify-otp', [OtpPasswordResetController::class, 'verify'])
        ->middleware('throttle:otp-verify')
        ->name('password.otp.verify.store');
    Route::get('reset-password', [OtpPasswordResetController::class, 'showReset'])->name('password.new');
    Route::post('reset-password', [OtpPasswordResetController::class, 'reset'])
        ->middleware('throttle:password-reset')
        ->name('password.new.store');
    Route::get('reset-code', [ManualResetCodeController::class, 'show'])->name('password.manual-code');
    Route::post('reset-code', [ManualResetCodeController::class, 'store'])
        ->middleware('throttle:manual-reset-code')
        ->name('password.manual-code.store');
});

Route::middleware(['auth'])->group(function () {
    Route::get('consent', [ConsentController::class, 'edit'])->name('consent.edit');
    Route::post('consent', [ConsentController::class, 'store'])->name('consent.store');

    Route::get('password/change-temporary', [TemporaryPasswordController::class, 'edit'])->name('temporary-password.edit');
    Route::post('password/change-temporary', [TemporaryPasswordController::class, 'update'])
        ->middleware('throttle:temporary-password')
        ->name('temporary-password.update');

    Route::get('dashboard', [StaffDashboardController::class, 'entry'])->name('dashboard');

    Route::get('files/{media}/download', MedicalFileDownloadController::class)->whereNumber('media')->can('download', 'media')->name('files.download');

    Route::post('notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');

    Route::get('booking', [BookingController::class, 'create'])->can('create', Appointment::class)->name('patient.booking.create');
    Route::get('appointments/{appointment}', [AppointmentController::class, 'show'])->can('view', 'appointment')->name('patient.appointments.show');
    Route::post('appointments', [AppointmentController::class, 'store'])->name('patient.appointments.store');
    Route::post('appointments/{appointment}/cancel', [AppointmentController::class, 'cancel'])->name('patient.appointments.cancel');
    Route::post('appointments/{appointment}/reschedule', [AppointmentController::class, 'reschedule'])->name('patient.appointments.reschedule');

    Route::get('follow-ups', [FollowUpController::class, 'index'])->can('viewAny', FollowUp::class)->name('patient.follow-ups.index');

    Route::get('visits', [VisitHistoryController::class, 'index'])->can('viewAnyOwn', Visit::class)->name('patient.visits.index');
    Route::get('visits/{visit}', [VisitHistoryController::class, 'show'])->can('viewOwn', 'visit')->name('patient.visits.show');

    Route::get('family-members', [FamilyMemberController::class, 'index'])->name('patient.family-members.index');
    Route::post('family-members', [FamilyMemberController::class, 'store'])->middleware('throttle:family-member-save')->name('patient.family-members.store');
    Route::patch('family-members/{patient}', [FamilyMemberController::class, 'update'])->middleware('throttle:family-member-save')->name('patient.family-members.update');
});

require __DIR__.'/settings.php';
require __DIR__.'/admin.php';
require __DIR__.'/staff.php';
require __DIR__.'/polling.php';
