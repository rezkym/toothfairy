<?php

namespace App\Actions\Patients;

use App\Enums\FamilyRelationship;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

class AddFamilyMember
{
    public function __construct(
        private readonly CreatePatient $createPatient,
    ) {}

    /** @param array<string, mixed> $attributes */
    public function handle(User $user, array $attributes): Patient
    {
        Gate::forUser($user)->authorize('create', Patient::class);

        return $this->createPatient->handle([
            ...Arr::only($attributes, ['name', 'nik', 'birth_date', 'gender', 'address']),
            'relationship_to_account' => $attributes['relationship_to_account'] ?? FamilyRelationship::Other,
            'account_user_id' => $user->id,
            'phone' => null,
            'created_by_user_id' => $user->id,
        ]);
    }
}
