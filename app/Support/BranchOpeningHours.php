<?php

namespace App\Support;

use App\Enums\BranchOpeningState;
use App\Models\Branch;
use App\Models\BranchOpeningException;
use App\Models\BranchOpeningHour;
use Carbon\CarbonImmutable;

/**
 * Pembaca jam buka cabang untuk aturan sesi [D-515, D-618; domains/02-access-organization/spec-aturan-operasional.md §4.14]. Pengecualian
 * tanggal mengalahkan jam mingguan; cabang tanpa baris mingguan sama sekali "belum diatur" walau punya pengecualian. Tanpa cache.
 */
class BranchOpeningHours
{
    /** @param CarbonImmutable|string $date tanggal lokal cabang (`Y-m-d` atau objek tanggal) */
    public function forDate(Branch $branch, CarbonImmutable|string $date): BranchOpening
    {
        $day = $date instanceof CarbonImmutable ? $date->toDateString() : $date;
        $weekly = BranchOpeningHour::query()->where('branch_id', $branch->id)->get();

        if ($weekly->isEmpty()) {
            return new BranchOpening(BranchOpeningState::NotConfigured);
        }

        $exception = BranchOpeningException::query()->where('branch_id', $branch->id)->where('date', $day)->first();
        if ($exception !== null) {
            return $exception->is_closed
                ? new BranchOpening(BranchOpeningState::Closed)
                : $this->open($branch, $day, (string) $exception->opens_at, (string) $exception->closes_at);
        }

        $hour = $weekly->firstWhere('day_of_week', CarbonImmutable::parse($day, $branch->timezone)->dayOfWeekIso);

        return $hour === null ? new BranchOpening(BranchOpeningState::Closed) : $this->open($branch, $day, $hour->opens_at, $hour->closes_at);
    }

    private function open(Branch $branch, string $day, string $opensAt, string $closesAt): BranchOpening
    {
        return new BranchOpening(
            BranchOpeningState::Open,
            $opensAt,
            $closesAt,
            ClinicClock::toUtc(CarbonImmutable::parse("{$day} {$opensAt}", $branch->timezone)),
            ClinicClock::toUtc(CarbonImmutable::parse("{$day} {$closesAt}", $branch->timezone)),
        );
    }
}
