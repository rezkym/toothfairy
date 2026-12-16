<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\User;

/**
 * Bagian yang sama dari semua jalur pembatalan pendaftaran: mengubah statusnya menjadi Dibatalkan, mencatat satu event, dan mencatat
 * audit bila jalurnya diaudit. Pemanggil wajib sudah mengunci sesi di transaksi yang sama, memeriksa bahwa status boleh berubah, dan
 * menaikkan `queue_version` sesi; notifikasi juga milik pemanggil karena teksnya berbeda per jalur.
 */
class RecordAppointmentCancellation
{
    public function __construct(private readonly RecordAppointmentEvent $recordAppointmentEvent) {}

    /** @param ?string $auditMethod nilai `method` pada audit `cancel_appointment`; null = jalur tanpa audit (pembatalan oleh sistem) */
    public function handle(Appointment $appointment, ?User $actor, ?string $reason, ?string $auditMethod): void
    {
        $from = $appointment->status;
        $appointment->update([
            'status' => AppointmentStatus::Cancelled, 'cancelled_at' => now('UTC'),
            'cancelled_by_user_id' => $actor?->id, 'cancellation_reason' => $reason,
        ]);
        $this->recordAppointmentEvent->statusChanged($appointment, from: $from, actor: $actor, reason: $reason);
        if ($auditMethod === null) {
            return;
        }

        activity('appointments')->causedBy($actor)->performedOn($appointment)->withProperties([
            'source' => $appointment->source->value, 'appointment_session_id' => $appointment->appointment_session_id,
            'before' => ['status' => $from->value], 'after' => ['status' => AppointmentStatus::Cancelled->value],
            'cancellation_reason' => $reason, 'method' => $auditMethod,
        ])->log('cancel_appointment');
    }
}
