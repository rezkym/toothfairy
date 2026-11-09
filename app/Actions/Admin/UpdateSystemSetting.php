<?php

namespace App\Actions\Admin;

use App\Enums\SystemSettingKey;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UpdateSystemSetting
{
    public function handle(SystemSettingKey $key, int $value, User $actor): SystemSetting
    {
        return DB::transaction(function () use ($key, $value, $actor): SystemSetting {
            $setting = SystemSetting::query()->lockForUpdate()->findOrFail($key->value);
            if ($setting->value === $value) {
                return $setting;
            }

            $before = $setting->value;
            $setting->update(['value' => $value, 'updated_by_user_id' => $actor->id]);
            // D-108: PK setting berupa string, sedangkan subject_id audit berupa bigint.
            activity('system-settings')->causedBy($actor)->withProperties([
                'key' => $key->value, 'before' => ['value' => $before], 'after' => ['value' => $value],
            ])->log('update_system_setting');

            return $setting;
        });
    }
}
