<?php

namespace App\Casts;

use App\Enums\AdditionalToothSurface;
use App\Enums\ToothSurface;
use App\Support\OdontogramEntries;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/** @implements CastsAttributes<ToothSurface|AdditionalToothSurface|null, ToothSurface|AdditionalToothSurface|string|null> */
class ToothSurfaceCast implements CastsAttributes
{
    /** @param array<string, mixed> $attributes */
    public function get(Model $model, string $key, mixed $value, array $attributes): ToothSurface|AdditionalToothSurface|null
    {
        return $value === null ? null : OdontogramEntries::surface((string) $value);
    }

    /** @param array<string, mixed> $attributes */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value instanceof ToothSurface || $value instanceof AdditionalToothSurface) {
            return $value->value;
        }

        return $this->get($model, $key, $value, $attributes)?->value;
    }
}
