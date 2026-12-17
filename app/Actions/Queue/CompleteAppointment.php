<?php

namespace App\Actions\Queue;

use App\Actions\Appointments\RecordAppointmentEvent;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CompleteAppointment
{
    public function __construct(
        private readonly RecordAppointmentEvent $recordAppointmentEvent,
        private readonly EnsureSessionAllowsQueueAction $ensureSessionAllowsQueueAction,
        private readonly EndServedSessionDelay $endServedSessionDelay,
    ) {}

    public function handle(Appointment $appointment, User $actor): Appointment
    {
        return DB::transaction(function () use ($appointment, $actor): Appointment {
            $session = AppointmentSession::query()->with(['doctor', 'branch'])
                ->lockForUpdate()->findOrFail($appointment->appointment_session_id);
            $currentAppointment = Appointment::query()->findOrFail($appointment->id);
            $currentAppointment->setRelation('session', $session);
            Gate::forUser($actor)->authorize('complete', $currentAppointment);
            $this->ensureSessionAllowsQueueAction->ensureNotCancelled($session);
            $currentAppointment->status->ensureCanTransitionTo(AppointmentStatus::Completed);
            // D-147: visit wajib ada sejak panggil; data tidak konsisten digagalkan, bukan dibuat ulang.
            $visit = $currentAppointment->visit()->firstOrFail();

            $currentAppointment->update(['status' => AppointmentStatus::Completed]);
            $visit->update(['finished_at' => now('UTC')]);
            $this->endServedSessionDelay->handle($session);
            if ($session->current_appointment_id === $currentAppointment->id) {
                $session->current_appointment_id = null;
            }
            $session->queue_version++;
            $session->save();
            $this->recordAppointmentEvent->statusChanged($currentAppointment, from: AppointmentStatus::InService, actor: $actor);

            return $currentAppointment;
        });
    }
}
