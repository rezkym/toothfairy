<?php

namespace App\Actions\Patients;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class UpdatePatientIdentity
{
    private const FIELDS = ['nik', 'birth_date', 'gender', 'address'];

    /**
     * @param  array<string, mixed>  $attributes
     * @param  bool  $byStaff  ditetapkan controller (bukan input klien): petugas diperiksa Policy staf dan diaudit [D-132]
     */
    public function handle(Patient $patient, array $attributes, User $user, bool $byStaff = false): Patient
    {
        return DB::transaction(function () use ($patient, $attributes, $user, $byStaff): Patient {
            $currentPatient = Patient::query()->lockForUpdate()->findOrFail($patient->id);
            Gate::forUser($user)->authorize($byStaff ? 'updateForStaff' : 'update', $currentPatient);

            $before = $this->snapshot($currentPatient);
            $currentPatient->update(Arr::only($attributes, self::FIELDS));
            $changed = array_keys(array_diff_assoc($this->snapshot($currentPatient), $before));

            if ($byStaff && $changed !== []) {
                activity('patients')->causedBy($user)->performedOn($currentPatient)->withProperties([
                    'before' => Arr::only($before, $changed),
                    'after' => Arr::only($this->snapshot($currentPatient), $changed),
                ])->log('update_patient_identity');
            }

            return $currentPatient;
        });
    }

    /** @return array<string, string|null> */
    private function snapshot(Patient $patient): array
    {
        return [
            'nik' => $patient->nik,
            'birth_date' => $patient->birth_date?->format('Y-m-d'),
            'gender' => $patient->gender?->value,
            'address' => $patient->address,
        ];
    }
}
