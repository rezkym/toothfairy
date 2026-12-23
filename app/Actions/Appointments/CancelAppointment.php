<?php

namespace App\Actions\Appointments;

use App\Actions\Queue\EndServedSessionDelay;
use App\Actions\Queue\EnsureSessionAllowsQueueAction;
use App\Actions\Whatsapp\QueueAppointmentWhatsapp;
use App\Enums\AppointmentStatus;
use App\Enums\AppointmentWhatsappType;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\User;
use App\Notifications\AppointmentCancelledByStaff;
use App\Support\AppointmentWhatsappMessage;
use App\Support\ClinicClock;
use App\Support\WhatsappSendChoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use LogicException;

class CancelAppointment
{
    public function __construct(
        private readonly RecordAppointmentCancellation $recordAppointmentCancellation,
        private readonly LockSessionPractices $lockSessionPractices,
        private readonly EnsureSessionAllowsQueueAction $sessionGuard,
        private readonly EndServedSessionDelay $endServedSessionDelay,
        private readonly QueueAppointmentWhatsapp $queueWhatsapp,
        private readonly AppointmentWhatsappMessage $whatsappMessage,
    ) {}

    /**
     * Pilihan WhatsApp hanya untuk jalur petugas (`by_staff`) dan wajib di sana; pembatalan oleh pasien tidak mengirim pesan dan tidak boleh membawa pilihan.
     *
     * @param  array{cancellation_reason: ?string, by_staff: bool}  $data
     *
     * @throws LogicException bila pilihan tidak sesuai dengan jalurnya (kesalahan program)
     */
    public function handle(Appointment $appointment, User $actor, array $data, ?WhatsappSendChoice $whatsapp = null): Appointment
    {
        if ($data['by_staff'] !== ($whatsapp !== null)) {
            throw new LogicException('Pilihan WhatsApp wajib pada pembatalan oleh petugas dan tidak dipakai pada pembatalan oleh pasien.');
        }
        // D-691: dokter dan cabang sesi dikunci bersama sebelum sesi karena audit pembatalan meminta kunci itu lewat FK.
        $practices = $this->lockSessionPractices->read([$appointment->appointment_session_id]);

        return DB::transaction(function () use ($appointment, $actor, $data, $whatsapp, $practices): Appointment {
            $this->lockSessionPractices->lock($practices);
            $session = AppointmentSession::query()->with(['doctor', 'branch'])
                ->lockForUpdate()->findOrFail($appointment->appointment_session_id);
            $currentAppointment = Appointment::query()->with('patient.accountUser')->findOrFail($appointment->id);
            $currentAppointment->setRelation('session', $session);
            Gate::forUser($actor)->authorize($data['by_staff'] ? 'cancelForStaff' : 'cancel', $currentAppointment);
            $currentAppointment->status->ensureCanTransitionTo(AppointmentStatus::Cancelled);
            // D-536, D-561, D-696: pasien tersisa setelah sesi lewat hanya ditangani lewat Tandai Tidak Hadir atau Pindah jadwal.
            if ($data['by_staff'] && $this->sessionGuard->isRemainingAfterPassed($session, $currentAppointment->status)) {
                throw ValidationException::withMessages(['status' => trans('appointments.cancel_remaining_after_passed')]);
            }
            $reason = $data['by_staff'] ? $data['cancellation_reason'] : null;
            if ($data['by_staff']) {
                Validator::make(['cancellation_reason' => $reason], ['cancellation_reason' => ['required', 'string', 'max:255']])->validate();
            } else {
                $this->ensureSelfCancellationAllowed($currentAppointment);
            }

            $this->recordAppointmentCancellation->handle($currentAppointment, $actor, $reason, $this->auditMethod($currentAppointment, $data['by_staff']));
            $this->endServedSessionDelay->handle($session);
            $session->increment('queue_version');
            if ($whatsapp !== null) {
                $whatsapp->queueFor($this->queueWhatsapp, $this->whatsappMessage, $currentAppointment, AppointmentWhatsappType::CancelledByStaff, $actor, $reason);
            }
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

    /** Dibaca dari status sebelum pembatalan. */
    private function auditMethod(Appointment $appointment, bool $byStaff): string
    {
        if ($byStaff) {
            return 'staff_override';
        }

        return $appointment->status === AppointmentStatus::PendingApproval ? 'self_withdrawal' : 'self_cancellation';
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
