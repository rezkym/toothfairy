<?php

use App\Enums\SystemSettingKey;
use App\Models\SystemSetting;
use Database\Seeders\SystemSettingSeeder;

it('SCHED-07, domains/11-admin-settings/data.md §5: membuat kapasitas sesi bawaan lima', function () {
    $this->seed(SystemSettingSeeder::class);

    $this->assertDatabaseCount('system_settings', 1);
    $setting = SystemSetting::query()->sole();
    expect($setting->key)->toBe(SystemSettingKey::DefaultSessionCapacity->value)
        ->and($setting->value)->toBe(5)
        ->and($setting->updated_by_user_id)->toBeNull();
});

it('T1.3: seed ulang tidak menggandakan pengaturan sistem', function () {
    $this->seed(SystemSettingSeeder::class);
    $settings = SystemSetting::query()->get()->toArray();

    $this->seed(SystemSettingSeeder::class);

    expect(SystemSetting::query()->get()->toArray())->toBe($settings);
    $this->assertDatabaseCount('system_settings', 1);
});

it('D-53: seed ulang mempertahankan kapasitas yang telah diatur', function () {
    $this->seed(SystemSettingSeeder::class);
    SystemSetting::query()->sole()->update(['value' => 8]);

    $this->seed(SystemSettingSeeder::class);

    expect(SystemSetting::query()->sole()->value)->toBe(8);
});
