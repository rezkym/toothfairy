<?php

namespace App\Actions\Queue;

use App\Actions\Appointments\RecordAppointmentEvent;
use App\Actions\Whatsapp\QueueAppointmentWhatsapp;
use App\Enums\AppointmentStatus;
use App\Enums\AppointmentWhatsappType;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\User;
use App\Support\AppointmentWhatsappMessage;
use App\Support\WhatsappSendChoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * D-152 (domains/05-queue/spec.md §3 QUEUE-05 (dulu Q44)): petugas menandai Tidak Hadir. D-475, D-556, D-639: tempat pasien langsung
 * kembali ke kuota saat itu juga, dalam transaksi yang sama; tidak ada langkah terpisah karena kuota dihitung dari status
 * (`AppointmentStatus::consumesCapacity()`; domains/04-booking/spec.md §4.2 butir 5).
 */
class MarkAppointmentNoShow
{
    public function __construct(
        private readonly RecordAppointmentEvent $recordAppointmentEvent,
        private readonly EnsureSessionAllowsQueueAction $ensureSessionAllowsQueueAction,
        private readonly EndServedSessionDelay $endServedSessionDelay,
        private readonly QueueAppointmentWhatsapp $queueWhatsapp,
        private readonly AppointmentWhatsappMessage $whatsappMessage,
    ) {}

    public function handle(Appointment $appointment, User $actor, WhatsappSendChoice $whatsapp): Appointment
    {
        return DB::transaction(function () use ($appointment, $actor, $whatsapp): Appointment {
            $session = AppointmentSession::query()->with(['doctor', 'branch'])
                ->lockForUpdate()->findOrFail($appointment->appointment_session_id);
            $currentAppointment = Appointment::query()->findOrFail($appointment->id);
            $currentAppointment->setRelation('session', $session);
            Gate::forUser($actor)->authorize('markNoShow', $currentAppointment);
            $this->ensureSessionAllowsQueueAction->ensureNotCancelled($session);
            $currentAppointment->status->ensureCanTransitionTo(AppointmentStatus::NoShow);
            $this->ensureSessionAllowsQueueAction->ensureNoShowAllowed($session, $currentAppointment->status);

            $from = $currentAppointment->status;
            $currentAppointment->update(['status' => AppointmentStatus::NoShow]);
            $this->recordAppointmentEvent->statusChanged($currentAppointment, from: $from, actor: $actor);
            $this->endServedSessionDelay->handle($session);
            $session->increment('queue_version');
            $currentAppointment->load('patient.accountUser');
            $whatsapp->queueFor($this->queueWhatsapp, $this->whatsappMessage, $currentAppointment, AppointmentWhatsappType::NoShow, $actor);

            return $currentAppointment;
        });
    }
}
