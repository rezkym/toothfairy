<?php

namespace Database\Factories;

use App\Enums\SystemSettingKey;
use App\Models\SystemSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SystemSetting> */
class SystemSettingFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'key' => SystemSettingKey::HelpContactPhone->value,
            'value' => fake('id_ID')->numerify('0751######'),
            'updated_by_user_id' => null,
        ];
    }
}
