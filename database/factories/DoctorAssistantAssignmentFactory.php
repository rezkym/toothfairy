<?php

namespace Database\Factories;

use App\Enums\AssignmentStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DoctorAssistantAssignment> */
class DoctorAssistantAssignmentFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'doctor_id' => Doctor::factory(),
            'assistant_user_id' => User::factory(),
            'branch_id' => Branch::factory(),
            'doctor_assistant_invite_id' => null,
            'status' => AssignmentStatus::PendingConfiguration,
            'configured_at' => null,
            'revoked_at' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (DoctorAssistantAssignment $assignment): void {
            $assignment->assistantUser()->firstOrFail()->assignRole('assistant');
        });
    }
}
