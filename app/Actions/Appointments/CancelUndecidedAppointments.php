<?php

namespace App\Actions\Appointments;

use App\Actions\Whatsapp\QueueAppointmentWhatsapp;
use App\Enums\AppointmentStatus;
use App\Enums\AppointmentWhatsappType;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Notifications\AppointmentCancelledBySystem;
use App\Support\AppointmentWhatsappMessage;
use App\Support\ClinicClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class CancelUndecidedAppointments
{
    public function __construct(
        private readonly RecordAppointmentCancellation $recordAppointmentCancellation,
        private readonly QueueAppointmentWhatsapp $queueWhatsapp,
        private readonly AppointmentWhatsappMessage $whatsappMessage,
    ) {}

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

            $session->loadMissing(['doctor', 'branch']);
            $appointments = $session->appointments()->where('status', AppointmentStatus::PendingApproval)
                ->with('patient.accountUser')->orderBy('id')->get();
            foreach ($appointments as $appointment) {
                $appointment->setRelation('session', $session);
                $this->cancelAppointment($appointment);
                $session->increment('queue_version');
            }

            return $appointments->count();
        });
    }

    private function cancelAppointment(Appointment $appointment): void
    {
        $appointment->status->ensureCanTransitionTo(AppointmentStatus::Cancelled);
        $this->recordAppointmentCancellation->handle($appointment, actor: null, reason: trans('appointments.cancelled_by_system_reason'), auditMethod: null);
        // D-480, D-667: kiriman otomatis tanpa pop-up; pasien tanpa akun tetap dikirimi, anggota ber-HP ke anggota dan akun induk.
        $this->queueWhatsapp->handle(
            $appointment, AppointmentWhatsappType::CancelledBySystem,
            $this->whatsappMessage->compose(AppointmentWhatsappType::CancelledBySystem, $appointment), requestedBy: null, choice: null,
        );

        $accountUser = $appointment->patient->accountUser;
        if ($accountUser !== null) {
            $notification = new AppointmentCancelledBySystem($appointment);
            // D-103/125: payload dan penerima dibekukan sebelum commit transaksi terluar.
            DB::afterCommit(fn () => $accountUser->notify($notification));
        }
    }
}
