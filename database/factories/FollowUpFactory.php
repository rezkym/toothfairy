<?php

namespace Database\Factories;

use App\Enums\FollowUpStatus;
use App\Models\FollowUp;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FollowUp> */
class FollowUpFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'visit_id' => Visit::factory(),
            'patient_id' => fn (array $attributes): int => Visit::query()->whereKey($attributes['visit_id'])->firstOrFail()->patient_id,
            'doctor_id' => fn (array $attributes): int => Visit::query()->whereKey($attributes['visit_id'])->firstOrFail()->doctor_id,
            'due_on' => null,
            'note' => null,
            'status' => FollowUpStatus::Scheduled,
            'created_by_user_id' => User::factory(),
        ];
    }
}
