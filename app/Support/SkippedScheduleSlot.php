<?php

namespace App\Support;

use App\Enums\BranchOpeningState;

/** Slot jadwal yang tidak akan terbit karena tidak berada di dalam jam buka cabang pada tanggal lokalnya [D-503]; dibentuk hanya oleh `PracticeScheduleSlots`. */
final readonly class SkippedScheduleSlot
{
    public function __construct(
        public ScheduleSlot $slot,
        public BranchOpeningState $openingState,
    ) {}

    /** Keadaan jam buka untuk catatan penerbitan: `closed`, `not_configured`, atau `outside` (buka, tetapi slot di luar jam buka). */
    public function reason(): string
    {
        return $this->openingState === BranchOpeningState::Open ? 'outside' : $this->openingState->value;
    }
}
