<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Treatment;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Treatment> */
class TreatmentFactory extends Factory
{
    /** Bawaan: tindakan tambahan Superadmin (semua cabang, aktif). @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'code' => null,
            'branch_id' => null,
            'name' => 'Tindakan fiktif '.fake('id_ID')->unique()->numerify('######'),
            'sort_order' => 0,
            'is_active' => true,
        ];
    }

    public function builtIn(): static
    {
        return $this->state(fn (): array => ['code' => fake('id_ID')->unique()->lexify('treatment_????????????')]);
    }

    public function forBranch(Branch $branch): static
    {
        return $this->state(['branch_id' => $branch->id]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
