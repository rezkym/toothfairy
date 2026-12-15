<?php

namespace App\Casts;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Kolom `time` yang dibaca dan ditulis sebagai `HH:MM` (jam lokal cabang), bukan `HH:MM:SS` dari MySQL.
 *
 * @implements CastsAttributes<string|null, string|null>
 */
class HourMinute implements CastsAttributes
{
    private const DATABASE_FORMAT = 'H:i:s';

    private const HOUR_MINUTE_FORMAT = 'H:i';

    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : CarbonImmutable::createFromFormat(self::DATABASE_FORMAT, (string) $value)->format(self::HOUR_MINUTE_FORMAT);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
