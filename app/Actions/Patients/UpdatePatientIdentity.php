<?php

namespace App\Actions\Patients;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class UpdatePatientIdentity
{
    /** @param array<string, mixed> $attributes */
    public function handle(Patient $patient, array $attributes, User $user): Patient
    {
        return DB::transaction(function () use ($patient, $attributes, $user): Patient {
            $currentPatient = Patient::query()->lockForUpdate()->findOrFail($patient->id);
            Gate::forUser($user)->authorize('update', $currentPatient);

            $currentPatient->update(Arr::only($attributes, ['nik', 'birth_date', 'gender', 'address']));

            return $currentPatient;
        });
    }
}
