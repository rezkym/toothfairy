<?php

namespace App\Support;

use App\Enums\SessionAttentionReason;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\PracticeSchedule;
use App\Models\ScheduleException;

/**
 * Satu-satunya tempat sesi berpasien dinilai "masih perlu ditangani" (domains/03-schedule-sessions/spec.md §Perubahan pola jadwal mingguan;
 * D-670, D-672). Jalur yang memasang penanda dan jalur yang mengosongkannya (`ReconcileAffectedSessions`, `SaveSession`) memakai penilaian
 * yang sama, bukan aturan kedua. Tiga penilaian: (1) di luar jam buka cabang pada tanggal lokalnya, (2) tanggal lokalnya punya pengecualian
 * dokter (hanya sesi hasil jadwal), (3) jadwalnya nonaktif atau slot terbitnya tidak ada lagi di pola sekarang (hanya sesi hasil jadwal).
 */
class SessionAttentionAssessment
{
    public function __construct(private readonly BranchOpeningHours $branchOpeningHours) {}

    /** Penilaian 1. `$branch` wajib sudah memuat relasi `openingHours` dan `openingExceptions` (tanpa query). */
    public function isOutsideOpeningHours(AppointmentSession $session, Branch $branch): bool
    {
        $start = ClinicClock::toBranchTimezone($session->starts_at, $branch->timezone);
        $end = ClinicClock::toBranchTimezone($session->ends_at, $branch->timezone);

        return ! $this->branchOpeningHours->forLoadedDate($branch, $start)->contains($start->format('H:i'), $end->format('H:i'));
    }

    /**
     * Penilaian 2. Pengecualian dokter hanya membatalkan atau menandai sesi hasil jadwal, bukan sesi manual [D-690].
     *
     * @param  list<string>  $exceptionDates  tanggal (`Y-m-d`) pengecualian dokter sesi itu di cabang itu
     */
    public function isOnDoctorExceptionDate(AppointmentSession $session, Branch $branch, array $exceptionDates): bool
    {
        return $session->practice_schedule_id !== null
            && in_array(ClinicClock::toBranchTimezone($session->starts_at, $branch->timezone)->toDateString(), $exceptionDates, true);
    }

    /** Penilaian 3, bagian pola: slot terbit sesi tidak dihasilkan lagi oleh pola jadwal sekarang [D-681]. `$schedule->branch` wajib memuat jam buka. */
    public function hasLostIssuedSlot(PracticeSchedule $schedule, AppointmentSession $session): bool
    {
        return ! PracticeScheduleSlots::stillHasIssuedSlot($schedule, $session);
    }

    /** Penilaian 3 utuh: jadwal nonaktif, atau slot terbitnya hilang dari pola. */
    public function scheduleReason(PracticeSchedule $schedule, AppointmentSession $session): ?SessionAttentionReason
    {
        if (! $schedule->is_active) {
            return SessionAttentionReason::ScheduleDeactivated;
        }

        return $this->hasLostIssuedSlot($schedule, $session) ? SessionAttentionReason::PatternChanged : null;
    }

    /**
     * Alasan sesi bertanda yang berlaku sekarang, atau null bila sudah beres. Alasan yang tersimpan dipertahankan selama masih berlaku;
     * bila tidak, diambil yang pertama berlaku menurut urutan 1 luar jam buka, 2 pengecualian dokter, 3 jadwal [D-672].
     *
     * @param  list<string>  $exceptionDates  tanggal pengecualian dokter sesi itu di cabang itu
     */
    public function currentReason(AppointmentSession $session, Branch $branch, ?PracticeSchedule $schedule, array $exceptionDates): ?SessionAttentionReason
    {
        $applicable = array_values(array_filter([
            $this->isOutsideOpeningHours($session, $branch) ? SessionAttentionReason::OutsideOpeningHours : null,
            $this->isOnDoctorExceptionDate($session, $branch, $exceptionDates) ? SessionAttentionReason::DoctorException : null,
            $schedule === null ? null : $this->scheduleReason($schedule, $session),
        ]));

        return in_array($session->attention_reason, $applicable, true) ? $session->attention_reason : ($applicable[0] ?? null);
    }

    /**
     * Sesi yang digeser petugas: penilaian 1 pasti lolos (geser ke luar jam buka ditolak) dan penilaian 3 tidak dipakai (geser adalah
     * keputusan petugas), jadi hanya penilaian 2 yang tersisa [D-671]. Satu query, hanya untuk sesi hasil jadwal. `$session->branch` wajib terpasang.
     */
    public function reasonAfterShift(AppointmentSession $session): ?SessionAttentionReason
    {
        if ($session->practice_schedule_id === null) {
            return null;
        }

        $date = ClinicClock::toBranchTimezone($session->starts_at, $session->branch->timezone)->toDateString();
        $hasException = ScheduleException::query()->where('doctor_id', $session->doctor_id)->where('branch_id', $session->branch_id)
            ->where('date', $date)->exists();

        return $hasException ? SessionAttentionReason::DoctorException : null;
    }
}
