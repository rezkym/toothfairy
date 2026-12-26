<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\PracticeSchedule;
use App\Support\BranchOpeningHours;

/** @return list<string> */
function nearNowViolations(): array
{
    $errors = [];
    $hours = app(BranchOpeningHours::class);
    foreach (PracticeSchedule::query()->with('branch')->where('is_active', true)->get() as $schedule) {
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
