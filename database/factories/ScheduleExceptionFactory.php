<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\ScheduleException;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ScheduleException> */
class ScheduleExceptionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'doctor_id' => Doctor::factory(),
            'branch_id' => Branch::factory(),
            'date' => now()->addDay()->toDateString(),
            'reason' => null,
            'created_by_user_id' => fn (array $attributes): int => Doctor::query()->whereKey($attributes['doctor_id'])->firstOrFail()->user_id,
        ];
    }
}
