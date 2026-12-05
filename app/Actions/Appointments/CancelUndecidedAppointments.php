<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Notifications\AppointmentCancelledBySystem;
use App\Support\ClinicClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class CancelUndecidedAppointments
{
    public function __construct(private readonly RecordAppointmentEvent $recordAppointmentEvent) {}

    public function handle(): int
    {
        $sessions = AppointmentSession::query()->select('id')
            ->where('ends_at', '<=', now('UTC'))
            ->whereHas('appointments', fn (Builder $query) => $query->where('status', AppointmentStatus::PendingApproval))
            ->lazyById();
        $cancelledCount = 0;

        foreach ($sessions as $session) {
            $cancelledCount += $this->cancelSessionAppointments($session->id);
        }

        return $cancelledCount;
    }

    private function cancelSessionAppointments(int $sessionId): int
    {
        return DB::transaction(function () use ($sessionId): int {
            $session = AppointmentSession::query()->lockForUpdate()->findOrFail($sessionId);
            if (! ClinicClock::isSessionFinished($session->ends_at)) {
                return 0;
            }

            $appointments = $session->appointments()->where('status', AppointmentStatus::PendingApproval)
                ->with('patient.accountUser')->orderBy('id')->get();
            foreach ($appointments as $appointment) {
                $this->cancelAppointment($appointment);
                $session->increment('queue_version');
            }

            return $appointments->count();
        });
    }

    private function cancelAppointment(Appointment $appointment): void
    {
        $appointment->status->ensureCanTransitionTo(AppointmentStatus::Cancelled);
        $reason = trans('appointments.cancelled_by_system_reason');
        $appointment->update([
            'status' => AppointmentStatus::Cancelled,
            'cancelled_at' => now('UTC'),
            'cancelled_by_user_id' => null,
            'cancellation_reason' => $reason,
        ]);
        $this->recordAppointmentEvent->statusChanged($appointment, from: AppointmentStatus::PendingApproval, actor: null, reason: $reason);

        $accountUser = $appointment->patient->accountUser;
        if ($accountUser !== null) {
            $notification = new AppointmentCancelledBySystem($appointment);
            // D-103/125: payload dan penerima dibekukan sebelum commit transaksi terluar.
            DB::afterCommit(fn () => $accountUser->notify($notification));
        }
    }
}
