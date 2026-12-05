<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\PracticeSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PracticeSchedule> */
class PracticeScheduleFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'doctor_id' => Doctor::factory(),
            'branch_id' => Branch::factory(),
            'day_of_week' => 1,
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'session_duration_minutes' => 30,
            'default_capacity' => 5,
            'is_active' => true,
        ];
    }
}
