<?php

namespace App\Http\Resources;

use App\Enums\SystemSettingKey;
use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SystemSetting */
class SystemSettingResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [SystemSettingKey::DefaultSessionCapacity->value => $this->value];
    }
}
