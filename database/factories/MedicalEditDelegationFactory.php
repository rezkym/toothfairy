<?php

namespace Database\Factories;

use App\Enums\DelegationStatus;
use App\Enums\MedicalRecordField;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\MedicalEditDelegation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MedicalEditDelegation> */
class MedicalEditDelegationFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'doctor_id' => Doctor::factory(),
            'assistant_user_id' => User::factory(),
            'branch_id' => Branch::factory(),
            'allowed_fields' => [MedicalRecordField::Diagnosis->value],
            'can_manage_visibility' => false,
            'valid_until' => now()->addDay(),
            'status' => DelegationStatus::Active,
            'revoked_at' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (MedicalEditDelegation $delegation): void {
            $delegation->assistantUser()->firstOrFail()->assignRole('assistant');
        });
    }
}
