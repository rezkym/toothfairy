<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** Satu slot jadwal mingguan pada satu tanggal, jam UTC; dibentuk hanya oleh `PracticeScheduleSlots`. */
final readonly class ScheduleSlot
{
    public function __construct(
        public int $practiceScheduleId,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
    ) {}

    /** @return array{int, int} */
    public function interval(): array
    {
        return [$this->startsAt->getTimestamp(), $this->endsAt->getTimestamp()];
    }

    public function overlaps(OccupiedTimes $occupied): bool
    {
        return $occupied->overlaps(...$this->interval());
    }
}
