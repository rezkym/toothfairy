<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\User;
use App\Notifications\AppointmentCancelledByStaff;
use App\Support\ClinicClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CancelAppointment
{
    public function __construct(private readonly RecordAppointmentEvent $recordAppointmentEvent) {}

    /** @param array{cancellation_reason: ?string, by_staff: bool} $data */
    public function handle(Appointment $appointment, User $actor, array $data): Appointment
    {
        return DB::transaction(function () use ($appointment, $actor, $data): Appointment {
            $session = AppointmentSession::query()->with(['doctor', 'branch'])
                ->lockForUpdate()->findOrFail($appointment->appointment_session_id);
            $currentAppointment = Appointment::query()->with('patient.accountUser')->findOrFail($appointment->id);
            $currentAppointment->setRelation('session', $session);
            Gate::forUser($actor)->authorize($data['by_staff'] ? 'cancelForStaff' : 'cancel', $currentAppointment);
            $currentAppointment->status->ensureCanTransitionTo(AppointmentStatus::Cancelled);
            $reason = $data['by_staff'] ? $data['cancellation_reason'] : null;
            if ($data['by_staff']) {
                Validator::make(['cancellation_reason' => $reason], ['cancellation_reason' => ['required', 'string', 'max:255']])->validate();
            } else {
                $this->ensureSelfCancellationAllowed($currentAppointment);
            }

            $from = $currentAppointment->status;
            $currentAppointment->update([
                'status' => AppointmentStatus::Cancelled, 'cancelled_at' => now('UTC'),
                'cancelled_by_user_id' => $actor->id, 'cancellation_reason' => $reason,
            ]);
            $this->recordAppointmentEvent->statusChanged($currentAppointment, from: $from, actor: $actor, reason: $reason);
            $this->recordCancellationAudit($currentAppointment, $actor, $from, $data['by_staff']);
            $session->increment('queue_version');
            if ($data['by_staff']) {
                $this->notifyAccountUser($currentAppointment);
            }

            return $currentAppointment;
        });
    }

    private function ensureSelfCancellationAllowed(Appointment $appointment): void
    {
        if (! in_array($appointment->status, [AppointmentStatus::PendingApproval, AppointmentStatus::Registered], true)) {
            throw ValidationException::withMessages(['status' => trans('appointments.self_cancellation_status')]);
        }
        if ($appointment->status === AppointmentStatus::PendingApproval) {
            if (ClinicClock::isSessionFinished($appointment->session->ends_at)) {
                throw ValidationException::withMessages(['appointment_session_id' => trans('appointments.withdrawal_closed')]);
            }

            return;
        }

        $minutes = (int) config('clinic.self_cancellation_cutoff_minutes');
        if (now('UTC')->greaterThan($appointment->session->starts_at->subMinutes($minutes))) {
            throw ValidationException::withMessages(['appointment_session_id' => trans('appointments.cancellation_cutoff', ['minutes' => $minutes])]);
        }
    }

    private function recordCancellationAudit(Appointment $appointment, User $actor, AppointmentStatus $from, bool $byStaff): void
    {
        $method = $byStaff ? 'staff_override' : ($from === AppointmentStatus::PendingApproval ? 'self_withdrawal' : 'self_cancellation');
        activity('appointments')->causedBy($actor)->performedOn($appointment)->withProperties([
            'source' => $appointment->source->value, 'appointment_session_id' => $appointment->appointment_session_id,
            'before' => ['status' => $from->value], 'after' => ['status' => AppointmentStatus::Cancelled->value],
            'cancellation_reason' => $appointment->cancellation_reason, 'method' => $method,
        ])->log('cancel_appointment');
    }

    private function notifyAccountUser(Appointment $appointment): void
    {
        $accountUser = $appointment->patient->accountUser;
        if ($accountUser !== null) {
            $notification = new AppointmentCancelledByStaff($appointment);
            // D-103/130: payload dan penerima dibekukan sebelum commit transaksi terluar.
            DB::afterCommit(fn () => $accountUser->notify($notification));
        }
    }
}
