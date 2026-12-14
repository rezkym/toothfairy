<?php

namespace App\Actions\Queue;

use App\Actions\Appointments\RecordAppointmentEvent;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CheckInAppointment
{
    public function __construct(
        private readonly RecordAppointmentEvent $recordAppointmentEvent,
        private readonly EnsureSessionAllowsQueueAction $ensureSessionAllowsQueueAction,
    ) {}

    public function handle(Appointment $appointment, User $actor): Appointment
    {
        return DB::transaction(function () use ($appointment, $actor): Appointment {
            $session = AppointmentSession::query()->with(['doctor', 'branch'])
                ->lockForUpdate()->findOrFail($appointment->appointment_session_id);
            $currentAppointment = Appointment::query()->findOrFail($appointment->id);
            $currentAppointment->setRelation('session', $session);
            Gate::forUser($actor)->authorize('checkIn', $currentAppointment);
            $this->ensureSessionAllowsQueueAction->ensureNotCancelled($session);
            $currentAppointment->status->ensureCanTransitionTo(AppointmentStatus::Waiting);
            $this->ensureCheckInSource($currentAppointment->status);
            $this->ensureSessionAllowsQueueAction->ensureOnSessionDay($session);

            $from = $currentAppointment->status;
            $currentAppointment->update(['status' => AppointmentStatus::Waiting, 'checked_in_at' => now('UTC')]);
            $this->recordAppointmentEvent->statusChanged($currentAppointment, from: $from, actor: $actor);
            $session->increment('queue_version');

            return $currentAppointment;
        });
    }

    /** D-147: no_show -> waiting hanya lewat RestoreAppointmentToQueue (domains/05-queue/spec.md §5), bukan check-in; pesan sama D-48. */
    private function ensureCheckInSource(AppointmentStatus $from): void
    {
        if (! in_array($from, [AppointmentStatus::Registered, AppointmentStatus::Late], true)) {
            throw ValidationException::withMessages(['status' => sprintf(
                'Status pendaftaran tidak dapat diubah dari "%s" ke "%s".', $from->label(), AppointmentStatus::Waiting->label(),
            )]);
        }
    }
}
