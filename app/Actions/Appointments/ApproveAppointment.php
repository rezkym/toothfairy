<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\User;
use App\Notifications\AppointmentApproved;
use App\Support\ClinicClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ApproveAppointment
{
    public function __construct(private readonly RecordAppointmentEvent $recordAppointmentEvent) {}

    public function handle(Appointment $appointment, User $approver): Appointment
    {
        return DB::transaction(function () use ($appointment, $approver): Appointment {
            $session = AppointmentSession::query()->with(['doctor', 'branch'])
                ->lockForUpdate()->findOrFail($appointment->appointment_session_id);
            $currentAppointment = Appointment::query()->findOrFail($appointment->id);
            $currentAppointment->setRelation('session', $session);
            Gate::forUser($approver)->authorize('approve', $currentAppointment);
            $currentAppointment->status->ensureCanTransitionTo(AppointmentStatus::Registered);

            if ($session->state !== SessionState::Open || ClinicClock::isSessionFinished($session->ends_at)) {
                throw ValidationException::withMessages(['appointment_session_id' => __('appointments.session_closed')]);
            }

            $nextQueueNumber = (int) $session->appointments()->max('queue_number') + 1;
            $currentAppointment->update([
                'status' => AppointmentStatus::Registered,
                'approved_by_user_id' => $approver->id,
                'approved_at' => now(),
                'queue_number' => $nextQueueNumber,
                'sort_order' => $nextQueueNumber,
            ]);
            $this->recordAppointmentEvent->statusChanged($currentAppointment, from: AppointmentStatus::PendingApproval, actor: $approver);
            $session->increment('queue_version');

            $currentAppointment->load('patient.accountUser');
            $accountUser = $currentAppointment->patient->accountUser;
            if ($accountUser !== null) {
                $notification = new AppointmentApproved($currentAppointment);
                // D-103/120: pengiriman menunggu commit transaksi aplikasi terluar.
                DB::afterCommit(fn () => $accountUser->notify($notification));
            }

            return $currentAppointment;
        });
    }
}
