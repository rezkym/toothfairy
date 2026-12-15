<?php

namespace App\Actions\Schedules;

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Doctor;
use App\Models\PracticeSchedule;
use App\Support\ClinicClock;
use App\Support\DoctorStoredSessions;
use App\Support\OccupiedTimes;
use App\Support\PracticeScheduleSlots;
use App\Support\ScheduleSlot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GenerateSessions
{
    /** Batas baris per INSERT agar jumlah parameter tidak melewati batas MySQL. */
    private const int INSERT_CHUNK_SIZE = 500;

    public function handle(): int
    {
        $now = CarbonImmutable::now('UTC');
        $createdCount = 0;
        foreach (PracticeSchedule::query()->issuable()->distinct()->orderBy('doctor_id')->pluck('doctor_id') as $doctorId) {
            $createdCount += DB::transaction(fn (): int => $this->generateForDoctor((int) $doctorId, $now));
        }

        return $createdCount;
    }

    /** Jadwal dan sesi dibaca sesudah kunci dokter, agar simpanan petugas yang di-commit selama menunggu ikut dihitung. */
    private function generateForDoctor(int $doctorId, CarbonImmutable $now): int
    {
        Doctor::query()->whereKey($doctorId)->lockForUpdate()->firstOrFail();
        $schedules = PracticeSchedule::query()->issuable()->where('doctor_id', $doctorId)->with('branch.scheduleExceptions')->orderBy('id')->get();
        // Slot hari ini yang sudah lewat masih terbit, jadi sesi sejak awal hari lokal (paling jauh sehari) ikut dibandingkan.
        $stored = new DoctorStoredSessions($doctorId, $now->subDay());
        $occupied = $stored->activeIntervals();
        $createdCount = 0;

        foreach ($schedules as $schedule) {
            $occupiedTimes = new OccupiedTimes($occupied);
            [$accepted, $skipped] = [[], []];
            foreach (PracticeScheduleSlots::untilHorizon($schedule) as $slot) {
                if ($stored->hasIssued($slot)) {
                    continue;
                }
                $slot->overlaps($occupiedTimes) ? $skipped[] = $slot : $accepted[] = $slot;
            }

            $createdCount += $this->insertSessions($schedule, $accepted, $now);
            $this->logSkippedSlots($schedule, $skipped);
            array_push($occupied, ...array_map(fn (ScheduleSlot $slot): array => $slot->interval(), $accepted));
        }

        return $createdCount;
    }

    /** @param list<ScheduleSlot> $slots */
    private function insertSessions(PracticeSchedule $schedule, array $slots, CarbonImmutable $now): int
    {
        $createdCount = 0;
        foreach (array_chunk($slots, self::INSERT_CHUNK_SIZE) as $chunk) {
            $createdCount += AppointmentSession::query()->insertOrIgnore(
                array_map(fn (ScheduleSlot $slot): array => $this->sessionAttributes($schedule, $slot, $now), $chunk),
            );
        }

        return $createdCount;
    }

    /** @param list<ScheduleSlot> $slots urut jam mulai */
    private function logSkippedSlots(PracticeSchedule $schedule, array $slots): void
    {
        if ($slots === []) {
            return;
        }

        Log::warning('Slot jadwal tidak diterbitkan karena bertumpang tindih dengan sesi lain dokter.', [
            'practice_schedule_id' => $schedule->id,
            'doctor_id' => $schedule->doctor_id,
            'branch_id' => $schedule->branch_id,
            'skipped_slots' => count($slots),
            'first_date' => ClinicClock::toBranchTimezone($slots[0]->startsAt, $schedule->branch->timezone)->toDateString(),
        ]);
    }

    /** @return array<string, int|string|null> */
    private function sessionAttributes(PracticeSchedule $schedule, ScheduleSlot $slot, CarbonImmutable $now): array
    {
        return [
            'doctor_id' => $schedule->doctor_id,
            'branch_id' => $schedule->branch_id,
            'practice_schedule_id' => $schedule->id,
            'starts_at' => $slot->startsAt->toDateTimeString(),
            'ends_at' => $slot->endsAt->toDateTimeString(),
            'capacity' => $schedule->default_capacity,
            'state' => SessionState::Open->value,
            'queue_version' => 0,
            'current_appointment_id' => null,
            'created_at' => $now->toDateTimeString(),
            'updated_at' => $now->toDateTimeString(),
        ];
    }
}
