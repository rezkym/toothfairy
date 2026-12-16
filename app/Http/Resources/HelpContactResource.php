<?php

namespace App\Http\Resources;

use App\Enums\SystemSettingKey;
use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/** Kontak bantuan klinik: baris yang belum ada dikirim sebagai null [D-610]. */
class HelpContactResource extends JsonResource
{
    /**
     * @param  Collection<string, SystemSetting>  $resource  baris pengaturan dengan kunci nama pengaturan
     */
    public function __construct(Collection $resource)
    {
        parent::__construct($resource);
    }

    /** Kontak bantuan yang tersimpan sekarang: dipakai halaman Pengaturan sistem dan Lupa password [D-657b]. */
    public static function current(): self
    {
        return new self(SystemSetting::query()
            ->whereIn('key', [SystemSettingKey::HelpContactPhone->value, SystemSettingKey::HelpContactHours->value])
            ->get()->keyBy('key'));
    }

    /** @return array<string, string|null> */
    public function toArray(Request $request): array
    {
        return [
            SystemSettingKey::HelpContactPhone->value => $this->resource->get(SystemSettingKey::HelpContactPhone->value)?->value,
            SystemSettingKey::HelpContactHours->value => $this->resource->get(SystemSettingKey::HelpContactHours->value)?->value,
        ];
    }
}
