<?php

use App\Http\Controllers\Staff\AssistantInviteController;
use App\Http\Controllers\Staff\DoctorSettingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->prefix('staff')->name('staff.')->group(function () {
    Route::patch('doctors/{doctor}/late-tolerance', [DoctorSettingController::class, 'update'])->name('doctors.late-tolerance.update');
    Route::get('assistants', [AssistantInviteController::class, 'index'])->name('assistants.index');
    Route::post('assistant-invites', [AssistantInviteController::class, 'store'])->name('assistant-invites.store');
    Route::post('assistant-invites/accept', [AssistantInviteController::class, 'accept'])->name('assistant-invites.accept');
    Route::delete('assistant-invites/{invite}', [AssistantInviteController::class, 'destroy'])->name('assistant-invites.destroy');
});
