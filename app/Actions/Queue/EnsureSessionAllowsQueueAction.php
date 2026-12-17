<?php

namespace App\Actions\Queue;

use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Support\ClinicClock;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya tempat aturan "aksi antrean menurut sesi" (D-494, D-635; domains/05-queue/spec.md §Hari sesi dan sesi Dibatalkan,
 * §Sisa pasien setelah sesi lewat): semua aksi antrean ditolak pada sesi Dibatalkan; Check-in, Panggil, Pulihkan, dan Tandai Tidak Hadir
 * hanya pada hari sesi (`AppointmentSession::isOnSessionDay`), kecuali Tandai Tidak Hadir bagi pasien Terdaftar, Terlambat, atau
 * Menunggu yang tersisa setelah sesi lewat. Pemanggil mengunci sesi dan memeriksa Policy lebih dulu. Predikat `allows*` dipakai juga
 * oleh flag detail kalender (D-636) agar tombol dan server memakai aturan yang sama.
 */
class EnsureSessionAllowsQueueAction
{
    /** Status pasien tersisa setelah sesi lewat (D-536); dipakai juga sebagai saringan query kartu "perlu ditangani". */
    public const array REMAINING_STATUSES = [AppointmentStatus::Registered, AppointmentStatus::Late, AppointmentStatus::Waiting];

    public function allowsQueueActions(AppointmentSession $session): bool
    {
        return $session->state !== SessionState::Cancelled;
    }

    /** Check-in, Panggil, dan Pulihkan: sesi tidak Dibatalkan dan sekarang di dalam hari sesi. */
    public function allowsDayBoundAction(AppointmentSession $session): bool
    {
        return $this->allowsQueueActions($session) && $session->isOnSessionDay(now('UTC'));
    }

    /**
     * Pasien tersisa setelah sesi lewat (D-536, D-635, D-696): sesi tidak Dibatalkan dan sudah lewat, pasien masih Terdaftar, Terlambat,
     * atau Menunggu. Satu-satunya predikat yang dipakai penolakan Batalkan petugas, flag kalender dan halaman detail, dan kartu
     * "perlu ditangani" (versi query: `AppointmentSession::scopePassed` dengan `REMAINING_STATUSES`).
     */
    public function isRemainingAfterPassed(AppointmentSession $session, AppointmentStatus $status): bool
    {
        return $this->allowsQueueActions($session) && $session->hasPassed(now('UTC')) && in_array($status, self::REMAINING_STATUSES, true);
    }

    /** Tandai Tidak Hadir: di dalam hari sesi, atau pasien tersisa setelah sesi lewat. */
    public function allowsNoShow(AppointmentSession $session, AppointmentStatus $status): bool
    {
        return $this->allowsQueueActions($session)
            && ($session->isOnSessionDay(now('UTC')) || $this->isRemainingAfterPassed($session, $status));
    }

    /** @throws ValidationException */
    public function ensureNotCancelled(AppointmentSession $session): void
    {
        if (! $this->allowsQueueActions($session)) {
            throw ValidationException::withMessages(['status' => trans('queue.session_cancelled')]);
        }
    }

    /** @throws ValidationException */
    public function ensureOnSessionDay(AppointmentSession $session): void
    {
        if (! $session->isOnSessionDay(now('UTC'))) {
            throw $this->outsideSessionDay($session);
        }
    }

    /** @throws ValidationException */
    public function ensureNoShowAllowed(AppointmentSession $session, AppointmentStatus $status): void
    {
        if (! $this->allowsNoShow($session, $status)) {
            throw $this->outsideSessionDay($session);
        }
    }

    private function outsideSessionDay(AppointmentSession $session): ValidationException
    {
        $date = ClinicClock::sessionDate($session->starts_at, $session->branch->timezone);

        return ValidationException::withMessages(['status' => trans('queue.outside_session_day', ['date' => $date])]);
    }
}
