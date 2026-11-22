<?php

namespace App\Support;

use App\Enums\Dentition;
use App\Models\Visit;
use Carbon\CarbonImmutable;

class DentitionSuggestion
{
    private const MIXED_FROM_AGE = 6;

    private const PERMANENT_FROM_AGE = 13;

    /** @return array{suggested: string|null, age_years: int|null} */
    public static function forVisit(Visit $visit): array
    {
        $birth = $visit->patient->birth_date;
        if ($birth === null) {
            return ['suggested' => null, 'age_years' => null];
        }

        // D-253: umur kalender saat kunjungan di zona cabang, tanpa pengaruh jam lahir.
        $localDate = CarbonImmutable::instance($visit->started_at)->setTimezone($visit->branch->timezone)->toDateString();
        $visitDate = CarbonImmutable::parse($localDate, 'UTC');
        $birthDate = CarbonImmutable::parse($birth->toDateString(), 'UTC');
        $age = (int) $birthDate->diffInYears($visitDate);

        $dentition = match (true) {
            $age < self::MIXED_FROM_AGE => Dentition::Primary,
            $age < self::PERMANENT_FROM_AGE => Dentition::Mixed,
            default => Dentition::Permanent,
        };

        return ['suggested' => $dentition->value, 'age_years' => $age];
    }
}
