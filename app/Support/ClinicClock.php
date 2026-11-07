<?php

namespace App\Support;

use Carbon\CarbonImmutable;

class ClinicClock
{
    public static function toBranchTimezone(CarbonImmutable $utc, string $timezone): CarbonImmutable
    {
        return $utc->setTimezone($timezone);
    }

    public static function toUtc(CarbonImmutable $local): CarbonImmutable
    {
        return $local->setTimezone('UTC');
    }

    public static function isSessionRunning(CarbonImmutable $startsAt, CarbonImmutable $endsAt): bool
    {
        $now = now('UTC');

        return $now->greaterThanOrEqualTo(self::toUtc($startsAt))
            && $now->lessThan(self::toUtc($endsAt));
    }

    public static function isSessionFinished(CarbonImmutable $endsAt): bool
    {
        return now('UTC')->greaterThanOrEqualTo(self::toUtc($endsAt));
    }
}
