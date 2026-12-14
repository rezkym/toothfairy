<?php

namespace App\Actions\Appointments;

use App\Actions\Patients\AddFamilyMember;
use App\Actions\Patients\CreatePatient;
use App\Actions\Patients\CreateTemporaryAccount;
use App\Enums\AccountStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateWalkInAppointment
{
    public function __construct(
        private readonly CreateStaffAppointment $createStaffAppointment,
        private readonly CreateTemporaryAccount $createTemporaryAccount,
        private readonly CreatePatient $createPatient,
        private readonly AddFamilyMember $addFamilyMember,
    ) {}

    /**
     * @param  'existing'|'temporary_account'|'offline'|'family_member'  $patientMode
     * @param  array<string, scalar|null>  $attributes
     */
    public function handle(User $actor, AppointmentSession $session, string $patientMode, array $attributes): Appointment
    {
        return DB::transaction(function () use ($actor, $session, $patientMode, $attributes): Appointment {
            // Kunci sesi sebelum lookup pasien/pemilik agar seluruh jalur memakai urutan kunci yang sama.
            $session = AppointmentSession::query()->lockForUpdate()->findOrFail($session->id);
            $patient = match ($patientMode) {
                'existing' => Patient::query()->lockForUpdate()->findOrFail($attributes['patient_id']),
                'temporary_account' => Patient::query()->where('account_user_id', $this->createTemporaryAccount->handle($attributes, $actor, $session)->id)->sole(),
                'offline' => $this->createPatient->handle($attributes, $actor, $session),
                'family_member' => $this->addFamilyMember->handle(User::query()->role('patient')->where('account_status', AccountStatus::Active)->findOrFail($attributes['account_user_id']), $attributes, $actor, $session),
            };

            return $this->createStaffAppointment->handle($actor, $patient, $session);
        });
    }
}
