<?php

namespace App\Actions\Admin;

use App\Enums\SystemSettingKey;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UpdateHelpContact
{
    /**
     * Menyimpan kontak bantuan klinik. Baris yang belum ada berarti "belum diisi" [D-610]; nilai sama tidak menulis apa pun.
     * Audit hanya memuat nama kunci yang berubah, tidak pernah nomor atau jam layanan [D-612].
     *
     * @param  array<string, string|null>  $values  nama kunci kontak bantuan => nilai baru (null = dikosongkan)
     */
    public function handle(array $values, User $actor): void
    {
        DB::transaction(function () use ($values, $actor): void {
            $changed = [];

            foreach ($values as $name => $value) {
                $key = SystemSettingKey::from($name);
                $setting = SystemSetting::query()->lockForUpdate()->find($key->value);

                if ($setting === null && $value === null) {
                    continue;
                }

                if ($setting === null) {
                    SystemSetting::query()->create(['key' => $key->value, 'value' => $value, 'updated_by_user_id' => $actor->id]);
                } elseif ($setting->value !== $value) {
                    $this->store($setting, $value, $actor);
                } else {
                    continue;
                }

                $changed[] = $key->value;
            }

            if ($changed !== []) {
                // D-108: PK setting berupa string, sedangkan subject_id audit berupa bigint.
                activity('system-settings')->causedBy($actor)->withProperties(['keys' => $changed])->log('update_system_setting');
            }
        });
    }

    /** Kolom `value` bertipe JSON tidak boleh SQL NULL, jadi "dikosongkan" disimpan sebagai literal JSON `null`. */
    private function store(SystemSetting $setting, ?string $value, User $actor): void
    {
        if ($value !== null) {
            $setting->update(['value' => $value, 'updated_by_user_id' => $actor->id]);

            return;
        }

        SystemSetting::query()->whereKey($setting->getKey())->update(['value' => 'null', 'updated_by_user_id' => $actor->id]);
    }
}
