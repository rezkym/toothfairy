<?php

namespace App\Actions\Schedules;

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\ScheduleException;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class GenerateSessions
{
    public function handle(): int
    {
        $now = CarbonImmutable::now('UTC');
        $schedules = PracticeSchedule::query()->with('branch.scheduleExceptions')
            ->where('is_active', true)
            ->whereHas('doctor', fn (Builder $doctor) => $doctor->where('is_active', true))
            ->whereHas('branch', fn (Builder $branch) => $branch->where('is_active', true))
            ->whereExists(DoctorBranch::query()->selectRaw('1')
                ->whereColumn('doctor_branches.doctor_id', 'practice_schedules.doctor_id')
                ->whereColumn('doctor_branches.branch_id', 'practice_schedules.branch_id')
                ->where('is_active', true))
            ->orderBy('id')->get();
        $createdCount = 0;

        foreach ($schedules as $schedule) {
            $createdCount += $this->generateForSchedule($schedule, $now);
        }

        return $createdCount;
    }

    private function generateForSchedule(PracticeSchedule $schedule, CarbonImmutable $now): int
    {
        $today = ClinicClock::toBranchTimezone($now, $schedule->branch->timezone)->startOfDay();
        $lastDate = $today->addMonthsNoOverflow(config('clinic.booking_horizon_months'));
        $exceptionDates = $schedule->branch->scheduleExceptions
            ->where('doctor_id', $schedule->doctor_id)
            ->map(fn (ScheduleException $exception): string => $exception->date->toDateString())->all();
        $createdCount = 0;

        for ($date = $today; $date->lessThanOrEqualTo($lastDate); $date = $date->addDay()) {
            if ($date->dayOfWeekIso !== $schedule->day_of_week || in_array($date->toDateString(), $exceptionDates, true)) {
                continue;
            }

            $createdCount += $this->generateForDate($schedule, $date, $now);
        }

        return $createdCount;
    }

    private function generateForDate(PracticeSchedule $schedule, CarbonImmutable $date, CarbonImmutable $now): int
    {
        $blockEnd = $date->setTimeFromTimeString($schedule->end_time);
        $sessions = [];

        for ($start = $date->setTimeFromTimeString($schedule->start_time); ; $start = $end) {
            $end = $start->addMinutes($schedule->session_duration_minutes);
            if ($end->greaterThan($blockEnd)) {
                break;
            }

            $sessions[] = $this->sessionAttributes($schedule, $start, $end, $now);
        }

        return AppointmentSession::query()->insertOrIgnore($sessions);
    }

    /** @return array<string, int|string|null> */
    private function sessionAttributes(PracticeSchedule $schedule, CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $now): array
    {
        return [
            'doctor_id' => $schedule->doctor_id,
            'branch_id' => $schedule->branch_id,
            'practice_schedule_id' => $schedule->id,
            'starts_at' => ClinicClock::toUtc($start)->toDateTimeString(),
            'ends_at' => ClinicClock::toUtc($end)->toDateTimeString(),
            'capacity' => $schedule->default_capacity,
            'state' => SessionState::Open->value,
            'queue_version' => 0,
            'current_appointment_id' => null,
            'created_at' => $now->toDateTimeString(),
            'updated_at' => $now->toDateTimeString(),
        ];
    }
}
