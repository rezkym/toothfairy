<?php

namespace Database\Factories;

use App\Enums\DelegationRequestStatus;
use App\Enums\MedicalRecordField;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\MedicalEditDelegationRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MedicalEditDelegationRequest> */
class MedicalEditDelegationRequestFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'doctor_id' => Doctor::factory(), 'assistant_user_id' => User::factory(), 'branch_id' => Branch::factory(),
            'requested_fields' => [MedicalRecordField::Diagnosis->value], 'requested_valid_until' => now()->addDay(),
            'can_manage_visibility' => false, 'reason' => 'Alasan permintaan fiktif', 'status' => DelegationRequestStatus::Pending,
            'reviewed_by_user_id' => null, 'review_note' => null, 'reviewed_at' => null, 'medical_edit_delegation_id' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (MedicalEditDelegationRequest $request): void {
            $request->assistantUser()->firstOrFail()->assignRole('assistant');
        });
    }
}
