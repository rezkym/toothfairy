<?php

use App\Http\Controllers\Staff\AppointmentApprovalController;
use App\Http\Controllers\Staff\AppointmentCancellationController;
use App\Http\Controllers\Staff\AppointmentRescheduleController;
use App\Http\Controllers\Staff\AssignmentOnboardingController;
use App\Http\Controllers\Staff\AssistantAssignmentController;
use App\Http\Controllers\Staff\AssistantInviteController;
use App\Http\Controllers\Staff\DashboardController;
use App\Http\Controllers\Staff\DoctorSettingController;
use App\Http\Controllers\Staff\PatientController;
use App\Http\Controllers\Staff\PracticeScheduleController;
use App\Http\Controllers\Staff\SessionController;
use App\Http\Controllers\Staff\WalkInController;
use App\Models\Appointment;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->prefix('staff')->name('staff.')->group(function () {
    Route::get('walk-in/create', [WalkInController::class, 'create'])->name('walk-in.create');
    Route::get('walk-in/patients', [WalkInController::class, 'searchPatients'])->name('walk-in.patients');
    Route::get('walk-in/accounts', [WalkInController::class, 'searchAccounts'])->name('walk-in.accounts');
    Route::post('walk-in', [WalkInController::class, 'store'])->name('walk-in.store');
    Route::get('patients', [PatientController::class, 'index'])->name('patients.index');
    Route::get('patients/{patient}', [PatientController::class, 'show'])->name('patients.show');
    Route::patch('patients/{patient}', [PatientController::class, 'update'])->name('patients.update');
    Route::get('dashboard', [DashboardController::class, 'index'])->can('viewAny', Appointment::class)->name('dashboard');
    Route::get('approvals', [AppointmentApprovalController::class, 'index'])->name('approvals.index');
    Route::post('appointments/{appointment}/approve', [AppointmentApprovalController::class, 'approve'])->name('appointments.approve');
    Route::post('appointments/{appointment}/reject', [AppointmentApprovalController::class, 'reject'])->name('appointments.reject');
    Route::post('appointments/{appointment}/cancel', [AppointmentCancellationController::class, 'cancel'])->name('appointments.cancel');
    Route::post('appointments/{appointment}/reschedule', [AppointmentRescheduleController::class, 'reschedule'])->name('appointments.reschedule');
    Route::get('sessions', [SessionController::class, 'index'])->name('sessions.index');
    Route::post('sessions', [SessionController::class, 'store'])->name('sessions.store');
    Route::patch('sessions/{session}', [SessionController::class, 'update'])->name('sessions.update');
    Route::get('onboarding', [AssignmentOnboardingController::class, 'index'])->name('onboarding.index');
    Route::get('onboarding/{assignment}', [AssignmentOnboardingController::class, 'show'])->name('onboarding.show');
    Route::post('onboarding/{assignment}/complete', [AssignmentOnboardingController::class, 'complete'])->name('onboarding.complete');
    Route::get('schedules', [PracticeScheduleController::class, 'index'])->name('schedules.index');
    Route::post('schedules', [PracticeScheduleController::class, 'store'])->name('schedules.store');
    Route::patch('schedules/{practiceSchedule}', [PracticeScheduleController::class, 'update'])->name('schedules.update');
    Route::post('schedule-exceptions', [PracticeScheduleController::class, 'storeException'])->name('schedule-exceptions.store');
    Route::patch('schedule-exceptions/{scheduleException}', [PracticeScheduleController::class, 'updateException'])->name('schedule-exceptions.update');
    Route::delete('assistant-assignments/{assignment}', [AssistantAssignmentController::class, 'destroy'])->name('assistant-assignments.destroy');
    Route::patch('doctors/{doctor}/late-tolerance', [DoctorSettingController::class, 'update'])->name('doctors.late-tolerance.update');
    Route::get('assistants', [AssistantInviteController::class, 'index'])->name('assistants.index');
    Route::post('assistant-invites', [AssistantInviteController::class, 'store'])->name('assistant-invites.store');
    Route::post('assistant-invites/accept', [AssistantInviteController::class, 'accept'])->name('assistant-invites.accept');
    Route::delete('assistant-invites/{invite}', [AssistantInviteController::class, 'destroy'])->name('assistant-invites.destroy');
});
