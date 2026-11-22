<?php

namespace App\Support;

use App\Enums\PeriodontalSite;
use App\Models\PeriodontalMeasurement;

/**
 * @phpstan-type SiteData array{
 *     site: string, probing_depth_mm: int|null, recession_mm: int|null, bleeding: bool, plaque: bool, pus: bool, tartar: bool
 * }
 */
class PeriodontalMeasurements
{
    public const PROBING_DEPTH_MIN = 0;

    public const PROBING_DEPTH_MAX = 12;

    /** Nilai simpan untuk pilihan “>12 mm”. */
    public const PROBING_DEPTH_OVER = self::PROBING_DEPTH_MAX + 1;

    public const RECESSION_MIN = -5;

    public const RECESSION_MAX = 12;

    /**
     * @param  array<int, array<string, mixed>>  $sites
     * @return list<SiteData>
     */
    public static function canonical(array $sites): array
    {
        $siteOrder = array_flip(array_column(PeriodontalSite::cases(), 'value'));
        $rows = array_map(static fn (array $site): array => [
            'site' => (string) $site['site'],
            'probing_depth_mm' => self::nullableInt($site['probing_depth_mm'] ?? null),
            'recession_mm' => self::nullableInt($site['recession_mm'] ?? null),
            'bleeding' => (bool) ($site['bleeding'] ?? false),
            'plaque' => (bool) ($site['plaque'] ?? false),
            'pus' => (bool) ($site['pus'] ?? false),
            'tartar' => (bool) ($site['tartar'] ?? false),
        ], $sites);

        usort($rows, static fn (array $first, array $second): int => $siteOrder[$first['site']] <=> $siteOrder[$second['site']]);

        return $rows;
    }

    /** @return SiteData */
    public static function siteData(PeriodontalMeasurement $measurement): array
    {
        return [
            'site' => $measurement->site->value,
            'probing_depth_mm' => $measurement->probing_depth_mm,
            'recession_mm' => $measurement->recession_mm,
            'bleeding' => $measurement->bleeding,
            'plaque' => $measurement->plaque,
            'pus' => $measurement->pus,
            'tartar' => $measurement->tartar,
        ];
    }

    private static function nullableInt(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }
}
