<?php

namespace Database\Factories;

use App\Models\Consent;
use App\Models\ConsentText;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Consent> */
class ConsentFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'consent_text_id' => ConsentText::factory(),
            'accepted_at' => now(),
            'ip_address' => fake('id_ID')->ipv4(),
        ];
    }
}
