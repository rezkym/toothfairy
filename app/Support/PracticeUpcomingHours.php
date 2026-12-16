<?php

namespace App\Support;

use App\Models\PracticeSchedule;
use Carbon\CarbonImmutable;

/**
 * Jam yang masih akan datang di satu praktik (pasangan dokter dan cabang): sesi tersimpan yang tidak Dibatalkan dan belum selesai,
 * ditambah slot jadwal aktif yang masih akan terbit. Banyak praktik dibaca sekaligus dengan jumlah query tetap (domains/03-schedule-sessions/
 * spec.md §4 "Asisten dan sesi di dua cabang"). Pembanding irisannya `OccupiedTimes`.
 */
final class PracticeUpcomingHours
{
    public static function key(int $doctorId, int $branchId): string
    {
        return $doctorId.'|'.$branchId;
    }

    /**
     * @param  list<array{int, int}>  $practices  pasangan id dokter dan id cabang
     * @return array<string, list<array{int, int}>> jam mulai dan selesai (detik UTC) per `key()`
     */
    public function forPractices(array $practices): array
    {
        if ($practices === []) {
            return [];
        }

        $now = CarbonImmutable::now('UTC');
        $doctorIds = array_values(array_unique(array_column($practices, 0)));
        $stored = DoctorStoredSessions::forDoctors($doctorIds, $now);
        $schedules = PracticeSchedule::query()->issuable()->whereIn('doctor_id', $doctorIds)->with('branch.scheduleExceptions')->orderBy('id')->get();

        $hours = [];
        foreach ($practices as [$doctorId, $branchId]) {
            $key = self::key($doctorId, $branchId);
            $hours[$key] = array_values(array_filter(
                $stored[$doctorId]->activeIntervals(branchId: $branchId),
                fn (array $interval): bool => $interval[1] > $now->getTimestamp(),
            ));
            foreach ($schedules->where('doctor_id', $doctorId)->where('branch_id', $branchId) as $schedule) {
                foreach ($stored[$doctorId]->pendingSlots(PracticeScheduleSlots::untilHorizon($schedule)) as $slot) {
                    $hours[$key][] = $slot->interval();
                }
            }
        }

        return $hours;
    }
}
