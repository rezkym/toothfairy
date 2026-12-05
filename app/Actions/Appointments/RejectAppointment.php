<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\User;
use App\Notifications\AppointmentRejected;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class RejectAppointment
{
    public function __construct(private readonly RecordAppointmentEvent $recordAppointmentEvent) {}

    public function handle(Appointment $appointment, User $actor, string $reason): Appointment
    {
        return DB::transaction(function () use ($appointment, $actor, $reason): Appointment {
            $session = AppointmentSession::query()->with(['doctor', 'branch'])
                ->lockForUpdate()->findOrFail($appointment->appointment_session_id);
            $currentAppointment = Appointment::query()->findOrFail($appointment->id);
            $currentAppointment->setRelation('session', $session);
            Gate::forUser($actor)->authorize('reject', $currentAppointment);
            $currentAppointment->status->ensureCanTransitionTo(AppointmentStatus::Rejected);
            Validator::make(['rejection_reason' => $reason], ['rejection_reason' => ['required', 'string', 'max:255']])->validate();

            $currentAppointment->update(['status' => AppointmentStatus::Rejected, 'rejection_reason' => $reason]);
            $this->recordAppointmentEvent->statusChanged($currentAppointment, from: AppointmentStatus::PendingApproval, actor: $actor, reason: $reason);
            $session->increment('queue_version');

            $currentAppointment->load('patient.accountUser');
            $accountUser = $currentAppointment->patient->accountUser;
            if ($accountUser !== null) {
                $notification = new AppointmentRejected($currentAppointment);
                DB::afterCommit(fn () => $accountUser->notify($notification));
            }

            return $currentAppointment;
        });
    }
}
