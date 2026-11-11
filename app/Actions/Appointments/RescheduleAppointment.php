<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\User;
use App\Notifications\AppointmentRescheduled;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RescheduleAppointment
{
    public function __construct(
        private readonly CreateOnlineAppointment $createOnlineAppointment,
        private readonly CreateStaffAppointment $createStaffAppointment,
        private readonly RecordAppointmentEvent $recordAppointmentEvent,
    ) {}

    /** Mengembalikan booking pengganti; booking lama hanya dibatalkan langsung pada jalur petugas [D-131]. */
    public function handle(Appointment $appointment, User $actor, AppointmentSession $target, bool $byStaff): Appointment
    {
        return DB::transaction(function () use ($appointment, $actor, $target, $byStaff): Appointment {
            // Schema §5.1: kedua sesi dikunci dalam satu SELECT urut id agar tidak deadlock.
            $sessions = AppointmentSession::query()->with(['doctor', 'branch'])
                ->whereKey([$appointment->appointment_session_id, $target->id])->orderBy('id')->lockForUpdate()->get();
            $originalSession = $sessions->findOrFail($appointment->appointment_session_id);
            $original = Appointment::query()->with('patient.accountUser')->findOrFail($appointment->id);
            $original->setRelation('session', $originalSession);
            Gate::forUser($actor)->authorize($byStaff ? 'rescheduleForStaff' : 'reschedule', $original);
            $byStaff ? $this->ensureStaffMayMove($original) : $this->ensureSelfRescheduleAllowed($original);
            if (Appointment::query()->where('rescheduled_from_appointment_id', $original->id)->where('status', AppointmentStatus::PendingApproval)->exists()) {
                throw ValidationException::withMessages(['status' => trans('appointments.reschedule_pending')]);
            }

            $targetSession = $sessions->findOrFail($target->id);
            $replacement = $byStaff
                ? $this->createStaffAppointment->handle($actor, $original->patient, $targetSession)
                : $this->createOnlineAppointment->handle($actor, $original->patient, $targetSession);
            $replacement->update(['rescheduled_from_appointment_id' => $original->id]);

            if ($byStaff) {
                $this->replaceOriginal($original, $replacement, $actor, $originalSession, 'staff_override');
            } else {
                $this->recordAudit($original, $original->status, $replacement, $actor, 'self_request');
            }

            return $replacement;
        });
    }

    /**
     * Membatalkan booking lama karena pengganti sudah berlaku [glossary §5.1]. Pemanggil wajib sudah
     * mengunci kedua sesi di transaksi yang sama (handle petugas dan ApproveAppointment).
     */
    public function replaceOriginal(Appointment $original, Appointment $replacement, User $actor, AppointmentSession $originalSession, string $method): void
    {
        $original->status->ensureCanTransitionTo(AppointmentStatus::Cancelled);
        $from = $original->status;
        $reason = trans('appointments.reschedule_cancellation_reason', ['reference_number' => $replacement->reference_number]);
        $original->update([
            'status' => AppointmentStatus::Cancelled, 'cancelled_at' => now('UTC'),
            'cancelled_by_user_id' => $actor->id, 'cancellation_reason' => $reason,
        ]);
        $this->recordAppointmentEvent->statusChanged($original, from: $from, actor: $actor, reason: $reason);
        $originalSession->increment('queue_version');
        $this->recordAudit($original, $from, $replacement, $actor, $method);

        $replacement->load('patient.accountUser');
        $accountUser = $replacement->patient->accountUser;
        if ($accountUser !== null) {
            $notification = new AppointmentRescheduled($replacement, $original);
            // D-103/131: payload dan penerima dibekukan sebelum commit transaksi terluar.
            DB::afterCommit(fn () => $accountUser->notify($notification));
        }
    }

    private function ensureSelfRescheduleAllowed(Appointment $appointment): void
    {
        if ($appointment->status !== AppointmentStatus::Registered) {
            throw ValidationException::withMessages(['status' => trans('appointments.reschedule_status')]);
        }

        // OQ-05 masih terbuka: aturan sementara DL-45 memakai cutoff pembatalan mandiri.
        $minutes = (int) config('clinic.self_cancellation_cutoff_minutes');
        if (now('UTC')->greaterThan($appointment->session->starts_at->subMinutes($minutes))) {
            throw ValidationException::withMessages(['status' => trans('appointments.reschedule_cutoff', ['minutes' => $minutes])]);
        }
    }

    private function ensureStaffMayMove(Appointment $appointment): void
    {
        if (! in_array($appointment->status, [AppointmentStatus::Registered, AppointmentStatus::Late], true)) {
            throw ValidationException::withMessages(['status' => trans('appointments.reschedule_status_staff')]);
        }
    }

    private function recordAudit(Appointment $original, AppointmentStatus $originalStatus, Appointment $replacement, User $actor, string $method): void
    {
        activity('appointments')->causedBy($actor)->performedOn($replacement)->withProperties([
            'source' => $replacement->source->value,
            'before' => ['appointment_id' => $original->id, 'appointment_session_id' => $original->appointment_session_id, 'status' => $originalStatus->value],
            'after' => ['appointment_id' => $replacement->id, 'appointment_session_id' => $replacement->appointment_session_id, 'status' => $replacement->status->value],
            'method' => $method,
        ])->log('reschedule_appointment');
    }
}
