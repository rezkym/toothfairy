<?php

namespace App\Actions\Patients;

use App\Enums\FamilyRelationship;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Pindah pasien ke AKUN BARU sementara dalam satu langkah, satu transaksi [AUTH-19, D-145]. Urutan di dalam kunci:
 * kunci pasien → Policy → syarat pasien → buat akun (+ role + audit) → ubah pasien + audit. Tanpa pasien `self` baru.
 */
class MovePatientToNewAccount extends AssignsPatientAccount
{
    public function __construct(
        private readonly CreateTemporaryAccountUser $createAccountUser,
    ) {}

    public function handle(Patient $patient, string $name, string $phone, string $reason, FamilyRelationship $relationship, User $actor): Patient
    {
        $reason = $this->requiredReason($reason);

        return $this->assign(
            $patient,
            function (Patient $current) use ($name, $phone, $actor): User {
                $this->requireAccount($current);

                return $this->createAccountUser->handle(['name' => $name, 'phone' => $phone], $actor);
            },
            $relationship, $actor, 'moveAccountForStaff', 'move_patient_to_account', ['reason' => $reason],
        );
    }

    protected function guardPatient(Patient $patient, User $targetAccount): void
    {
        $this->requireAccount($patient);
    }

    /** Syarat pasien diperiksa sebelum akun dibuat agar pasien tanpa akun tidak memicu galat HP. */
    private function requireAccount(Patient $patient): void
    {
        if ($patient->account_user_id === null) {
            throw ValidationException::withMessages(['account_user_id' => trans('patients.move_requires_account')]);
        }
    }
}
