<?php

namespace Database\Seeders;

use App\Enums\SystemSettingKey;
use App\Models\SystemSetting;
use Illuminate\Database\Seeder;

class SystemSettingSeeder extends Seeder
{
    public function run(): void
    {
        SystemSetting::query()->firstOrCreate(
            ['key' => SystemSettingKey::DefaultSessionCapacity->value],
            ['value' => 5],
        );
    }
}
