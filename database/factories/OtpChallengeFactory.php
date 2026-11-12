<?php

namespace Database\Factories;

use App\Enums\OtpStatus;
use App\Models\OtpChallenge;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/** @extends Factory<OtpChallenge> */
class OtpChallengeFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'phone' => fn (array $attributes): string => User::query()->whereKey($attributes['user_id'])->firstOrFail()->phone,
            'otp_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(config()->integer('clinic.otp_valid_minutes')),
            'attempt_count' => 0,
            'status' => OtpStatus::Pending,
            'verified_at' => null,
            'reset_token_hash' => null,
            'reset_token_expires_at' => null,
            'used_at' => null,
        ];
    }
}
