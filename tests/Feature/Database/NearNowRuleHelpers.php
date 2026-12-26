<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Support\BranchOpeningHours;
use Carbon\CarbonImmutable;

/** @return list<string> */
function nearNowViolations(): array
{
    $errors = [];
    $hours = app(BranchOpeningHours::class);
    $weekly = [];
    $activePairs = DoctorBranch::where('is_active', true)->get()->groupBy('doctor_id');
    foreach (PracticeSchedule::query()->with(['branch', 'doctor'])->where('is_active', true)->get() as $schedule) {
        if (! $schedule->doctor->is_active || ! $schedule->branch->is_active
            || ! $activePairs->get($schedule->doctor_id)?->contains('branch_id', $schedule->branch_id)) {
            continue;
        }

        // Pekan acuan tetap. Salinan pekan tetangga menangkap pergeseran hari di batas zona.
        $day = CarbonImmutable::parse('2026-11-16', $schedule->branch->timezone)->addDays($schedule->day_of_week - 1);
        $start = $day->setTimeFromTimeString($schedule->start_time);
        $end = $day->setTimeFromTimeString($schedule->end_time);
        foreach ($weekly[$schedule->doctor_id] ?? [] as [$from, $until]) {
            if ($start < $until && $from < $end) {
                $errors[] = "bentrok jadwal dokter {$schedule->doctor_id}";
            }
        }
        foreach ([-1, 0, 1] as $week) {
            $weekly[$schedule->doctor_id][] = [$start->addWeeks($week), $end->addWeeks($week)];
        }
        if (! $hours->weeklyForDay($schedule->branch, $schedule->day_of_week)->contains($schedule->start_time, $schedule->end_time)) {
            $errors[] = "jadwal {$schedule->id}";
        }
    }

    $byDoctor = [];
    $byPatient = [];
    $serving = [];
    $overlaps = fn (AppointmentSession $a, AppointmentSession $b): bool => $a->starts_at < $b->ends_at && $b->starts_at < $a->ends_at;
    foreach (AppointmentSession::query()->with('branch')->where('state', '!=', SessionState::Cancelled)->orderBy('id')->get() as $session) {
        if (! $session->hasActivePractice()) {
            $errors[] = "sesi {$session->id} tanpa pasangan aktif";
        }
        $start = $session->starts_at->toImmutable()->setTimezone($session->branch->timezone);
        $end = $session->ends_at->toImmutable()->setTimezone($session->branch->timezone);
        if (! $start->isSameDay($end) || ! $hours->forDate($session->branch, $start)->contains($start->format('H:i'), $end->format('H:i'))) {
            $errors[] = "sesi {$session->id}";
        }
        foreach ($byDoctor[$session->doctor_id] ?? [] as $other) {
            if ($overlaps($session, $other)) {
                $errors[] = "bentrok dokter {$session->doctor_id}";
            }
        }
        $byDoctor[$session->doctor_id][] = $session;
    }

    foreach (Appointment::query()->with('session')->whereIn('status', AppointmentStatus::overlapBlockingValues())->get() as $booking) {
        foreach ($byPatient[$booking->patient_id] ?? [] as $other) {
            if ($overlaps($booking->session, $other)) {
                $errors[] = "bentrok pasien {$booking->patient_id}";
            }
        }
        $byPatient[$booking->patient_id][] = $booking->session;
        if ($booking->status !== AppointmentStatus::InService) {
            continue;
        }
        foreach (["dokter {$booking->session->doctor_id}", "pasien {$booking->patient_id}"] as $key) {
            if (isset($serving[$key])) {
                $errors[] = "pemeriksaan ganda {$key}";
            }
            $serving[$key] = true;
        }
    }

    return $errors;
}
