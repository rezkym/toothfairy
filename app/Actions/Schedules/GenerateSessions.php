<?php

namespace App\Actions\Schedules;

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\PracticeSchedule;
use App\Support\ClinicClock;
use App\Support\DoctorStoredSessions;
use App\Support\OccupiedTimes;
use App\Support\PracticeScheduleSlots;
use App\Support\ScheduleSlot;
use App\Support\SkippedScheduleSlot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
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
        // Id cabang dibaca sebelum transaksi, agar kunci cabang dapat diambil tepat sesudah kunci dokter [D-680].
        $branchIdsByDoctor = PracticeSchedule::query()->issuable()->select('doctor_id', 'branch_id')->distinct()->orderBy('doctor_id')->orderBy('branch_id')
            ->get()->groupBy('doctor_id')->map(fn (Collection $rows): array => $rows->pluck('branch_id')->map(fn (mixed $id): int => (int) $id)->all());
        foreach ($branchIdsByDoctor as $doctorId => $branchIds) {
            $createdCount += DB::transaction(fn (): int => $this->generateForDoctor((int) $doctorId, $branchIds, $now));
        }

        return $createdCount;
    }

    /**
     * Urutan kunci dokter → cabang → jadwal dan sesi [D-680]. Kunci bersama cabang membuat Action jam buka (yang mengunci `branches`)
     * diserialkan dengan penerbitan. Jadwal dan sesi dibaca sesudah kunci dokter, agar simpanan petugas yang di-commit selama menunggu ikut dihitung.
     *
     * @param  list<int>  $branchIds  cabang jadwal dokter ini, urut id
     */
    private function generateForDoctor(int $doctorId, array $branchIds, CarbonImmutable $now): int
    {
        Doctor::query()->whereKey($doctorId)->lockForUpdate()->firstOrFail();
        $lockedBranchIds = Branch::query()->whereIn('id', $branchIds)->orderBy('id')->sharedLock()->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        [$schedules, $postponed] = PracticeSchedule::query()->issuable()->where('doctor_id', $doctorId)->withSlotData()->orderBy('id')->get()
            ->partition(fn (PracticeSchedule $schedule): bool => in_array($schedule->branch_id, $lockedBranchIds, true));
        $this->logPostponedSchedules($postponed);
        $stored = DoctorStoredSessions::forDoctor($doctorId, $now);
        $occupied = $stored->activeIntervals();
        $createdCount = 0;

        foreach ($schedules as $schedule) {
            $occupiedTimes = new OccupiedTimes($occupied);
            [$accepted, $skipped] = [[], []];
            [$slots, $outsideOpeningHours] = PracticeScheduleSlots::untilHorizonWithSkipped($schedule);
            foreach ($slots as $slot) {
                if ($stored->hasIssued($slot)) {
                    continue;
                }
                $slot->overlaps($occupiedTimes) ? $skipped[] = $slot : $accepted[] = $slot;
            }

            $this->insertSessions($schedule, $accepted, $now);
            $createdCount += count($accepted);
            $this->logSkippedSlots($schedule, $skipped);
            $this->logOutsideOpeningHours($schedule, array_values(array_filter($outsideOpeningHours, fn (SkippedScheduleSlot $skippedSlot): bool => ! $stored->hasIssued($skippedSlot->slot))));
            array_push($occupied, ...array_map(fn (ScheduleSlot $slot): array => $slot->interval(), $accepted));
        }

        return $createdCount;
    }

    /** @param Collection<int, PracticeSchedule> $schedules jadwal di cabang yang baru muncul sesudah id cabang dibaca; terbit pada penerbitan berikutnya */
    private function logPostponedSchedules(Collection $schedules): void
    {
        foreach ($schedules as $schedule) {
            Log::warning('Jadwal dilewati sementara karena cabangnya baru muncul saat penerbitan berjalan.', [
                'practice_schedule_id' => $schedule->id, 'doctor_id' => $schedule->doctor_id, 'branch_id' => $schedule->branch_id,
            ]);
        }
    }

    /** @param list<ScheduleSlot> $slots */
    private function insertSessions(PracticeSchedule $schedule, array $slots, CarbonImmutable $now): void
    {
        foreach (array_chunk($slots, self::INSERT_CHUNK_SIZE) as $chunk) {
            AppointmentSession::query()->insert(
                array_map(fn (ScheduleSlot $slot): array => $this->sessionAttributes($schedule, $slot, $now), $chunk),
            );
        }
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

    /**
     * Satu baris per jadwal per penerbitan [D-503]: jumlah slot yang dilewati, tanggal pertama, dan jumlah per keadaan jam buka
     * (`closed`, `outside`, `not_configured`); tanpa data pasien.
     *
     * @param  list<SkippedScheduleSlot>  $skipped  urut jam mulai
     */
    private function logOutsideOpeningHours(PracticeSchedule $schedule, array $skipped): void
    {
        if ($skipped === []) {
            return;
        }

        Log::warning('Slot jadwal tidak diterbitkan karena berada di luar jam buka cabang.', [
            'practice_schedule_id' => $schedule->id,
            'doctor_id' => $schedule->doctor_id,
            'branch_id' => $schedule->branch_id,
            'skipped_slots' => count($skipped),
            'first_date' => ClinicClock::toBranchTimezone($skipped[0]->slot->startsAt, $schedule->branch->timezone)->toDateString(),
            'reasons' => array_count_values(array_map(fn (SkippedScheduleSlot $skippedSlot): string => $skippedSlot->reason(), $skipped)),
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
            'issued_starts_at' => $slot->startsAt->toDateTimeString(),
            'issued_ends_at' => $slot->endsAt->toDateTimeString(),
            'capacity' => $schedule->default_capacity,
            'state' => SessionState::Open->value,
            'queue_version' => 0,
            'current_appointment_id' => null,
            'created_at' => $now->toDateTimeString(),
            'updated_at' => $now->toDateTimeString(),
        ];
    }
}
