<?php

namespace App\Actions\Admin;

use App\Models\Doctor;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateDoctorStatus
{
    public function __construct(private readonly CheckDoctorHasUnfinishedAppointments $hasUnfinishedAppointments) {}

    /** @throws ValidationException */
    public function handle(Doctor $doctor, bool $isActive, User $actor): Doctor
    {
        return DB::transaction(function () use ($doctor, $isActive, $actor): Doctor {
            $lockedDoctor = Doctor::query()->lockForUpdate()->findOrFail($doctor->id);
            $before = $lockedDoctor->is_active;

            if ($before === $isActive) {
                return $lockedDoctor;
            }

            if (! $isActive && $this->hasUnfinishedAppointments->handle($lockedDoctor)) {
                throw ValidationException::withMessages(['is_active' => trans('doctors.has_open_appointments')]);
            }

            $lockedDoctor->update(['is_active' => $isActive]);
            $user = $lockedDoctor->user()->firstOrFail();

            activity('access')->causedBy($actor)->performedOn($user)->withProperties([
                'giver_user_id' => $actor->id,
                'receiver_user_id' => $user->id,
                'scope' => ['doctor_id' => $lockedDoctor->id],
                'before' => ['is_active' => $before],
                'after' => ['is_active' => $isActive],
            ])->log('update_doctor_status');

            return $lockedDoctor;
        });
    }
}
