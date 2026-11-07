<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Clinic;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Branch> */
class BranchFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'clinic_id' => Clinic::factory(),
            'name' => fake('id_ID')->city(),
            'address' => fake('id_ID')->address(),
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ];
    }
}
