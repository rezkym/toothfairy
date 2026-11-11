<?php

namespace App\Actions\Patients;

use App\Enums\AccountStatus;
use App\Enums\FamilyRelationship;
use App\Enums\Gender;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class AddFamilyMember
{
    public function __construct(
        private readonly CreatePatient $createPatient,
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

        return $this->createPatient->handle([
            ...Arr::only($attributes, ['name', 'nik', 'birth_date', 'gender', 'address']),
            'relationship_to_account' => $attributes['relationship_to_account'] ?? FamilyRelationship::Other,
            'account_user_id' => $user->id,
            'phone' => null,
            'created_by_user_id' => $user->id,
        ]);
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
            ])->validate();

            return $this->createPatient->handle([
                ...Arr::only($validated, ['name', 'nik', 'birth_date', 'gender', 'address']),
                'relationship_to_account' => ($validated['relationship_to_account'] ?? null) ?: FamilyRelationship::Other,
                'account_user_id' => $currentOwner->id,
                'phone' => null,
                'created_by_user_id' => $actor->id,
            ]);
        });
    }
}
