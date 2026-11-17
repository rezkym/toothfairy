<?php

namespace App\Actions\Admin;

use App\Models\Doctor;
use App\Models\PracticeSchedule;
use Illuminate\Validation\ValidationException;

/** Aturan penolakan melepas/menonaktifkan praktik dokter di satu cabang [D-222 butir 1, D-229]; satu sumber untuk Superadmin dan Admin cabang. */
class EnsureDoctorBranchCanBeReleased
{
    public function __construct(private readonly CheckDoctorHasUnfinishedAppointments $hasUnfinishedAppointments) {}

    /** @throws ValidationException */
    public function handle(Doctor $doctor, int $branchId, string $branchName, string $errorKey): void
    {
        if (PracticeSchedule::query()->where('doctor_id', $doctor->id)->where('branch_id', $branchId)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages([$errorKey => trans('doctors.branch_has_active_schedule', ['branch' => $branchName])]);
        }

        if ($this->hasUnfinishedAppointments->handle($doctor, $branchId)) {
            throw ValidationException::withMessages([$errorKey => trans('doctors.branch_has_open_appointments', ['branch' => $branchName])]);
        }
    }
}
