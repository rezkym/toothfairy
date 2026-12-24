<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\AuditRetentionController;
use App\Http\Controllers\Admin\BranchController;
use App\Http\Controllers\Admin\BranchOpeningExceptionController;
use App\Http\Controllers\Admin\BranchOpeningHoursController;
use App\Http\Controllers\Admin\BranchSessionQuotaController;
use App\Http\Controllers\Admin\ConsentTextController;
use App\Http\Controllers\Admin\DoctorAssistantInviteController;
use App\Http\Controllers\Admin\DoctorController;
use App\Http\Controllers\Admin\HelpContactController;
use App\Http\Controllers\Admin\SystemSettingController;
use App\Http\Controllers\Admin\ToothConditionController;
use App\Http\Controllers\Admin\TreatmentController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserPasswordResetController;
use App\Http\Controllers\Admin\WhatsappConnectionController;
use App\Http\Controllers\Admin\WhatsappQueueController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('settings', [SystemSettingController::class, 'index'])->name('settings.index');
    Route::patch('settings/session-quotas', [BranchSessionQuotaController::class, 'updateAll'])->name('settings.session-quotas.update-all');
    Route::patch('settings/session-quotas/{branch}', [BranchSessionQuotaController::class, 'update'])->name('settings.session-quotas.update');
    Route::patch('settings/audit-retention', [AuditRetentionController::class, 'update'])->name('settings.audit-retention.update');
    Route::patch('settings/help-contact', [HelpContactController::class, 'update'])->name('settings.help-contact.update');

    Route::get('tooth-conditions', [ToothConditionController::class, 'index'])->name('tooth-conditions.index');
    Route::post('tooth-conditions', [ToothConditionController::class, 'store'])->name('tooth-conditions.store');
    Route::patch('tooth-conditions/{toothCondition}', [ToothConditionController::class, 'update'])->name('tooth-conditions.update');

    Route::get('treatments', [TreatmentController::class, 'index'])->name('treatments.index');
    Route::post('treatments', [TreatmentController::class, 'store'])->name('treatments.store');
    Route::patch('treatments/{treatment}', [TreatmentController::class, 'update'])->name('treatments.update');

    Route::get('consent-texts', [ConsentTextController::class, 'index'])->name('consent-texts.index');
    Route::get('consent-texts/{consentText}', [ConsentTextController::class, 'show'])->name('consent-texts.show');
    Route::post('consent-texts', [ConsentTextController::class, 'store'])->name('consent-texts.store');
    Route::post('consent-texts/{consentText}/activate', [ConsentTextController::class, 'activate'])->name('consent-texts.activate');

    Route::get('branches', [BranchController::class, 'index'])->name('branches.index');
    Route::post('branches', [BranchController::class, 'store'])->name('branches.store');
    Route::patch('branches/{branch}', [BranchController::class, 'update'])->name('branches.update');
    Route::get('branches/{branch}/opening-hours', [BranchOpeningHoursController::class, 'show'])->name('branches.opening-hours.show');
    Route::put('branches/{branch}/opening-hours', [BranchOpeningHoursController::class, 'update'])->name('branches.opening-hours.update');
    Route::scopeBindings()->group(function () {
        Route::post('branches/{branch}/opening-exceptions', [BranchOpeningExceptionController::class, 'store'])->name('branches.opening-exceptions.store');
        Route::patch('branches/{branch}/opening-exceptions/{opening_exception}', [BranchOpeningExceptionController::class, 'update'])->name('branches.opening-exceptions.update');
        Route::delete('branches/{branch}/opening-exceptions/{opening_exception}', [BranchOpeningExceptionController::class, 'destroy'])->name('branches.opening-exceptions.destroy');
    });

    Route::get('doctors', [DoctorController::class, 'index'])->name('doctors.index');
    Route::post('doctors', [DoctorController::class, 'store'])->name('doctors.store');
    Route::put('doctors/{doctor}/branches', [DoctorController::class, 'updateBranches'])->name('doctors.branches.update');
    Route::get('doctors/{doctor}/assistant-invites', [DoctorAssistantInviteController::class, 'index'])->name('doctors.assistant-invites.index');
    Route::post('doctors/{doctor}/assistant-invites', [DoctorAssistantInviteController::class, 'store'])->name('doctors.assistant-invites.store');
    Route::patch('doctors/{doctor}/branches/{branch}/status', [DoctorController::class, 'updateBranchStatus'])->name('doctors.branches.status.update');
    Route::patch('doctors/{doctor}/status', [DoctorController::class, 'updateStatus'])->name('doctors.status.update');

    Route::get('users', [UserController::class, 'index'])->name('users.index');
    Route::post('users', [UserController::class, 'store'])->name('users.store');
    Route::put('users/{user}/access', [UserController::class, 'updateAccess'])->name('users.access.update');
    Route::patch('users/{user}/status', [UserController::class, 'updateStatus'])->name('users.status.update');
    Route::patch('users/{user}/phone', [UserController::class, 'updatePhone'])->name('users.phone.update');
    Route::post('users/{user}/password-reset', [UserPasswordResetController::class, 'store'])->name('users.password-reset.store');

    Route::get('audit-log', [AuditLogController::class, 'index'])->name('audit-log.index');

    Route::get('whatsapp', [WhatsappConnectionController::class, 'show'])->name('whatsapp.show');
    Route::get('whatsapp/main/qr', [WhatsappConnectionController::class, 'qr'])->name('whatsapp.main.qr');
    Route::post('whatsapp/main/reset', [WhatsappConnectionController::class, 'reset'])->name('whatsapp.main.reset');
    Route::delete('whatsapp/main', [WhatsappConnectionController::class, 'destroy'])->name('whatsapp.main.destroy');
    Route::get('whatsapp/branches/{branch}/qr', [WhatsappConnectionController::class, 'qr'])->name('whatsapp.branches.qr');
    Route::post('whatsapp/branches/{branch}/connect', [WhatsappConnectionController::class, 'connect'])->name('whatsapp.branches.connect');
    Route::post('whatsapp/branches/{branch}/reset', [WhatsappConnectionController::class, 'reset'])->name('whatsapp.branches.reset');
    Route::delete('whatsapp/branches/{branch}', [WhatsappConnectionController::class, 'destroy'])->name('whatsapp.branches.destroy');
    Route::get('whatsapp/queue', [WhatsappQueueController::class, 'show'])->name('whatsapp.queue');
    Route::post('whatsapp/queue/{message:request_id}/send-now', [WhatsappQueueController::class, 'sendNow'])->name('whatsapp.queue.send-now');
    Route::post('whatsapp/queue/{message:request_id}/resend', [WhatsappQueueController::class, 'resend'])->name('whatsapp.queue.resend');
});
