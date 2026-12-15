<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\BranchSessionQuota;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<BranchSessionQuota> */
class BranchSessionQuotaFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'initial_capacity' => 5,
            'max_capacity' => 10,
            'updated_by_user_id' => null,
        ];
    }
}
