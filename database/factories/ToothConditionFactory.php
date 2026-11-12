<?php

namespace Database\Factories;

use App\Models\ToothCondition;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ToothCondition> */
class ToothConditionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'code' => fake('id_ID')->unique()->lexify('condition_????????????????'),
            'label' => 'Kondisi fiktif '.fake('id_ID')->word(),
            'symbol' => null,
            'color' => null,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }
}
