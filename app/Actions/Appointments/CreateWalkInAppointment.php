<?php

namespace App\Actions\Appointments;

use App\Actions\Patients\AddFamilyMember;
use App\Actions\Patients\CreatePatient;
use App\Actions\Patients\CreateTemporaryAccount;
use App\Actions\Patients\FindSimilarPatients;
use App\Enums\AccountStatus;
use App\Exceptions\SimilarPatientsFound;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CreateWalkInAppointment
{
    public function __construct(
        private readonly CreateStaffAppointment $createStaffAppointment,
        private readonly CreateTemporaryAccount $createTemporaryAccount,
        private readonly CreatePatient $createPatient,
        private readonly AddFamilyMember $addFamilyMember,
        private readonly FindSimilarPatients $findSimilarPatients,
    ) {}

    /**
     * @param  'existing'|'temporary_account'|'offline'|'family_member'  $patientMode
     * @param  array<string, scalar|null>  $attributes
     */
    public function handle(User $actor, AppointmentSession $session, string $patientMode, array $attributes): Appointment
    {
        try {
            return DB::transaction(fn (): Appointment => $this->create($actor, $session, $patientMode, $attributes));
        } catch (UniqueConstraintViolationException $exception) {
            throw SimilarPatientsFound::nikErrorFrom($exception, 'patients.nik_taken');
        }
    }

    /**
     * @param  'existing'|'temporary_account'|'offline'|'family_member'  $patientMode
     * @param  array<string, scalar|null>  $attributes
     */
    private function create(User $actor, AppointmentSession $session, string $patientMode, array $attributes): Appointment
    {
        // Kunci sesi sebelum lookup pasien/pemilik agar seluruh jalur memakai urutan kunci yang sama.
        $session = AppointmentSession::query()->lockForUpdate()->findOrFail($session->id);
        $patient = match ($patientMode) {
            'existing' => Patient::query()->lockForUpdate()->findOrFail($attributes['patient_id']),
            'temporary_account' => Patient::query()->where('account_user_id', $this->createTemporaryAccount->handle($attributes, $actor, $session)->id)->sole(),
            'offline' => $this->createOfflinePatient($attributes, $actor, $session),
            'family_member' => $this->addFamilyMember->handle(User::query()->role('patient')->where('account_status', AccountStatus::Active)->findOrFail($attributes['account_user_id']), $attributes, $actor, $session),
        };

        return $this->createStaffAppointment->handle($actor, $patient, $session);
    }

    /**
     * Hak petugas diperiksa di sini karena hasil pencarian memuat identitas pasien lain; `CreatePatient` memeriksanya lagi sebelum menyimpan.
     *
     * @param  array<string, scalar|null>  $attributes
     */
    private function createOfflinePatient(array $attributes, User $actor, AppointmentSession $session): Patient
    {
        Gate::forUser($actor)->authorize('createForStaff', [Patient::class, $session->load(['doctor', 'branch'])]);
        $similar = $this->findSimilarPatients->handle((string) $attributes['name'], PhoneNumber::normalize((string) $attributes['phone']),
            ((string) ($attributes['nik'] ?? '')) ?: null, ((string) ($attributes['birth_date'] ?? '')) ?: null);
        SimilarPatientsFound::throwUnlessConfirmed($similar, (bool) ($attributes['confirm_new_patient'] ?? false));

        return $this->createPatient->handle($attributes, $actor, $session);
    }
}
