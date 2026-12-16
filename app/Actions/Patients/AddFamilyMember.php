<?php

namespace App\Actions\Patients;

use App\Enums\AccountStatus;
use App\Enums\FamilyRelationship;
use App\Enums\Gender;
use App\Exceptions\SimilarPatientsFound;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class AddFamilyMember
{
    public function __construct(
        private readonly CreatePatient $createPatient,
        private readonly FindSimilarPatients $findSimilarPatients,
    ) {}

    /** @param array<string, mixed> $attributes */
    public function handle(User $user, array $attributes, ?User $actor = null, ?AppointmentSession $session = null): Patient
    {
        if (($actor === null) !== ($session === null)) {
            throw new AuthorizationException;
        }
        if ($actor !== null && $session !== null) {
            return $this->createForStaff($user, $attributes, $actor, $session);
        }
        Gate::forUser($user)->authorize('create', Patient::class);

        try {
            return DB::transaction(function () use ($user, $attributes): Patient {
                $phone = $this->normalizedPhone($attributes);
                $this->rejectSimilarPatients($attributes, $phone);

                return $this->createPatient->handle([
                    ...Arr::only($attributes, ['name', 'nik', 'birth_date', 'gender', 'address']),
                    'relationship_to_account' => $attributes['relationship_to_account'] ?? FamilyRelationship::Other,
                    'account_user_id' => $user->id,
                    'phone' => $phone,
                    'created_by_user_id' => $user->id,
                ]);
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw SimilarPatientsFound::nikErrorFrom($exception, 'patients.own_nik_taken');
        }
    }

    /** @param array<string, mixed> $attributes */
    private function createForStaff(User $owner, array $attributes, User $actor, AppointmentSession $session): Patient
    {
        return DB::transaction(function () use ($owner, $attributes, $actor, $session): Patient {
            $currentSession = AppointmentSession::query()->with(['doctor', 'branch'])->lockForUpdate()->findOrFail($session->id);
            Gate::forUser($actor)->authorize('createForStaff', [Patient::class, $currentSession]);
            $currentOwner = User::query()->lockForUpdate()->findOrFail($owner->id);
            if (! $currentOwner->hasRole('patient') || $currentOwner->account_status !== AccountStatus::Active) {
                throw (new AuthorizationException)->withStatus(404);
            }
            $validated = Validator::make($attributes, [
                'name' => ['required', 'string', 'max:150'],
                'relationship_to_account' => ['nullable', Rule::enum(FamilyRelationship::class)->except([FamilyRelationship::Self])],
                'nik' => ['bail', 'nullable', 'string', 'digits:16'],
                'birth_date' => ['nullable', 'date_format:Y-m-d'],
                'gender' => ['nullable', Rule::enum(Gender::class)],
                'address' => ['nullable', 'string'],
                'confirm_new_patient' => ['nullable', 'boolean'],
            ])->validate();
            $this->rejectSimilarPatients($validated);

            return $this->createPatient->handle([
                ...Arr::only($validated, ['name', 'nik', 'birth_date', 'gender', 'address']),
                'relationship_to_account' => ($validated['relationship_to_account'] ?? null) ?: FamilyRelationship::Other,
                'account_user_id' => $currentOwner->id,
                'phone' => null,
                'created_by_user_id' => $actor->id,
            ]);
        });
    }

    /**
     * HP opsional anggota (jalur pemilik): kosong menjadi null, selain itu dinormalkan; format salah melempar galat `phone`
     * (domains/01-auth-account/spec.md §HP anggota dan penerima pemberitahuan, D-480).
     *
     * @param  array<string, mixed>  $attributes
     */
    private function normalizedPhone(array $attributes): ?string
    {
        $phone = $attributes['phone'] ?? null;

        return is_string($phone) && trim($phone) !== '' ? PhoneNumber::normalize($phone) : null;
    }

    /**
     * Kemiripan: NIK, serta nama atau HP dengan tanggal lahir [D-518]. Jalur petugas tidak menyimpan HP anggota, jadi `$phone` kosong.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function rejectSimilarPatients(array $attributes, ?string $phone = null): void
    {
        $similar = $this->findSimilarPatients->handle($attributes['name'], $phone, ($attributes['nik'] ?? null) ?: null, ($attributes['birth_date'] ?? null) ?: null);
        SimilarPatientsFound::throwUnlessConfirmed($similar, (bool) ($attributes['confirm_new_patient'] ?? false));
    }
}
