<?php

namespace App\Actions\Patients;

use App\Enums\AccountStatus;
use App\Enums\FamilyRelationship;
use App\Models\Patient;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Dasar pindah & tautkan akun pasien [D-134]: kunci pasien lalu akun tujuan (urutan tetap), Policy staf pada
 * baris terkunci, syarat akun/pasien diperiksa ulang di dalam kunci, ubah akun + audit atomik.
 * Data klinis/booking menempel ke patient_id sehingga ikut tanpa disentuh [domains/01-auth-account/spec.md §3 AUTH-19 (dulu Q62)].
 */
abstract class AssignsPatientAccount
{
    /** Syarat pasien terhadap akun tujuan; melempar ValidationException bila tidak terpenuhi. */
    abstract protected function guardPatient(Patient $patient, User $targetAccount): void;

    /**
     * @param  User|Closure(Patient): User  $targetAccount  akun yang sudah ada, atau pembuat akun baru yang dipanggil di dalam kunci [D-145]
     * @param  array<string, string>  $extraProperties
     */
    protected function assign(Patient $patient, User|Closure $targetAccount, FamilyRelationship $relationship, User $actor, string $ability, string $description, array $extraProperties = []): Patient
    {
        return DB::transaction(function () use ($patient, $targetAccount, $relationship, $actor, $ability, $description, $extraProperties): Patient {
            $current = Patient::query()->lockForUpdate()->findOrFail($patient->id);
            Gate::forUser($actor)->authorize($ability, $current);
            $target = $targetAccount instanceof Closure ? $targetAccount($current) : User::query()->lockForUpdate()->find($targetAccount->id);
            if ($target === null || ! $target->hasRole('patient') || $target->account_status !== AccountStatus::Active) {
                throw ValidationException::withMessages(['account_user_id' => trans('patients.account_unavailable')]);
            }
            $this->guardPatient($current, $target);
            if ($relationship === FamilyRelationship::Self && $this->hasSelfPatient($target, $current)) {
                throw ValidationException::withMessages(['relationship_to_account' => trans('patients.self_already_exists')]);
            }

            $before = $this->snapshot($current);
            $current->update(['account_user_id' => $target->id, 'relationship_to_account' => $relationship]);
            activity('patients')->causedBy($actor)->performedOn($current)->withProperties([
                'before' => $before,
                'after' => $this->snapshot($current),
                ...$extraProperties,
            ])->log($description);

            return $current;
        });
    }

    /** Alasan pindah akun: teks tidak kosong setelah spasi tepi dibuang [D-134]. */
    protected function requiredReason(string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => trans('patients.move_reason_required')]);
        }

        return $reason;
    }

    private function hasSelfPatient(User $account, Patient $except): bool
    {
        return Patient::query()->where('account_user_id', $account->id)
            ->where('relationship_to_account', FamilyRelationship::Self)->whereKeyNot($except->id)->exists();
    }

    /** @return array{account_user_id: int|null, relationship_to_account: string|null} */
    private function snapshot(Patient $patient): array
    {
        return ['account_user_id' => $patient->account_user_id, 'relationship_to_account' => $patient->relationship_to_account?->value];
    }
}
