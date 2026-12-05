<?php

namespace Database\Factories;

use App\Models\ManualPasswordReset;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ManualPasswordReset> */
class ManualPasswordResetFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'issued_by_user_id' => User::factory(),
            'code_hash' => hash('sha256', 'K7M2QX9P'),
            'expires_at' => now()->addMinutes(config()->integer('clinic.manual_reset_valid_minutes')),
            'attempt_count' => 0,
            'used_at' => null,
            'revoked_at' => null,
        ];
    }
}
