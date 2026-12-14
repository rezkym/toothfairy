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

class StartAppointmentService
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
            Gate::forUser($actor)->authorize('startService', $currentAppointment);
            $this->ensureSessionAllowsQueueAction->ensureNotCancelled($session);
            $currentAppointment->status->ensureCanTransitionTo(AppointmentStatus::InService);
            $this->ensureSessionAllowsQueueAction->ensureOnSessionDay($session);
            $this->ensureNobodyInService($session);

            $currentAppointment->update(['status' => AppointmentStatus::InService]);
            $currentAppointment->visit()->create([
                'patient_id' => $currentAppointment->patient_id,
                'doctor_id' => $session->doctor_id,
                'branch_id' => $session->branch_id,
                'started_at' => now('UTC'),
            ]);
            $session->current_appointment_id = $currentAppointment->id;
            $session->queue_version++;
            $session->save();
            $this->recordAppointmentEvent->statusChanged($currentAppointment, from: AppointmentStatus::Waiting, actor: $actor);

            return $currentAppointment;
        });
    }

    /** DL-36, D-147: dicek dari status appointment pada sesi terkunci, bukan hanya pointer. */
    private function ensureNobodyInService(AppointmentSession $session): void
    {
        $serving = $session->appointments()->where('status', AppointmentStatus::InService)->orderBy('id')->first();
        if ($serving !== null) {
            throw ValidationException::withMessages([
                'status' => trans('queue.another_in_service', ['number' => $serving->queue_number]),
            ]);
        }
    }
}
