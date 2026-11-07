<?php

namespace Database\Factories;

use App\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake('id_ID')->name(),
            'email' => fake('id_ID')->unique()->safeEmail(),
            'phone' => fake('id_ID')->unique()->numerify('628##########'),
            'password' => static::$password ??= Hash::make('password'),
            'must_change_password' => false,
            'account_status' => AccountStatus::Active,
            'last_login_at' => null,
            'remember_token' => Str::random(10),
        ];
    }

    public function temporaryAccount(): static
    {
        return $this->state(fn (array $attributes): array => ['must_change_password' => true]);
    }
}
