<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\BranchOpeningHour;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<BranchOpeningHour> */
class BranchOpeningHourFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'day_of_week' => 1,
            'opens_at' => '08:00',
            'closes_at' => '17:00',
        ];
    }
}
