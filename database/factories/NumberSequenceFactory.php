<?php

namespace Database\Factories;

use App\Models\NumberSequence;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<NumberSequence> */
class NumberSequenceFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            // D-547: wilayah nama factory:, tidak pernah dipakai aplikasi, jadi tidak mungkin sama dengan kunci aplikasi.
            'key' => 'factory:'.Str::lower(Str::ulid()),
            'last_number' => 0,
        ];
    }
}
