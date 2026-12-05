<?php

namespace App\Actions\Schedules;

use App\Models\Doctor;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UpdateDoctorLateTolerance
{
    public function handle(Doctor $doctor, int $lateAfterMinutes, User $actor): Doctor
    {
        return DB::transaction(function () use ($doctor, $lateAfterMinutes, $actor): Doctor {
            $lockedDoctor = Doctor::query()->lockForUpdate()->findOrFail($doctor->id);
            $before = $lockedDoctor->late_after_minutes;
            if ($before === $lateAfterMinutes) {
                return $lockedDoctor;
            }

            $lockedDoctor->update(['late_after_minutes' => $lateAfterMinutes]);
            activity('doctor-settings')->causedBy($actor)->performedOn($lockedDoctor)->withProperties([
                'doctor_id' => $lockedDoctor->id,
                'before' => ['late_after_minutes' => $before],
                'after' => ['late_after_minutes' => $lateAfterMinutes],
            ])->log('update_late_tolerance');

            return $lockedDoctor;
        });
    }
}
