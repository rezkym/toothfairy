<?php

namespace Database\Factories;

use App\Enums\ConsentType;
use App\Models\ConsentText;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ConsentText> */
class ConsentTextFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'consent_type' => ConsentType::PrivacyNotice,
            'version' => fake('id_ID')->unique()->numberBetween(1, 100000),
            'title' => fake('id_ID')->sentence(),
            'body' => fake('id_ID')->paragraphs(3, true),
            'is_active' => false,
            'published_by_user_id' => null,
            'published_at' => null,
        ];
    }
}
